<?php

namespace MichaelKaefer\AdminGeneratorBundle\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Knp\Component\Pager\PaginatorInterface;
use MichaelKaefer\AdminGeneratorBundle\ArgumentResolver\ObjectResolver;
use MichaelKaefer\AdminGeneratorBundle\Attribute\AsFilter;
use MichaelKaefer\AdminGeneratorBundle\Attribute\FilterField;
use MichaelKaefer\AdminGeneratorBundle\Attribute\SingleInstance;
use MichaelKaefer\AdminGeneratorBundle\Form\FilterTypeGuesser;
use MichaelKaefer\AdminGeneratorBundle\Form\Type\TableChoiceType;
use MichaelKaefer\AdminGeneratorBundle\Object\Translator;
use MichaelKaefer\AdminGeneratorBundle\Table\ColumnType\SelectionType;
use MichaelKaefer\Table\TableBuilder;
use MichaelKaefer\Table\TableFactoryInterface;
use MichaelKaefer\Table\TableViewFactoryInterface;
use Spiriit\Bundle\FormFilterBundle\Filter\FilterBuilderUpdater;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ButtonType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\String\u;

final class ListController extends AbstractController
{
    public function __construct(
        private readonly ManagerRegistry $managerRegistry,
        private readonly Translator $translator,
        private readonly TableFactoryInterface $tableFactory,
        private readonly TableViewFactoryInterface $tableViewFactory,
        private readonly PaginatorInterface $paginator,
        private readonly FilterTypeGuesser $filterTypeGuesser,
    ) {
    }

    #[Route('/{class}', name: 'admin_generator_list', methods: ['GET'])]
    public function __invoke(
        #[ValueResolver(ObjectResolver::class)] string $class,
        Request $request,
        FilterBuilderUpdater $filterBuilderUpdater,
    ): Response {
        if (new \ReflectionClass($class)->getAttributes(SingleInstance::class)) {
            throw $this->createNotFoundException();
        }

        $repository = $this->managerRegistry->getManagerForClass($class)
            ->getRepository($class);


        $queryBuilder = $repository->createQueryBuilder('o');

        $filterForm = null;
        if (new \ReflectionClass($class)->getAttributes(AsFilter::class)) {
            $filterForm = $this->createFilterForm($class);
            $filterForm->handleRequest($request);
            $filterBuilderUpdater->addFilterConditions($filterForm, $queryBuilder);
        }

        $query = $queryBuilder->getQuery();

        $pagination = $this->paginator->paginate(
            $query,
            $request->query->getInt('page', 1),
            10,
        );

        $rows = $query->getResult();

        $builder = $this->tableFactory->createBuilder($class);
        if ($class === $request->headers->get(TableChoiceType::HEADER_PICK_CLASS)) {
            $this->addSelection($builder, $class, $rows, '1' === $request->headers->get(TableChoiceType::HEADER_PICK_MULTIPLE));
        }

        $table = $this->tableViewFactory->create($builder->getTable(), $rows);

        $filterFormView = $filterForm?->createView();
        if (null !== $filterFormView) {
            $filterFormView['reset']->vars['reset_url'] = $request->getBaseUrl().$request->getPathInfo();
        }

        return $this->render('@MichaelKaeferAdminGenerator/list.html.twig', [
            'class' => $class,
            'object_name_singular' => $this->translator->transClass($class, true),
            'list' => $repository->findAll(),
            'filter_form' => $filterFormView,
            'table' => $table,
            'pagination' => $pagination,
            // Shown as "<count> of <total>"
            'total_count' => $filterForm?->isSubmitted() ? $repository->count([]) : $pagination->getTotalItemCount(),
        ]);
    }

    /**
     * Builds the filter form of a class marked with AsFilter from its properties marked with FilterField.
     *
     * The form gets the block prefix "filter_<entity>" (e.g. "filter_blog_post") and each field the block prefix
     * "filter_<entity>_<field>" (e.g. "filter_blog_post_title"), so the filters of a single entity can be
     * customized in form themes.
     *
     * A field without a type gets the type and options guessed by the FilterTypeGuesser from the Doctrine mapping of
     * its property; the options of the field replace the guessed options of the same name.
     *
     * @param class-string $class
     */
    private function createFilterForm(string $class): FormInterface
    {
        $reflectionClass = new \ReflectionClass($class);
        $blockPrefix = 'filter_'.u($reflectionClass->getShortName())->snake();

        // Without a submit button: js/form.js applies the filters while they are changed
        $builder = $this->container->get('form.factory')->createNamedBuilder('filter', FormType::class, null, [
            'method' => 'GET',
            'csrf_protection' => false,
            'block_prefix' => $blockPrefix,
            'attr' => ['data-filter-form' => ''],
        ]);

        foreach ($reflectionClass->getProperties() as $property) {
            foreach ($property->getAttributes(FilterField::class) as $attribute) {
                /** @var FilterField $field */
                $field = $attribute->newInstance();
                $name = $field->name ?? $property->getName();
                $type = $field->type;
                $options = $field->options;

                if (null === $type) {
                    $guess = $this->filterTypeGuesser->guessType($class, $property->getName())
                        ?? throw new \LogicException(\sprintf('The filter type of the property "%s::$%s" cannot be guessed, set it in the FilterField attribute.', $class, $property->getName()));
                    $type = $guess->getType();
                    $options += $guess->getOptions();
                }

                $builder->add($name, $type, $options + [
                    'block_prefix' => $blockPrefix.'_'.u($name)->snake(),
                ]);
            }
        }

        // A link resetting the filters, a child of the form so form layouts can place it among the fields
        $builder->add('reset', ButtonType::class, [
            'label' => 'filter.reset.label',
            'translation_domain' => 'MichaelKaeferAdminGeneratorBundle',
            'block_prefix' => 'filter_reset',
        ]);

        return $builder->getForm();
    }

    /**
     * Adds the checkboxes (or radio buttons) of the modal of a TableChoiceType. Their values are the choice values of
     * the EntityType, i.e. the single identifiers. The JavaScript of the modal keeps track of the selection.
     *
     * @param class-string $class
     * @param list<object> $rows
     */
    private function addSelection(TableBuilder $builder, string $class, array $rows, bool $multiple): void
    {
        $metadata = $this->managerRegistry->getManagerForClass($class)->getClassMetadata($class);

        if (1 !== \count($metadata->getIdentifierFieldNames())) {
            return;
        }

        $value = static function (object $row) use ($metadata): string {
            $ids = $metadata->getIdentifierValues($row);

            return (string) \reset($ids);
        };

        $labels = [];
        foreach ($rows as $row) {
            $labels[$value($row)] = $row instanceof \Stringable ? (string) $row : $value($row);
        }

        $builder->add('_pick', SelectionType::class, [
            'label' => '',
            'priority' => \PHP_INT_MAX,
            'property_path' => false,
            'getter' => $value,
            'input_name' => '_admin_generator_pick',
            'multiple' => $multiple,
            'input_attr' => static fn (string $value): array => [
                'data-admin-generator-pick' => $value,
                'data-label' => $labels[$value] ?? $value,
            ],
        ]);
    }
}
