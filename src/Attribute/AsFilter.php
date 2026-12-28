<?php

namespace MichaelKaefer\AdminGeneratorBundle\Attribute;

/**
 * Marks a class whose list gets a filter form, built from its properties marked with {@see FilterField}.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class AsFilter
{
}
