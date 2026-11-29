<?php

namespace Project\Module;

use Klxm\Fluid\BlockModule;
use Klxm\Fluid\Field\AsFluidBlock;
use Klxm\Fluid\Field\Choice;
use Klxm\Fluid\Field\MediaPicker;
use Klxm\Fluid\Field\RichText;
use Klxm\Fluid\Field\Text;
use Klxm\Fluid\Kit;
use Klxm\Fluid\RichText as Html;
use Redaxo\Core\Content\AsModule;
use Redaxo\Core\MediaPool\Media;

use function Redaxo\Core\View\escape;

#[AsModule('fluid.text_bild', 'Text & Bild')]
#[AsFluidBlock(icon: 'image', nestable: true)]
final class TextBild extends BlockModule
{
    #[Text('Überschrift', required: true)]
    public string $title = '';

    #[RichText('Text')]
    public string $text = '';

    #[MediaPicker('Bild', types: ['jpg', 'jpeg', 'png', 'webp'])]
    public ?Media $image = null;

    #[Choice('Bild steht', choices: ['links' => 'links', 'rechts' => 'rechts'], width: 'half')]
    public string $side = 'links';

    // the active kit – without fluid plus and without an own kit: none (BareKit), the output stays ours
    public static function kit(): Kit
    {
        return Kit::active();
    }

    public function output(): string
    {
        $img = null !== $this->image
            ? '<img src="' . escape($this->image->getUrl()) . '" alt="' . escape($this->image->title) . '">'
            : '';

        return '<section class="text-bild text-bild--' . escape($this->side) . '">'
            . '<div>' . $img . '</div>'
            . '<div><h2' . $this->edit('title') . '>' . escape($this->title) . '</h2>'
            . '<div' . $this->edit('text', 'rich') . '>' . Html::html($this->text) . '</div></div>'
            . '</section>';
    }
}
