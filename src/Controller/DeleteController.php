<?php

namespace MichaelKaefer\AdminGeneratorBundle\Controller;

use Doctrine\Persistence\ManagerRegistry;
use MichaelKaefer\AdminGeneratorBundle\ArgumentResolver\ObjectResolver;
use MichaelKaefer\AdminGeneratorBundle\Object\PathGeneratorInterface;
use MichaelKaefer\AdminGeneratorBundle\Object\ReturnTo;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\Routing\Attribute\Route;

final class DeleteController extends AbstractController
{
    public function __construct(
        private readonly ManagerRegistry $managerRegistry,
        private readonly PathGeneratorInterface $pathGenerator,
        private readonly ReturnTo $returnTo,
    ) {
    }

    #[Route('/{class}/delete', name: 'admin_generator_delete', methods: ['POST'])]
    public function __invoke(
        #[ValueResolver(ObjectResolver::class)] string $class,
        Request $request,
    ): Response {
        $objectManager = $this->managerRegistry->getManagerForClass($class);

        $repository = $objectManager->getRepository($class);

        $object = $repository->find($request->query->all('identifierValues'));

        if (!$object) {
            throw $this->createNotFoundException();
        }

        $objectManager->remove($object);
        $objectManager->flush();

        if ($returnTo = $this->returnTo->get($request)) {
            return $this->redirect($returnTo, Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute(
            'admin_generator_list',
            ['class' => $this->pathGenerator->generate($class)],
            Response::HTTP_SEE_OTHER,
        );
    }
}
