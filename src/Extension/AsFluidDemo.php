<?php

namespace Klxm\Fluid\Extension;

use Attribute;

/**
 * Demo content of another package for `bin/console fluid:demo --set=<key>`, e.g. the content of a website project.
 * Without it the command uses the demo of the active kit (`demo.php`, set `fluid`).
 *
 * The class behind it needs no fluid class (without fluid the attribute is simply never read) and has static methods:
 *
 *     public static function file(?string $language = null): ?string   // pages (null) or translation map of a language code
 *     public static function media(): ?string                          // folder with images for --media (optional)
 *     public static function mediaTexts(): array                       // file => [title, alt text] (optional)
 *
 * The content file has the format of the kit demo (`['pages' => [...], 'yform' => [...]]`), the translation file maps
 * German texts to the language (`['Text' => 'Translation']`). See docs/erweiterungs-api.md.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsFluidDemo
{
    /** @param string $key name of the set for --set, not `fluid` (the kit demo) */
    public function __construct(
        public string $key,
    ) {}
}
