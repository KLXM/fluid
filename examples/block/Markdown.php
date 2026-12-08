<?php

namespace Project\Block;

use Klxm\Fluid\Field\AsFluidBlock;
use Klxm\Fluid\Field\RichText;
use Klxm\Fluid\RichText as Html;
use Klxm\FluidPlus\Kit\Native\FluidBlock;
use Override;
use Redaxo\Core\Content\AsModule;

/**
 * Text stored as Markdown: RichText with the TipTap profile „tiptap.markdown“.
 *
 *  1. `profile:` on the field – sidebar and backend use the Markdown editor, the slice stores Markdown;
 *  2. `Html::html($text, $profile)` turns the Markdown into HTML for the page;
 *  3. `$this->edit('text', 'rich', $profile)` makes it editable on the page – the editor starts with the Markdown.
 */
#[AsModule('fluid.markdown', 'Markdown-Text')]
#[AsFluidBlock(icon: 'paragraph', group: 'Inhalt', nestable: true, help: 'Text, der als Markdown gespeichert wird.')]
final class Markdown extends FluidBlock
{
    private const string PROFILE = 'tiptap.markdown';

    #[RichText('Text', profile: self::PROFILE)]
    public string $text = '';

    #[Override]
    public function output(): string
    {
        return '<div class="wrap wrap--text"><div class="prose"' . $this->edit('text', 'rich', self::PROFILE) . '>'
            . Html::html($this->text, self::PROFILE)
            . '</div></div>';
    }
}
