<?php

namespace Klxm\Fluid\Tiptap;

use Klxm\Fluid\Design;
use Klxm\Fluid\Kit;
use Klxm\Fluid\TextFormats;
use Klxm\Tiptap\AsTiptapStyles;
use Klxm\Tiptap\StyleDefinition;
use Override;
use Redaxo\Core\Core;

/**
 * Text formats of the website's kit (kit.php `text`, {@see TextFormats}) for fluid's text editor – registered like the
 * formats of any other addon. Includes the fonts and colors of the style editor that the kit offers (`text.design`). Other profiles get them with an own style class, e.g. `profiles: ['tiptap.news']`.
 */
#[AsTiptapStyles('fluid.kit', 'fluid-Kit', profiles: [FluidProfile::NAME], priority: -10)]
final class KitStyles extends StyleDefinition
{
    #[Override]
    public function styles(): array
    {
        return TextFormats::active()->profileConfig();
    }

    /**
     * In the backend: fonts and design file of the kit, so the formats look like on the website (with the design's
     * fonts and colors). On the website the page loads them itself.
     */
    #[Override]
    public function stylesheets(): array
    {
        if (!Core::isBackend()) {
            return [];
        }
        $design = Design::for(Kit::active());
        $file = $design->fileUrl();

        return [...$design->fontLinks(), ...(null === $file ? [] : [$file])];
    }
}
