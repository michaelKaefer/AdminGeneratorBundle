<?php

namespace MichaelKaefer\AdminGeneratorBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class MichaelKaeferAdminGeneratorBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
            ->scalarNode('theme')->end()
            ->arrayNode('menu')
                    ->children()
                        ->arrayNode('admin_generator_objects_menu')
                            ->scalarPrototype()->end()
                            ->defaultValue([])
                        ->end()
                        ->arrayNode('admin_generator_objects_menu_bottom')
                            ->info('Groups of the objects menu shown apart at its bottom')
                            ->scalarPrototype()->end()
                            ->defaultValue([])
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $container->setParameter('admin_generator.menu.admin_generator_objects_menu.order', $config['menu']['admin_generator_objects_menu'] ?? []);
        $container->setParameter('admin_generator.menu.admin_generator_objects_menu.bottom', $config['menu']['admin_generator_objects_menu_bottom'] ?? []);

        $configurator->import('../config/services.php');
    }

    public function prependExtension(ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $theme = 'boostrap_5';
        foreach ($container->getExtensionConfig('michael_kaefer_admin_generator') as $config) {
            $theme = $config['theme'] ?? $theme;
        }

        $path = \dirname(__DIR__).'/templates/'.$theme;

        $container->prependExtensionConfig('twig', ['paths' => [$path => 'MichaelKaeferAdminGenerator']]);
    }
}
