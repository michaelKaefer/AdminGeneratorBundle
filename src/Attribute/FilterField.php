<?php

namespace MichaelKaefer\AdminGeneratorBundle\Attribute;

/**
 * Declares a field of the filter form of a class marked with {@see AsFilter}.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class FilterField
{
    /**
     * @param class-string         $type    The form type of the field
     * @param array<string, mixed> $options The options of the field
     * @param string|null          $name    The name of the field, defaults to the property name
     */
    public function __construct(
        public string $type,
        public array $options = [],
        public ?string $name = null,
    ) {
    }
}
