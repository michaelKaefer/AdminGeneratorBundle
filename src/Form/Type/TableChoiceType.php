<?php

namespace MichaelKaefer\AdminGeneratorBundle\Form\Type;

use Doctrine\Persistence\ObjectManager;
use MichaelKaefer\AdminGeneratorBundle\Attribute\SingleInstance;
use MichaelKaefer\AdminGeneratorBundle\Object\ObjectUrlGenerator;
use MichaelKaefer\AdminGeneratorBundle\Object\ProviderInterface;
use MichaelKaefer\AdminGeneratorBundle\Object\Translator;
use MichaelKaefer\AdminGeneratorBundle\Table\ColumnType\SelectionType;
use MichaelKaefer\Table\TableFactoryInterface;
use MichaelKaefer\Table\TableViewFactoryInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\ChoiceList\View\ChoiceGroupView;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * An entity choice rendered as a table with a checkbox (or radio button) per row.
 *
 * With the Bootstrap 5 theme and a "url", the button opens a modal loading the admin list of the class, in which rows
 * can also be created, edited and deleted. The chosen entities are shown after the button ("display" "buttons") or in
 * the button, like in a select ("display" "select").
 */
final class TableChoiceType extends AbstractType
{
    /**
     * Requests of the modal send these headers.
     */
    public const string HEADER_MODAL = 'X-Admin-Generator-Modal';
    public const string HEADER_PICK_CLASS = 'X-Admin-Generator-Pick-Class';
    public const string HEADER_PICK_MULTIPLE = 'X-Admin-Generator-Pick-Multiple';

    public function __construct(
        private readonly TableFactoryInterface $tableFactory,
        private readonly TableViewFactoryInterface $tableViewFactory,
        private readonly ?ObjectUrlGenerator $objectUrlGenerator = null,
        private readonly ?ProviderInterface $objectProvider = null,
        private readonly ?Translator $translator = null,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired('table')
            ->setDefaults([
                'table_options' => [],
                // The action columns of the admin generator would nest forms and allow deleting rows
                'excluded_columns' => ['links', 'delete'],
                'modal' => true,
                'button_label' => null,
                'as_ids' => false,
                'url' => null,
                'display' => 'buttons',
            ])
            ->setAllowedTypes('table', 'string')
            ->setAllowedTypes('table_options', 'array')
            ->setAllowedTypes('excluded_columns', 'string[]')
            ->setAllowedTypes('modal', 'bool')
            ->setAllowedTypes('button_label', ['string', 'null'])
            ->setAllowedTypes('as_ids', 'bool')
            ->setAllowedTypes('url', ['string', 'null'])
            ->setAllowedValues('display', ['buttons', 'select'])
            // Expanded choices would render their own checkboxes instead of the table
            ->setAllowedValues('expanded', false)
            ->setInfo('table', 'The table type, e.g. the class of an entity with #[AsTableType].')
            ->setInfo('table_options', 'The options of the table.')
            ->setInfo('excluded_columns', 'The columns of the table type that are not rendered, if it has them.')
            ->setInfo('modal', 'Whether the table is rendered in a dialog opened by a button.')
            ->setInfo('button_label', 'The label of the button opening the dialog. It is translated. Defaults to the plural name of the class.')
            ->setInfo('as_ids', 'Whether the data is the ID (or a list of IDs if "multiple") instead of the entity.')
            ->setInfo('url', 'The URL loaded in the modal. Defaults to the admin list of the class, if it has one.')
            ->setInfo('display', 'How the modal button shows the chosen entities: "buttons" lists them after the button, each removable, "select" shows them in the button, like a select.');
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$options['as_ids']) {
            return;
        }

        /** @var ObjectManager $em */
        $em = $options['em'];
        /** @var class-string $class */
        $class = $options['class'];
        $metadata = $em->getClassMetadata($class);
        $repository = $em->getRepository($class);

        $toId = static function (object $entity) use ($metadata): mixed {
            $ids = $metadata->getIdentifierValues($entity);

            if (1 !== \count($ids)) {
                throw new TransformationFailedException('Entities with composite identifiers are not supported.');
            }

            return \reset($ids);
        };

        $builder->addModelTransformer(new CallbackTransformer(
            static function (mixed $ids) use ($options, $repository, $metadata): mixed {
                if (!$options['multiple']) {
                    return null === $ids ? null : $repository->find($ids) ?? throw new TransformationFailedException('The chosen entity does not exist.');
                }

                $ids = \is_iterable($ids) ? \array_values([...$ids]) : [];
                if ([] === $ids) {
                    return [];
                }

                $entities = $repository->findBy([$metadata->getIdentifierFieldNames()[0] => $ids]);
                if (\count($entities) !== \count(\array_unique($ids))) {
                    throw new TransformationFailedException('At least one of the chosen entities does not exist.');
                }

                return $entities;
            },
            static function (mixed $entities) use ($options, $toId): mixed {
                if ($options['multiple']) {
                    return \is_iterable($entities) ? \array_map($toId, [...$entities]) : [];
                }

                return \is_object($entities) ? $toId($entities) : null;
            },
        ));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $rows = [];
        $values = new \SplObjectStorage();

        $selected = $view->vars['value'];
        if (!\is_array($selected)) {
            $selected = null === $selected || '' === $selected ? [] : [$selected];
        }
        $selected = \array_map(strval(...), $selected);
        $selectedChoices = [];

        foreach (self::flatten([...$view->vars['preferred_choices'], ...$view->vars['choices']]) as $choice) {
            if (!\is_object($choice->data) || $values->offsetExists($choice->data)) {
                continue;
            }

            $rows[] = $choice->data;
            $values[$choice->data] = $choice->value;

            if (\in_array($choice->value, $selected, true)) {
                $selectedChoices[] = $choice;
            }
        }

        $builder = $this->tableFactory->createBuilder($options['table'], $options['table_options']);
        foreach ($options['excluded_columns'] as $column) {
            $builder->remove($column);
        }

        $table = $builder
            ->add('_selection', SelectionType::class, [
                'label' => '',
                'priority' => \PHP_INT_MAX,
                'property_path' => false,
                'getter' => static fn (object $row): string => $values[$row],
                'input_name' => $view->vars['full_name'],
                'multiple' => $options['multiple'],
                'selected' => $selected,
                'input_attr' => ['disabled' => $view->vars['disabled']],
            ])
            ->getTable();

        $view->vars['table'] = $this->tableViewFactory->create($table, $rows);
        $view->vars['modal'] = $options['modal'];
        $view->vars['button_label'] = $options['button_label'] ?? $this->translator?->transClass($options['class'], false) ?? 'Choose';
        $view->vars['selected_choices'] = $selectedChoices;
        $view->vars['picker_class'] = $options['class'];
        $view->vars['picker_url'] = $options['url'] ?? $this->generateListUrl($options['class']);
        $view->vars['display'] = $options['display'];
    }

    private function generateListUrl(string $class): ?string
    {
        // Single instance objects have no list
        if (null === $this->objectUrlGenerator || !$this->objectProvider?->has($class) || new \ReflectionClass($class)->getAttributes(SingleInstance::class)) {
            return null;
        }

        return $this->objectUrlGenerator->generate('admin_generator_list', $class);
    }

    public function getParent(): string
    {
        return EntityType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'table_choice';
    }

    /**
     * @param array<ChoiceView|ChoiceGroupView> $choices
     *
     * @return iterable<ChoiceView>
     */
    private static function flatten(array $choices): iterable
    {
        foreach ($choices as $choice) {
            if ($choice instanceof ChoiceGroupView) {
                yield from self::flatten($choice->choices);
            } else {
                yield $choice;
            }
        }
    }
}
