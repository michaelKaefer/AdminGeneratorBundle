<?php

namespace MichaelKaefer\AdminGeneratorBundle\Table\ColumnType;

use MichaelKaefer\AdminGeneratorBundle\Form\Type\DeleteType;
use MichaelKaefer\AdminGeneratorBundle\Menu\ListItemMenuBuilder;
use MichaelKaefer\AdminGeneratorBundle\Object\ObjectUrlGenerator;
use MichaelKaefer\AdminGeneratorBundle\Object\ReturnTo;
use MichaelKaefer\Table\AbstractColumnType;
use MichaelKaefer\Table\CellContext;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The links of the list item menu and the delete button of a row, rendered as icon buttons.
 */
final class ActionsType extends AbstractColumnType
{
    public function __construct(
        private readonly ListItemMenuBuilder $listItemMenuBuilder,
        private readonly FormFactoryInterface $formFactory,
        private readonly ObjectUrlGenerator $objectUrlGenerator,
        private readonly ReturnTo $returnTo,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                // The column needs the whole row
                'property_path' => false,
                'label' => new TranslatableMessage('list.actions', [], 'MichaelKaeferAdminGeneratorBundle'),
                'attr' => ['class' => 'admin-actions'],
                'label_attr' => ['class' => 'admin-actions'],
                // Rendered after the other columns
                'priority' => -100,
                'delete' => true,
            ])
            ->setAllowedTypes('delete', 'bool')
            ->setInfo('delete', 'Whether to render the delete button.');
    }

    /**
     * @return array{links: array<int, \MichaelKaefer\Table\CellView>, delete: \Symfony\Component\Form\FormView|null}
     */
    public function transformData(mixed $data, array $options, CellContext $context): array
    {
        if (!\is_object($data)) {
            throw new \InvalidArgumentException(\sprintf('Expected an object, got %s.', \get_debug_type($data)));
        }

        $menu = $this->listItemMenuBuilder->build(['item' => $data]);

        return [
            'links' => $context->createCellViews(MenuLinkType::class, [], $menu->getIterator()),
            'delete' => $options['delete'] ? $this->formFactory->createBuilder()
                ->setAction($this->objectUrlGenerator->generate('admin_generator_delete', $data, $this->returnTo->parameters()))
                ->add('delete', DeleteType::class)
                ->getForm()
                ->createView() : null,
        ];
    }
}
