<?php

namespace MichaelKaefer\AdminGeneratorBundle\Object;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class ObjectUrlGenerator
{
    public function __construct(private UrlGeneratorInterface $urlGenerator, private RouteParametersGenerator $routeParametersGenerator)
    {
    }

    /**
     * @param array<string, mixed> $parameters Additional route parameters
     */
    public function generate(string $route, object|string $object, array $parameters = []): string
    {
        return $this->urlGenerator->generate(
            $route,
            $parameters + $this->routeParametersGenerator->generate($object),
            UrlGeneratorInterface::ABSOLUTE_URL,
        );
    }
}
