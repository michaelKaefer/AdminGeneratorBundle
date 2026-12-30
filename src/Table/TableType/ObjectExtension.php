<?php

namespace MichaelKaefer\AdminGeneratorBundle\Table\TableType;

use MichaelKaefer\AdminGeneratorBundle\Object\ProviderInterface;
use MichaelKaefer\AdminGeneratorBundle\Object\Translator;
use MichaelKaefer\AdminGeneratorBundle\Table\ColumnType\ActionsType;
use MichaelKaefer\AdminGeneratorBundle\Table\ColumnType\LinkType;
use MichaelKaefer\Table\AbstractTableTypeExtension;
use MichaelKaefer\Table\TableBuilder;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

class ObjectExtension extends AbstractTableTypeExtension
{
    public function __construct(private readonly Translator $translator, private readonly ProviderInterface $objectProvider)
    {
    }

    public function getExtendedTypes(): iterable
    {
        foreach ($this->objectProvider->provide() as $class) {
            yield $class;
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('empty_message', new TranslatableMessage('list.empty', [], 'MichaelKaeferAdminGeneratorBundle'));
    }

    public function buildTable(TableBuilder $builder, array $options): void
    {
        if (!$options['data_class']) {
            return;
        }

        if (!$this->objectProvider->has($options['data_class'])) {
            return;
        }

        $builder
            ->add('object', LinkType::class, [
                'label' => $this->translator->transClass($options['data_class'], true, true),
                'priority' => 10,
            ])
            ->add('actions', ActionsType::class);
    }
}
