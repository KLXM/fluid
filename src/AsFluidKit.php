<?php

namespace Klxm\Fluid;

use Attribute;

/**
 * Registers a kit with fluid (like `#[AsModule]` for modules): in the project (`src/`) or in its own Composer package.
 *
 *     #[AsFluidKit('nature', 'Nature')]
 *     final class NatureKit extends Kit {}
 *
 * A kit with `parent` inherits from that kit and only brings what it changes: CSS, individual views, the template, design
 * options or blocks – everything else comes from the parent. Inherit within the same CSS framework only (a NativeCSS kit:
 * `parent: 'native'`); a kit of another kind (e.g. Tailwind) leaves `parent` out and brings all its views itself. `bin/console fluid:kit:create` creates one.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsFluidKit
{
    /**
     * @param non-empty-string $key Key of the kit (lowercase letters, digits, `-`), e.g. `nature`
     * @param non-empty-string $label Name in the kit picker
     * @param string|null $parent Parent kit (same CSS framework), e.g. `native`; `null` = stands on its own
     * @param bool $base Base for other kits only: not offered in the kit selection (unless a website still uses it)
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?string $parent = null,
        public bool $base = false,
    ) {}
}
