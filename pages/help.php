<?php

use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Util\Markdown\Markdown;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

// README (introduction) and developer reference, markup like the core docs page (.rex-docs is a flex row:
// .rex-docs-content holds the text); omit images (relative paths for the repository) in the backend
foreach ([I18n::rawMsg('fluid_backend_page_help') => 'README.md', I18n::rawMsg('fluid_backend_help_developer') => 'docs/entwickler.md'] as $title => $file) {
    $md = (string) @file_get_contents(dirname(__DIR__) . '/' . $file);
    $md = (string) preg_replace('~^\s*!\[[^\]]*\]\([^)]*\)\s*$~m', '', $md);
    $md = (string) preg_replace('~\|\s*!\[[^\]]*\]\([^)]*\)\s*\|\s*!\[[^\]]*\]\([^)]*\)\s*\|~', '', $md);
    // table of contents (h2/h3) in the sidebar from 1200px like the core docs page; malformed headings: text only
    try {
        [$toc, $html] = Markdown::factory()->parseWithToc($md, 2, 3);
    } catch (RuntimeException) {
        [$toc, $html] = ['', Markdown::factory()->parse($md)];
    }
    $sidebar = '' !== $toc ? '<div class="rex-docs-sidebar"><nav class="rex-nav-toc">' . $toc . '</nav></div>' : '';
    echo new Section(title: $title, body: Html::raw('<div class="rex-docs">' . $sidebar . '<article class="rex-docs-content">' . $html . '</article></div>'))->render();
}
