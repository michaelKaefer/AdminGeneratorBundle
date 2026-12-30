<?php

namespace MichaelKaefer\AdminGeneratorBundle\Attribute;

#[\Attribute(\Attribute::TARGET_CLASS)]
readonly class AsMenuItem
{
    public function __construct(
        private(set) string $menu,
        private(set) ?string $child = null,
        private(set) ?int $priority = 0,
        /** A ux-icons name, e.g. 'lucide:file-text' (rendered by the bootstrap_5 theme) */
        private(set) ?string $icon = null,
    ) {
    }
}
