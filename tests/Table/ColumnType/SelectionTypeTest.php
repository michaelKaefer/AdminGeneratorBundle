<?php

namespace MichaelKaefer\AdminGeneratorBundle\Tests\Table\ColumnType;

use MichaelKaefer\AdminGeneratorBundle\Table\ColumnType\SelectionType;
use MichaelKaefer\Table\CellView;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SelectionTypeTest extends TestCase
{
    public function testInputAttrClosureGetsTheDataOfTheCell(): void
    {
        $view = $this->buildView('5', [
            'input_name' => 'pick',
            'selected' => [5],
            'input_attr' => static fn (string $value): array => ['data-label' => 'Label '.$value],
        ]);

        $this->assertSame(['data-label' => 'Label 5'], $view->vars['input_attr']);
        $this->assertTrue($view->vars['checked']);
    }

    public function testInputAttrArray(): void
    {
        $view = $this->buildView('5', ['input_name' => 'pick', 'input_attr' => ['disabled' => true]]);

        $this->assertSame(['disabled' => true], $view->vars['input_attr']);
        $this->assertFalse($view->vars['checked']);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function buildView(string $data, array $options): CellView
    {
        $type = new SelectionType();
        $resolver = new OptionsResolver();
        $type->configureOptions($resolver);

        $view = new CellView(['data' => $data]);
        $type->buildView($view, $resolver->resolve($options));

        return $view;
    }
}
