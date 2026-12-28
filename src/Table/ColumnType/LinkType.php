<?php

namespace MichaelKaefer\AdminGeneratorBundle\Table\ColumnType;

use MichaelKaefer\AdminGeneratorBundle\Object\ReturnTo;
use MichaelKaefer\AdminGeneratorBundle\Object\RouteParametersGenerator;
use MichaelKaefer\Table\AbstractColumnType;
use MichaelKaefer\Table\CellContext;
use MichaelKaefer\Table\CellView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class LinkType extends AbstractColumnType
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly RouteParametersGenerator $routeParametersGenerator,
        private readonly ReturnTo $returnTo,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'route' => 'admin_generator_edit',
                'link_attr' => [],
            ])
            ->setAllowedTypes('route', 'string')
            ->setAllowedTypes('link_attr', 'array');
    }

    public function getBlockPrefix(): string
    {
        return 'link';
    }

    public function transformData(mixed $data, array $options, CellContext $context): array
    {
        $parameters = $this->routeParametersGenerator->generate($data);
        if ('admin_generator_edit' === $options['route']) {
            $parameters += $this->returnTo->parameters();
        }

        $url = $this->urlGenerator->generate(
            $options['route'],
            $parameters,
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        return [
            'target' => $url,
            'label' => (string) $data,
        ];
    }

    public function buildView(CellView $view, array $options): void
    {
        $view->vars['link_attr'] = $options['link_attr'];
    }
}
