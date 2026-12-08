<?php

use Redaxo\Core\Backend\Controller;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Util\Markdown\Markdown;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;

// Two subpages with this file: „help“ = README (introduction), „developer“ = developer reference. Markup like the core
// docs page (.rex-docs is a flex row: .rex-docs-content holds the text); omit images (relative paths for the repository)
$developer = 'developer' === Controller::getCurrentPagePart(2);
foreach ($developer ? [I18n::rawMsg('fluid_backend_help_developer') => 'docs/entwickler.md'] : [I18n::rawMsg('fluid_backend_page_help') => 'README.md'] as $title => $file) {
    $md = (string) @file_get_contents(dirname(__DIR__) . '/' . $file);
    $md = (string) preg_replace('~^\s*!\[[^\]]*\]\([^)]*\)\s*$~m', '', $md);
    $md = (string) preg_replace('~\|\s*!\[[^\]]*\]\([^)]*\)\s*\|\s*!\[[^\]]*\]\([^)]*\)\s*\|~', '', $md);
    // links between the two documents point to the other subpage
    $md = (string) preg_replace('~\]\((?:\.\./)?docs/entwickler\.md(#[^)]*)?\)~', '](index.php?page=fluid/developer$1)', $md);
    $md = (string) preg_replace('~\]\((?:\.\./)?README\.md(#[^)]*)?\)~', '](index.php?page=fluid/help$1)', $md);
    // table of contents (h2/h3) in the sidebar from 1200px like the core docs page; malformed headings: text only
    try {
        [$toc, $html] = Markdown::factory()->parseWithToc($md, 2, 3);
    } catch (RuntimeException) {
        [$toc, $html] = ['', Markdown::factory()->parse($md)];
    }
    $sidebar = '' !== $toc ? '<div class="rex-docs-sidebar"><nav class="rex-nav-toc">' . $toc . '</nav></div>' : '';
    echo new Section(title: $title, body: Html::raw('<div class="rex-docs">' . $sidebar . '<article class="rex-docs-content">' . $html . '</article></div>'))->render();
}
