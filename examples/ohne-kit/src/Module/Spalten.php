<?php

namespace Project\Module;

use Klxm\Fluid\Kit;
use Klxm\Fluid\LayoutBlock;
use Redaxo\Core\Content\AsModule;

#[AsModule('fluid.spalten', 'Spalten')]
final class Spalten extends LayoutBlock
{
    // the active kit – without fluid plus and without an own kit: none (BareKit), the output stays ours
    public static function kit(): Kit
    {
        return Kit::active();
    }
}
