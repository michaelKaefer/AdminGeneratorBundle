<?php

namespace MichaelKaefer\AdminGeneratorBundle\Form\Type;

use Doctrine\Persistence\ObjectManager;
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
 */
final class TableChoiceType extends AbstractType
{
    public function __construct(
        private readonly TableFactoryInterface $tableFactory,
        private readonly TableViewFactoryInterface $tableViewFactory,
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
                'button_label' => 'Choose',
                'as_ids' => false,
            ])
            ->setAllowedTypes('table', 'string')
            ->setAllowedTypes('table_options', 'array')
            ->setAllowedTypes('excluded_columns', 'string[]')
            ->setAllowedTypes('modal', 'bool')
            ->setAllowedTypes('button_label', 'string')
            ->setAllowedTypes('as_ids', 'bool')
            // Expanded choices would render their own checkboxes instead of the table
            ->setAllowedValues('expanded', false)
            ->setInfo('table', 'The table type, e.g. the class of an entity with #[AsTableType].')
            ->setInfo('table_options', 'The options of the table.')
            ->setInfo('excluded_columns', 'The columns of the table type that are not rendered, if it has them.')
            ->setInfo('modal', 'Whether the table is rendered in a dialog opened by a button.')
            ->setInfo('button_label', 'The label of the button opening the dialog. It is translated.')
            ->setInfo('as_ids', 'Whether the data is the ID (or a list of IDs if "multiple") instead of the entity.');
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

        foreach (self::flatten([...$view->vars['preferred_choices'], ...$view->vars['choices']]) as $choice) {
            if (!\is_object($choice->data) || $values->offsetExists($choice->data)) {
                continue;
            }

            $rows[] = $choice->data;
            $values[$choice->data] = $choice->value;
        }

        $selected = $view->vars['value'];
        if (!\is_array($selected)) {
            $selected = null === $selected || '' === $selected ? [] : [$selected];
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
        $view->vars['button_label'] = $options['button_label'];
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
