<?php

namespace MichaelKaefer\AdminGeneratorBundle\Attribute;

#[\Attribute(\Attribute::TARGET_CLASS)]
class FilterType
{
    /**
     * @param class-string $class
     */
    public function __construct(private(set) string $class)
    {
    }
}
