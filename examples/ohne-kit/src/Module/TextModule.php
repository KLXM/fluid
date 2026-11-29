<?php

namespace Project\Module;

use Redaxo\Core\Content\AsModule;
use Redaxo\Core\Content\Module;
use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Form\Field\Textarea;

use function Redaxo\Core\View\escape;

#[AsModule('text', 'Text')]
final class TextModule extends Module
{
    #[Text('Überschrift')]
    public string $headline = '';

    #[Textarea('Text', rows: 6)]
    public string $text = '';

    public function output(): string
    {
        $html = '' !== $this->headline ? '<h2>' . escape($this->headline) . '</h2>' : '';
        foreach (preg_split('~\n\s*\n~', trim($this->text)) ?: [] as $paragraph) {
            $html .= '<p>' . nl2br(escape(trim($paragraph))) . '</p>';
        }

        return '<section class="text">' . $html . '</section>';
    }
}
