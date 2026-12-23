<?php

namespace MichaelKaefer\AdminGeneratorBundle\Controller;

use Doctrine\Persistence\ManagerRegistry;
use Knp\Component\Pager\PaginatorInterface;
use MichaelKaefer\AdminGeneratorBundle\ArgumentResolver\ObjectResolver;
use MichaelKaefer\AdminGeneratorBundle\Attribute\FilterType;
use MichaelKaefer\AdminGeneratorBundle\Attribute\SingleInstance;
use MichaelKaefer\AdminGeneratorBundle\Object\Translator;
use MichaelKaefer\Table\TableFactoryInterface;
use MichaelKaefer\Table\TableViewFactoryInterface;
use Spiriit\Bundle\FormFilterBundle\Filter\FilterBuilderUpdater;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\Routing\Attribute\Route;

final class ListController extends AbstractController
{
    public function __construct(
        private readonly ManagerRegistry $managerRegistry,
        private readonly Translator $translator,
        private readonly TableFactoryInterface $tableFactory,
        private readonly TableViewFactoryInterface $tableViewFactory,
        private readonly PaginatorInterface $paginator,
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
        if ($attributes = new \ReflectionClass($class)->getAttributes(FilterType::class)) {
            /** @var FilterType $instance */
            $instance = $attributes[0]->newInstance();
            $filterForm = $this->createForm($instance->class);
            $filterForm->add('submit', SubmitType::class, [
                'label' => 'filter.submit.label',
                'translation_domain' => 'MichaelKaeferAdminGeneratorBundle',
            ]);

            $filterForm->handleRequest($request);
            $filterBuilderUpdater->addFilterConditions($filterForm, $queryBuilder);
        }

        $query = $queryBuilder->getQuery();

        $pagination = $this->paginator->paginate(
            $query,
            $request->query->getInt('page', 1),
            10,
        );

        $table = $this->tableViewFactory->create(
            $this->tableFactory->create($class),
            $query->getResult(),
        );

        return $this->render('@MichaelKaeferAdminGenerator/list.html.twig', [
            'class' => $class,
            'object_name_singular' => $this->translator->transClass($class, true),
            'list' => $repository->findAll(),
            'filter_form' => $filterForm?->createView(),
            'table' => $table,
            'pagination' => $pagination,
        ]);
    }
}
