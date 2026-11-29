<?php

namespace Project\Module;

use Klxm\Fluid\BlockModule;
use Klxm\Fluid\Field\AsFluidBlock;
use Klxm\Fluid\Field\Link;
use Klxm\Fluid\Field\Text;
use Klxm\Fluid\Kit;
use Klxm\Fluid\RichText;
use Redaxo\Core\Content\AsModule;

use function Redaxo\Core\View\escape;

#[AsModule('fluid.aufruf', 'Aufruf')]
#[AsFluidBlock(icon: 'megaphone', nestable: true)]
final class Aufruf extends BlockModule
{
    #[Text('Überschrift', required: true)]
    public string $title = '';

    #[Text('Beschriftung des Knopfs')]
    public string $label = 'Mehr erfahren';

    #[Link('Ziel')]
    public string $link = '';

    // the active kit – without fluid plus and without an own kit: none (BareKit), the output stays ours
    public static function kit(): Kit
    {
        return Kit::active();
    }

    public function output(): string
    {
        $url = '' !== $this->link ? RichText::linkUrl($this->link) ?? $this->link : '';

        return '<section class="aufruf"><h2' . $this->edit('title') . '>' . escape($this->title) . '</h2>'
            . ('' !== $url ? '<a href="' . escape($url) . '"' . $this->edit('label') . '>' . escape($this->label) . '</a>' : '')
            . '</section>';
    }
}
