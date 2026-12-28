<?php

namespace MichaelKaefer\AdminGeneratorBundle\Object;

use Knp\Menu\FactoryInterface;
use Knp\Menu\ItemInterface;

final readonly class MenuItemFactory
{
    public function __construct(private FactoryInterface $factory, private RouteParametersGenerator $routeParametersGenerator)
    {
    }

    /**
     * @param array<string, mixed> $routeParameters Additional route parameters
     */
    public function create(string $translationId, string $route, string|object $classOrObject, array $routeParameters = []): ItemInterface
    {
        return $this->factory->createItem($translationId, [
            'route' => $route,
            'routeParameters' => $routeParameters + $this->routeParametersGenerator->generate($classOrObject),
        ])->setExtra('translation_domain', 'MichaelKaeferAdminGeneratorBundle');
    }
}
