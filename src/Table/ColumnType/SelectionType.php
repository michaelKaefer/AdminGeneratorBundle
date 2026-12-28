<?php

namespace MichaelKaefer\AdminGeneratorBundle\Table\ColumnType;

use MichaelKaefer\Table\AbstractColumnType;
use MichaelKaefer\Table\CellContext;
use MichaelKaefer\Table\CellView;
use MichaelKaefer\Table\Exception\UnexpectedTypeException;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SelectionType extends AbstractColumnType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired('input_name')
            ->setDefaults([
                'multiple' => true,
                'selected' => [],
                'input_attr' => [],
            ])
            ->setAllowedTypes('input_name', 'string')
            ->setAllowedTypes('multiple', 'bool')
            ->setAllowedTypes('selected', ['array'])
            ->setAllowedTypes('input_attr', ['array', \Closure::class])
            ->setNormalizer('selected', static fn (Options $options, array $selected): array => \array_values(\array_map(static fn (mixed $value): string => self::isStringable($value)
                ? (string) $value
                : throw new InvalidOptionsException(\sprintf('The option "selected" must only contain strings, ints, floats or Stringables, but contains a value of type %s.', \get_debug_type($value))), $selected)))
            ->setInfo('input_name', 'The name of the inputs. Append "[]" if multiple values can be selected, e.g. "books[]".')
            ->setInfo('multiple', 'Whether checkboxes (true) or radio buttons (false) are rendered.')
            ->setInfo('selected', 'The values of the selected rows. They are compared as strings with the data of the cells.')
            ->setInfo('input_attr', 'The HTML attributes of the inputs, or a closure returning them for the data of a cell.');
    }

    /**
     * @param array{
     *     input_name: string,
     *     multiple: bool,
     *     selected: list<string>,
     *     input_attr: array<string, mixed>|\Closure(mixed): array<string, mixed>,
     *     ...<string, mixed>
     * } $options
     */
    public function buildView(CellView $view, array $options): void
    {
        $data = $view->vars['data'];

        $view->vars['input_name'] = $options['input_name'];
        $view->vars['multiple'] = $options['multiple'];
        $view->vars['input_attr'] = $options['input_attr'] instanceof \Closure ? ($options['input_attr'])($data) : $options['input_attr'];
        $view->vars['checked'] = self::isStringable($data) && \in_array((string) $data, $options['selected'], true);
    }

    public function transformData(mixed $data, array $options, CellContext $context): string
    {
        if (!self::isStringable($data)) {
            throw new UnexpectedTypeException(\sprintf('The value of a selection must be a string, an int, a float or a Stringable. Value is of type %s.', \get_debug_type($data)));
        }

        return (string) $data;
    }

    /**
     * @phpstan-assert-if-true string|int|float|\Stringable $value
     */
    private static function isStringable(mixed $value): bool
    {
        return \is_string($value) || \is_int($value) || \is_float($value) || $value instanceof \Stringable;
    }
}
