<?php

namespace Klxm\Fluid;

use Override;

/**
 * Operation without a kit: fluid edits the project's own modules and templates on the website – no elements, no
 * design, no assets of its own. Active when no kit is installed (fluid without fluid_plus) or chosen in the settings.
 * Registered by {@see Kit::all()} itself, not via #[AsFluidKit].
 */
final class BareKit extends Kit
{
    public const string KEY = 'none';

    #[Override]
    public function key(): string
    {
        return self::KEY;
    }

    #[Override]
    public function label(): string
    {
        return \Redaxo\Core\Translation\I18n::msg('fluid_kit_none');
    }

    #[Override]
    public function path(string $file = ''): string
    {
        // no folder: views, kit.php and assets do not exist
        return __DIR__ . '/BareKit.none' . ('' !== $file ? '/' . $file : '');
    }

    #[Override]
    protected function publish(): void {}
}
