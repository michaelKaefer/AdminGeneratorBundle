<?php

namespace MichaelKaefer\AdminGeneratorBundle\Menu;

use Knp\Menu\FactoryInterface;
use Knp\Menu\ItemInterface;
use MichaelKaefer\AdminGeneratorBundle\Attribute\AsMenuItem;
use MichaelKaefer\AdminGeneratorBundle\Attribute\SingleInstance;
use MichaelKaefer\AdminGeneratorBundle\Event\ConfigureMenuEvent;
use MichaelKaefer\AdminGeneratorBundle\Object\MenuItemFactory;
use MichaelKaefer\AdminGeneratorBundle\Object\PathGeneratorInterface;
use MichaelKaefer\AdminGeneratorBundle\Object\ProviderInterface;
use MichaelKaefer\AdminGeneratorBundle\Object\Translator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final readonly class ObjectsMenuBuilder
{
    public function __construct(
        private array $order,
        /** @var list<string> Groups shown apart at the bottom of the menu */
        private array $bottom,
        private FactoryInterface $factory,
        private ProviderInterface $objectProvider,
        private readonly Translator $translator,
        private MenuItemFactory $menuItemFactory,
        private EventDispatcherInterface $eventDispatcher,
        private PathGeneratorInterface $pathGenerator,
    ) {
    }

    public function build(): ItemInterface
    {
        $menu = $this->factory->createItem('objects');

        $order = [];

        foreach ($this->objectProvider->provide() as $class) {
            $reflector = new \ReflectionClass($class);

            if (!$attributes = $reflector->getAttributes(AsMenuItem::class, \ReflectionAttribute::IS_INSTANCEOF)) {
                continue;
            }

            foreach ($attributes as $reflectionAttribute) {
                /** @var AsMenuItem $instance */
                $instance = $reflectionAttribute->newInstance();

                if ('admin_generator_objects_menu' === $instance->menu) {
                    if (!$instance->child) {
                        $parent = $menu->getRoot();
                    } else {
                        $parent = $menu->getChild($instance->child) ?? $menu->addChild($instance->child)->setExtra('translation_domain', 'MichaelKaeferAdminGeneratorBundle');
                    }

                    $menuItem = $this->menuItemFactory->create(
                        $this->translator->transClass($class, true, true),
                        $reflector->getAttributes(SingleInstance::class, \ReflectionAttribute::IS_INSTANCEOF)
                            ? 'admin_generator_edit'
                            : 'admin_generator_list',
                        $class,
                    );

                    // Current on every page of the class (list, detail, edit, create, ...), not only on the linked one
                    $menuItem->setExtra('routes', [[
                        'pattern' => '/^admin_generator_/',
                        'parameters' => ['class' => $this->pathGenerator->generate($class)],
                    ]]);

                    if ($instance->icon) {
                        $menuItem->setExtra('icon', $instance->icon);
                    }

                    $order[$parent->getName()][$instance->priority ?? 0][] = $menuItem->getName();

                    $parent->addChild($menuItem);
                }
            }
        }

        $menu->reorderChildren($this->order);

        $this->reorderChildren($menu, $order);

        foreach ($this->bottom as $name) {
            $menu->getChild($name)?->setAttribute('class', 'admin-menu-bottom');
        }

        $this->eventDispatcher->dispatch(new ConfigureMenuEvent('admin_generator_objects_menu', $menu));

        return $menu;
    }

    private function reorderChildren(ItemInterface $menu, array $orderConfig): void
    {
        foreach ($menu->getChildren() as $child) {
            if (!$child->hasChildren()) {
                continue;
            }

            $orderByPriority = $orderConfig[$child->getName()];

            krsort($orderByPriority);

            $childOrder = [];
            foreach ($orderByPriority as $names) {
                $childOrder = array_merge($childOrder, $names);
            }

            $child->reorderChildren($childOrder);
        }
    }
}
