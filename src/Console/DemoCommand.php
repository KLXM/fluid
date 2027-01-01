<?php

namespace Klxm\Fluid\Console;

use DateTimeImmutable;
use Klxm\Fluid\BlockModule;
use Klxm\Fluid\Data\FluidLanguage;
use Klxm\Fluid\Data\YFormBridge;
use Klxm\Fluid\Extension\AsFluidDemo;
use Klxm\Fluid\FluidAddon;
use Klxm\Fluid\Kit;
use Klxm\Fluid\PageSettings;
use Klxm\Fluid\Rewrite;
use Klxm\Fluid\Settings;
use Klxm\Meta\Alt;
use Redaxo\Core\Cache\Cache;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Console\AbstractCommand;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleCache;
use Redaxo\Core\Content\ArticleHandler;
use Redaxo\Core\Content\ArticleRevision;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Content\CategoryHandler;
use Redaxo\Core\Content\ContentHandler;
use Redaxo\Core\Content\Module;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Language\LanguageHandler;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\MediaPool\MediaHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpFoundation\File\File;
use Yakamara\YForm\Field\Date;
use Yakamara\YForm\Table\Tables;

use function count;
use function dirname;
use function in_array;
use function is_array;
use function is_string;
use function sprintf;

use const PATHINFO_FILENAME;

/**
 * Creates the demo pages of a kit (start article + categories for the menu + blocks).
 * Block types the kit does not offer (yet) are skipped.
 *
 * @internal
 */
#[AsCommand(name: 'fluid:demo', description: 'Creates demo pages: the demo of the active kit (--set=fluid) or the content of another package (#[AsFluidDemo]); --replace replaces all content – test installations only')]
final class DemoCommand extends AbstractCommand
{
    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Create even if articles already exist')] bool $force = false,
        #[Option(description: 'Delete all categories, articles and slices first (test installations only!)')] bool $replace = false,
        #[Option(description: 'Content: fluid (demo of the active kit) or a set of another package (#[AsFluidDemo]); default: the kit demo, else the only set')] string $set = '',
        #[Option(description: 'Reset the kit design to its defaults')] bool $resetDesign = false,
        #[Option(description: 'Only append these demo pages (slugs, comma-separated), e.g. daten or redaxo-6,projekt – existing content stays')] string $page = '',
        #[Option(description: 'Only write sample rows into the demo YForm tables (tables are classes in the project)')] bool $yform = false,
        #[Option(description: 'Import the demo images of the set into the media pool (existing ones stay)')] bool $media = false,
        #[Option(name: 'media-dir', description: 'Import further files from this folder into the media pool (existing ones stay), e.g. a trailer that is not in the kit')] string $mediaDir = '',
        #[Option(description: 'Set a design preset, e.g. redaxo (with REDAXO logo from the core), kanzlei, handwerk …; on a website with pages only the preset')] string $design = '',
        #[Option(name: 'kit', description: 'Kit that --design applies to (default: the selected one), e.g. native')] string $designKit = '',
        #[Option(description: 'With --page: refill existing pages (their blocks in the start language are replaced, page and URL stay)')] bool $update = false,
        #[Option(name: 'lang', description: 'Create a translation of the existing demo pages (language code, e.g. en; texts from the translation of the set)')] string $translate = '',
    ): int {
        $set = self::resolve($set);
        if ($media) {
            $io->note(self::media(self::set($set)));
        }
        if ('' !== $mediaDir) {
            if (!is_dir($mediaDir)) {
                $io->error('Folder not found: ' . $mediaDir);

                return Command::FAILURE;
            }
            $io->note(self::media(self::set($set), $mediaDir));
        }
        if ($yform) {
            $demo = require self::demoFile($set);
            if (!isset($demo['yform']) || !YFormBridge::available()) {
                $io->error('No YForm tables in this demo, or YForm is missing.');

                return Command::FAILURE;
            }
            $io->success(self::yform($demo['yform']));

            return Command::SUCCESS;
        }
        if ($resetDesign) {
            FluidAddon::instance()->removeConfig('design.' . Kit::active()->key());
            $io->note('Design reset.');
        }
        $sql = Sql::factory();
        if ('' !== $page || '' !== $translate) {
            $force = true;
            $replace = false;
        }
        if ($replace) {
            // Structure has foreign keys (article ↔ category): briefly disable them to empty the test installation
            $sql->setQuery('SET FOREIGN_KEY_CHECKS = 0');
            foreach (['rex_article_slice_history', 'rex_article_slice', 'rex_article_translation', 'rex_category_translation', 'rex_article', 'rex_category'] as $table) {
                $sql->setQuery('DELETE FROM ' . $table);
            }
            $sql->setQuery('SET FOREIGN_KEY_CHECKS = 1');
            Cache::delete();
            $io->note('All content deleted.');
        } elseif (!$force && $sql->getArray('SELECT id FROM rex_article LIMIT 1')) {
            // Website with pages: only set the design preset
            if ('' !== $design) {
                $io->note(self::design($design, $designKit));

                return Command::SUCCESS;
            }
            // only media imported (--media, --media-dir): done, the pages stay
            if ($media || '' !== $mediaDir) {
                return Command::SUCCESS;
            }
            $io->error('Articles already exist. Use --force to create anyway, --replace to delete everything first.');

            return Command::FAILURE;
        }

        // Editing on the website works in the working version (draft → publish)
        Core::setConfig('article_work_version', true);

        $kit = Kit::active();
        $kit->definition();
        // demo pages come with a kit (fluid_plus: kit "NativeCSS") or another package (#[AsFluidDemo]) – fluid alone has none
        if (!self::available($set)) {
            $io->error('fluid' === $set ? 'No demo content: the active kit brings no demo.php. Demo pages come with a kit, e.g. "NativeCSS" from klxm/fluid_plus.'
                : 'Unknown demo set "' . $set . '" – sets: ' . (implode(', ', [...(is_file(self::demoFile('fluid')) ? ['fluid'] : []), ...array_keys(self::sets())]) ?: 'none') . '.');

            return Command::FAILURE;
        }
        /** @var array{pages: list<array<string, mixed>>} $demo */
        $demo = require self::demoFile($set);
        $lang = Language::getStartId();
        $ids = [];
        $kept = [];   // existing pages (only moved): do not create blocks
        // Create pages that need an AddOn (e.g. YForm) only if it is available
        $demo['pages'] = array_values(array_filter($demo['pages'], static fn (array $p) => 'yform' !== ($p['requires'] ?? null) || YFormBridge::available()));
        // All pages of the demo (for pages and links that already exist: found by title)
        $all = $demo['pages'];
        if ('' !== $page) {
            $slugs = array_map('trim', explode(',', $page));
            $demo['pages'] = array_values(array_filter($demo['pages'], static fn (array $p) => in_array($p['slug'], $slugs, true)));
            if (count($demo['pages']) !== count($slugs)) {
                $io->error('Not all demo pages found: ' . $page . ' (or a required AddOn is missing).');

                return Command::FAILURE;
            }
        }
        if (isset($demo['yform']) && YFormBridge::available()) {
            $io->note(self::yform($demo['yform']));
        }

        // Page of an earlier run (e.g. parent page when appending with --page): by its title
        // 'renamed_from' => ['Alter Titel']: a renamed page is found by its previous titles (start language) and renamed below
        $existing = static function (string $slug) use ($all): ?int {
            $def = array_find($all, static fn (array $p) => $p['slug'] === $slug);
            if (null === $def) {
                return null;
            }
            foreach ([(string) $def['title'], ...(array) ($def['renamed_from'] ?? [])] as $title) {
                $row = Sql::factory()->getArray('SELECT article_id FROM rex_article_translation WHERE name = ? AND language_id = ? ORDER BY article_id LIMIT 1',
                    [$title, Language::getStartId()]);
                if (isset($row[0])) {
                    return (int) $row[0]['article_id'];
                }
            }

            return null;
        };
        // existing page with a previous title: new name, address from it (the old one redirects automatically)
        $rename = static function (int $id, array $def) use ($lang, $io): void {
            $article = Article::get($id, $lang);
            $title = (string) $def['title'];
            if (null === $article || $article->name === $title) {
                return;
            }
            // like PageSettings::save(): the article name and, for a menu item, the category name
            ArticleHandler::edit($id, $lang, ['name' => $title, 'template' => $article->templateKey]);
            if (null !== Category::get($id, $lang)) {
                CategoryHandler::edit($id, $lang, ['name' => $title]);
            }
            $io->note('"' . $article->name . '" is now called "' . $title . '".');
        };
        if ('' !== $translate) {
            return self::translate($io, $set, $translate, $demo['pages'], $all, $existing, $kit, (array) ($demo['yform'] ?? []));
        }

        // 1. Pages: menu items as categories, all others as articles on the top level
        $prio = 1 + (int) ($sql->getArray('SELECT MAX(priority) AS p FROM rex_category')[0]['p'] ?? 0);
        foreach ($demo['pages'] as $def) {
            $slug = (string) $def['slug'];
            // Start page and pages outside the menu (imprint, privacy): articles on the top level;
            // 'parent' => 'slug': page inside a menu page (e.g. posts of a blog, details under 'post')
            if (!empty($def['is_home']) || empty($def['menu'])) {
                // with --page: reuse an existing page (start page = start article of the website) instead of creating a second one
                $old = '' !== $page ? (!empty($def['is_home']) ? (int) Core::getConfig('start_article_id', 0) : (int) $existing($slug)) : 0;
                if ($old > 0 && null !== Article::get($old, $lang)) {
                    $rename($old, $def);
                    $ids[$slug] = $old;
                    if ($update) {
                        Sql::factory()->setQuery('DELETE FROM rex_article_slice WHERE article_id = ? AND language_id = ?', [$old, $lang]);
                        // posts: excerpt, image, date, author and tags as in the definition as well
                        if (isset($def['post']) && ($art = Article::get($old, $lang))) {
                            $post = (array) $def['post'];
                            PageSettings::save($art, $art->name, true, (string) ($post['excerpt'] ?? ''), (string) ($post['image'] ?? ''), false);
                            self::newsMeta($art, (string) ($post['date'] ?? date('Y-m-d')), (string) ($post['author'] ?? ''), (string) ($post['tags'] ?? ''));
                        }
                        $io->note('"' . $def['title'] . '" is refilled.');
                    } else {
                        $kept[$slug] = true;
                    }
                    continue;
                }
                $parent = isset($def['parent']) ? ($ids[(string) $def['parent']] ?? $existing((string) $def['parent'])) : null;
                // Template „fluid“ (FluidTemplate) – styled by the chosen kit
                $ids[$slug] = ArticleHandler::add(['category_id' => $parent, 'priority' => !empty($def['is_home']) ? 1 : 99, 'name' => (string) $def['title'], 'template' => 'fluid'])->id;
                ArticleHandler::changeStatus($ids[$slug], $lang, 1);
                if (isset($def['post']) && ($art = Article::get($ids[$slug], $lang))) {
                    $post = (array) $def['post'];
                    PageSettings::save($art, $art->name, true, (string) ($post['excerpt'] ?? ''), (string) ($post['image'] ?? ''), false);
                    self::newsMeta($art, (string) ($post['date'] ?? date('Y-m-d')), (string) ($post['author'] ?? ''), (string) ($post['tags'] ?? ''));
                }
                if (!empty($def['is_home'])) {
                    Core::setConfig('start_article_id', $ids[$slug]);
                    Core::setConfig('notfound_article_id', $ids[$slug]);
                }
                continue;
            }
            // 'parent' => 'slug' on a menu page: subpage in the menu (category in the category)
            $parentCat = isset($def['parent']) ? ($ids[(string) $def['parent']] ?? $existing((string) $def['parent'])) : null;
            // Menu page only exists as a page without menu entry (formerly „aus dem Menü genommen“): turn it back into a menu item
            // instead of creating a second one – content and address stay
            if ('' !== $page && null !== ($old = $existing($slug)) && null === Category::get($old)) {
                ArticleHandler::convertToCategory($old);
                Category::clearInstancePool();
                Category::clearInstanceListPool();
                Article::clearInstancePool();
                Article::clearInstanceListPool();
                $io->note('"' . $def['title'] . '" is back in the menu.');
            }
            // Page already exists (e.g. from an earlier run on the top level): move it to the new place with --page,
            // content stays – with --update the blocks are replaced
            if ('' !== $page && null !== ($old = $existing($slug)) && null !== ($oldCat = Category::get($old))) {
                if (null !== $parentCat && $oldCat->parentId !== $parentCat) {
                    CategoryHandler::move($old, $parentCat);
                    $io->note('"' . $def['title'] . '" moved (existing content stays).');
                }
                $rename($old, $def);
                $ids[$slug] = $old;
                if ($update) {
                    Sql::factory()->setQuery('DELETE FROM rex_article_slice WHERE article_id = ? AND language_id = ?', [$old, $lang]);
                    $io->note('"' . $def['title'] . '" is refilled.');
                } else {
                    $kept[$slug] = true;
                }
                continue;
            }
            $id = CategoryHandler::add(['parent_id' => $parentCat, 'priority' => null !== $parentCat ? 99 : $prio++, 'name' => (string) $def['title'], 'status' => 1])->id;
            $sql->setQuery('UPDATE rex_article_translation SET template = ?, status = 1 WHERE article_id = ?', ['fluid', $id]);
            $ids[$slug] = $id;
            if (!empty($def['blog'])) {
                self::newsArea($id);
            }
        }

        // Subpages in the menu in the order of the demo (pages moved with --page or new ones would otherwise end up last)
        if ('' !== $page) {
            $parents = array_unique(array_filter(array_map(static fn (array $p): ?string => !empty($p['menu']) ? ($p['parent'] ?? null) : null, $demo['pages'])));
            foreach ($parents as $parentSlug) {
                $priority = 1;
                foreach ($all as $p) {
                    if (empty($p['menu']) || ($p['parent'] ?? null) !== $parentSlug) {
                        continue;
                    }
                    $cid = $ids[(string) $p['slug']] ?? $existing((string) $p['slug']);
                    if (null !== $cid && Category::get($cid)) {
                        CategoryHandler::edit($cid, $lang, ['priority' => $priority++]);
                    }
                }
            }
        }

        // 2. Blocks – links to demo pages (/kontakt) become redaxo://ID
        $mapLinks = static function (mixed $v) use (&$mapLinks, $ids, $existing): mixed {
            if (is_array($v)) {
                return array_map($mapLinks, $v);
            }
            if (is_string($v) && preg_match('~^/([a-z0-9-]+)(#[\w-]+)?$~', $v, $m) && null !== ($target = $ids[$m[1]] ?? $existing($m[1]))) {
                return 'redaxo://' . $target . ($m[2] ?? '');
            }
            if (is_string($v) && str_contains($v, 'href="/')) {   // links in texts: follow the page when its address changes
                return (string) preg_replace_callback('~href="/([a-z0-9-]+)(#[\w-]+)?"(?![^>]*data-link)~', static fn (array $m): string => null !== ($target = $ids[$m[1]] ?? $existing($m[1]))
                    ? $m[0] . ' data-link="redaxo://' . $target . ($m[2] ?? '') . '"' : $m[0], $v);
            }

            return $v;
        };
        // Module for the block type: the kit's own module ({kit}.{typ}), else fluid's (the modules belong to no kit)
        $moduleKey = static fn (string $type): ?string => array_find([$type, $kit->key() . '.' . $type, 'fluid.' . $type], static fn (string $k) => null !== BlockModule::classFor($k));
        $count = 0;
        $skipped = [];
        foreach ($demo['pages'] as $def) {
            if (isset($kept[(string) $def['slug']])) {
                continue;
            }
            $articleId = $ids[(string) $def['slug']];
            foreach ($def['blocks'] ?? [] as $block) {
                // ordinary REDAXO module ('native' => module key, 'values' => fields) – only if it exists in the project
                if (isset($block['native'])) {
                    if (!Module::exists((string) $block['native'])) {
                        $skipped[$block['native']] = true;
                        continue;
                    }
                    foreach (array_unique([ArticleRevision::LIVE, FluidAddon::revision()]) as $rev) {
                        ContentHandler::addSlice($articleId, $lang, 1, (string) $block['native'], (array) ($block['values'] ?? []), revision: $rev);
                    }
                    ++$count;
                    continue;
                }
                $key = $moduleKey((string) $block['type']);
                if (null === $key) {
                    $skipped[$block['type']] = true;
                    continue;
                }
                // Layout: followed by its column blocks ('children' => [[column, block], …]) as separate slices with tunes.col
                $slices = [[$key, $block['data'] ?? [], $block['tunes'] ?? []]];
                foreach ($block['children'] ?? [] as [$col, $child]) {
                    $slices[] = [$moduleKey((string) $child['type']) ?? 'fluid.' . $child['type'], $child['data'] ?? [], ['col' => $col] + ($child['tunes'] ?? [])];
                }
                foreach ($slices as [$k, $data, $tunes]) {
                    foreach (array_unique([ArticleRevision::LIVE, FluidAddon::revision()]) as $rev) {
                        ContentHandler::addSlice($articleId, $lang, 1, $k, BlockModule::store($mapLinks($data), $tunes), revision: $rev);
                    }
                    ++$count;
                }
            }
            ArticleCache::delete($articleId);
        }

        // Website settings of the demo (only empty fields) – links to demo pages become redaxo://ID.
        // A link to a deleted page also counts as empty: a new import creates the pages with new IDs.
        if (isset($demo['settings']) && '' === $page) {
            $site = Settings::all();
            $gone = static fn (mixed $v): bool => is_string($v) && 1 === preg_match('~^redaxo://(\d+)~', $v, $m) && null === Article::get((int) $m[1]);
            foreach ((array) $mapLinks($demo['settings']) as $k => $v) {
                if (!isset($site[$k]) || '' === $site[$k] || [] === $site[$k] || $gone($site[$k])) {
                    $site[$k] = $v;
                }
            }
            FluidAddon::instance()->setConfig(Settings::CONFIG, $site);
        }

        if ('' !== $design) {
            $io->note(self::design($design, $designKit));
        }
        $io->success(sprintf('%d pages with %d blocks created.%s', count($ids) - count($kept), $count, $skipped ? ' Skipped (not ported yet): ' . implode(', ', array_keys($skipped)) : ''));
        if (Rewrite::missing()) {
            $io->warning('public/.htaccess has no rewrite rules: only the start page works, subpages return 404. '
                . (null !== Rewrite::yrewriteHtaccess() ? 'Fix: cp vendor/yakamara/yrewrite/setup/.htaccess public/.htaccess (or YRewrite → Setup in the backend).' : 'Fix: see README → "Webserver".'));
        }

        return Command::SUCCESS;
    }

    /**
     * Translation of the existing demo pages (--lang=en): create the language if needed, set the title per page and put
     * it online (via the core, so that addresses are created), recreate the blocks of this language – texts from
     * demo-{set}.{code}.php (German → translation). Technical values (variants, links, code, field names …) stay.
     *
     * @param list<array<string, mixed>> $pages
     * @param list<array<string, mixed>> $all
     * @param callable(string): ?int $existing
     * @param array<string, array{rows?: list<array<string, mixed>>}> $yform Sample records: tables with a field „Sprache“ (FluidLanguage) get
     *                                                                    translated entries; existing ones without language the start language
     */
    private static function translate(SymfonyStyle $io, string $set, string $code, array $pages, array $all, callable $existing, Kit $kit, array $yform = []): int
    {
        $class = self::set($set);
        $file = null !== $class ? (string) $class::file($code) : dirname(self::demoFile($set)) . '/demo-fluid.' . $code . '.php';
        if (!is_file($file)) {
            $io->error('No translation for "' . $code . '" in set "' . $set . '".');

            return Command::FAILURE;
        }
        /** @var array<string, string> $map */
        $map = require $file;
        $language = array_find(Language::getAll(), static fn (Language $l) => $l->code === $code)
            ?? LanguageHandler::add(['code' => $code, 'name' => 'en' === $code ? 'English' : $code, 'status' => true]);
        $lang = $language->id;
        $skip = ['type', 'variant', 'icon', 'image', 'link', 'button_link', 'button2_link', 'more_link', 'ratio', 'split', 'size', 'lang', 'code', 'file', 'name',
            'title_field', 'image_field', 'text_field', 'sort_field', 'filter_field', 'sort_dir', 'meta_field', 'filter_value', 'mail_to', 'form_name', 'options',
            'module', 'value', 'client', 'place', 'date', 'year', 'background', 'online'];
        $tr = static function (mixed $v, string $key = '') use (&$tr, $map, $skip): mixed {
            if (is_array($v)) {
                $out = [];
                foreach ($v as $k => $x) {
                    $out[$k] = $tr($x, is_string($k) ? $k : $key);
                }

                return $out;
            }

            return is_string($v) && !in_array($key, $skip, true) && isset($map[$v]) ? $map[$v] : $v;
        };
        $ids = [];
        foreach ($all as $p) {
            // Start page: the start article of the website (not by title – it may already be translated)
            $id = !empty($p['is_home']) && ($start = (int) Core::getConfig('start_article_id', 0)) > 0 ? $start : $existing((string) $p['slug']);
            if (null !== $id) {
                $ids[(string) $p['slug']] = $id;
            }
        }
        $mapLinks = static function (mixed $v) use (&$mapLinks, $ids): mixed {
            if (is_array($v)) {
                return array_map($mapLinks, $v);
            }

            if (is_string($v) && str_contains($v, 'href="/')) {
                return (string) preg_replace_callback('~href="/([a-z0-9-]+)(#[\w-]+)?"(?![^>]*data-link)~', static fn (array $m): string => isset($ids[$m[1]])
                    ? $m[0] . ' data-link="redaxo://' . $ids[$m[1]] . ($m[2] ?? '') . '"' : $m[0], $v);
            }

            return is_string($v) && preg_match('~^/([a-z0-9-]+)(#[\w-]+)?$~', $v, $m) && isset($ids[$m[1]]) ? 'redaxo://' . $ids[$m[1]] . ($m[2] ?? '') : $v;
        };
        $moduleKey = static fn (string $type): ?string => array_find([$type, $kit->key() . '.' . $type, 'fluid.' . $type], static fn (string $k) => null !== BlockModule::classFor($k));
        $pagesDone = 0;
        $count = 0;
        foreach ($pages as $def) {
            $id = $ids[(string) $def['slug']] ?? null;
            if (null === $id) {
                $io->note('Page "' . $def['title'] . '" does not exist – skipped.');
                continue;
            }
            $title = $map[(string) $def['title']] ?? (string) $def['title'];
            // article name and, for a menu item, the category name (otherwise <title> keeps the start language's name)
            $art = Article::get($id, $lang);
            ArticleHandler::edit($id, $lang, ['name' => $title, 'template' => $art?->templateKey ?? 'fluid']);
            if (Category::get($id, $lang)) {
                CategoryHandler::edit($id, $lang, ['name' => $title]);
                CategoryHandler::changeStatus($id, $lang, 1);
            } else {
                ArticleHandler::changeStatus($id, $lang, 1);
            }
            // Address from the translated title (otherwise the German part the language took over on creation would remain)
            // replace existing blocks of this language (both versions)
            Sql::factory()->setQuery('DELETE FROM rex_article_slice WHERE article_id = ? AND language_id = ?', [$id, $lang]);
            foreach ($def['blocks'] ?? [] as $block) {
                if (isset($block['native'])) {
                    if (Module::exists((string) $block['native'])) {
                        foreach (array_unique([ArticleRevision::LIVE, FluidAddon::revision()]) as $rev) {
                            ContentHandler::addSlice($id, $lang, 1, (string) $block['native'], (array) $tr((array) ($block['values'] ?? [])), revision: $rev);
                        }
                        ++$count;
                    }
                    continue;
                }
                $key = $moduleKey((string) $block['type']);
                if (null === $key) {
                    continue;
                }
                $slices = [[$key, $block['data'] ?? [], $block['tunes'] ?? []]];
                foreach ($block['children'] ?? [] as [$col, $child]) {
                    $slices[] = [$moduleKey((string) $child['type']) ?? 'fluid.' . $child['type'], $child['data'] ?? [], ['col' => $col] + ($child['tunes'] ?? [])];
                }
                foreach ($slices as [$k, $data, $tunes]) {
                    foreach (array_unique([ArticleRevision::LIVE, FluidAddon::revision()]) as $rev) {
                        ContentHandler::addSlice($id, $lang, 1, $k, BlockModule::store($mapLinks($tr($data)), $tunes), revision: $rev);
                    }
                    ++$count;
                }
            }
            if (isset($def['post']) && ($art = Article::get($id, $lang))) {
                $post = (array) $tr($def['post']);
                PageSettings::save($art, $title, true, (string) ($post['excerpt'] ?? ''), (string) ($post['image'] ?? ''), false);
                self::newsMeta($art, (string) ($post['date'] ?? date('Y-m-d')), (string) ($post['author'] ?? ''), (string) ($post['tags'] ?? ''));
            }
            ArticleCache::delete($id);
            ++$pagesDone;
        }
        // Sample records (YForm): create entries in the language
        $notes = [];
        if ([] !== $yform && YFormBridge::available()) {
            $startCode = Language::get(Language::getStartId())?->code ?? '';
            foreach ($yform as $name => $t) {
                $table = Tables::find((string) $name);
                $langField = $table ? array_find($table->getFields(), static fn ($f) => $f instanceof FluidLanguage) : null;
                if (!$table || !$langField || [] === ($t['rows'] ?? [])) {
                    continue;
                }
                $col = $langField->name;
                // existing entries without language belong to the start language (otherwise they would appear in every language)
                Sql::factory()->setQuery('UPDATE `' . $table->name . '` SET `' . $col . '` = ? WHERE `' . $col . '` = \'\' OR `' . $col . '` IS NULL', [$startCode]);
                if ($table::query()->where($col, $code)->exists()) {
                    continue;
                }
                foreach ($t['rows'] as $row) {
                    $rec = $table->newRecord();
                    foreach ((array) $tr($row) as $k => $v) {
                        $rec->set((string) $k, $table->getField((string) $k) instanceof Date && is_string($v) ? new DateTimeImmutable($v) : $v);
                    }
                    $rec->set($col, $code);
                    $rec->save();
                }
                $notes[] = count($t['rows']) . ' in ' . $name;
            }
        }

        Cache::delete();
        $io->success(sprintf('%s: %d pages with %d blocks translated.%s', $language->name, $pagesDone, $count, $notes ? ' Records: ' . implode(', ', $notes) . '.' : ''));

        return Command::SUCCESS;
    }

    /** Whether the set exists: `fluid` = demo of the active kit (or the default kit) – false with fluid alone (no kit) */
    public static function available(string $set = ''): bool
    {
        return is_file(self::demoFile(self::resolve($set)));
    }

    /** Set to use: the given one; without: the demo of the active kit, else the only set of another package */
    private static function resolve(string $set): string
    {
        if ('' !== $set) {
            return $set;
        }
        $sets = self::sets();

        return is_file(self::demoFile('fluid')) || 1 !== count($sets) ? 'fluid' : (string) array_key_first($sets);
    }

    /**
     * Demo sets of other packages ({@see AsFluidDemo}).
     *
     * @return array<string, class-string> key => class
     */
    public static function sets(): array
    {
        $sets = [];
        foreach (ClassDiscovery::getInstance()->discoverByAttribute(AsFluidDemo::class) as $class => $attribute) {
            if ('fluid' !== $attribute->key && method_exists($class, 'file')) {
                $sets[$attribute->key] ??= $class;
            }
        }

        return $sets;
    }

    /** @return class-string|null class of a set of another package, null for the kit demo */
    private static function set(string $set): ?string
    {
        return 'fluid' === $set ? null : self::sets()[$set] ?? null;
    }

    private static function demoFile(string $set): string
    {
        if ('fluid' !== $set) {
            $class = self::set($set);

            return null !== $class ? (string) $class::file() : '';
        }

        return Kit::active()->file('demo.php') ?? Kit::get(Kit::DEFAULT)?->path('demo.php') ?? '';
    }

    /** Folder with demo images: of the set, else demo/media of the chosen kit or its parent kit */
    private static function demoMediaDir(?string $class): string
    {
        if (null !== $class) {
            return method_exists($class, 'media') ? (string) $class::media() : '';
        }
        foreach (Kit::active()->lineage() as $kit) {
            if (is_dir($kit->path('demo/media'))) {
                return $kit->path('demo/media');
            }
        }

        return '';
    }

    /**
     * Demo images (of the set, demo/media of the kit or another folder) into the media pool – only missing ones.
     *
     * @param class-string|null $class set of another package
     */
    private static function media(?string $class, ?string $dir = null): string
    {
        $dir ??= self::demoMediaDir($class);
        /** @var array<string, array{0: string, 1: string}> $texts */
        $texts = null !== $class && method_exists($class, 'mediaTexts') ? (array) $class::mediaTexts() : [];
        $added = [];
        foreach (glob($dir . '/*') ?: [] as $file) {
            $name = basename($file);
            if ($existing = Media::get($name)) {
                // existing demo images: add missing alt text (meta_extras)
                $alt = $texts[$name][1] ?? '';
                if ('' !== $alt && class_exists(Alt::class)) {
                    foreach (Language::getAllIds() as $languageId) {
                        if (null === Alt::of($name, $languageId) && !Alt::isDecorative($existing)) {
                            MediaHandler::edit($name, $languageId, [], ['alt' => $alt]);
                        }
                    }
                }
                continue;
            }
            $tmp = self::tmpFile($name);
            copy($file, $tmp);
            [$title, $alt] = $texts[$name] ?? [pathinfo($name, PATHINFO_FILENAME), ''];
            // Alt text (meta_extras, per language – all languages get the text) for screen readers and img()/picture()
            $res = MediaHandler::add(['category_id' => null, 'title' => $title, 'file' => new File($tmp)], '' !== $alt && class_exists(Alt::class) ? ['alt' => $alt] : [], subindexing: false);
            @unlink($tmp);
            Media::clearInstances($name);   // forget „not present“ from the check above
            $added[] = $name;
        }

        return $added ? 'Media pool: ' . implode(', ', $added) : 'Media pool: demo images already present.';
    }

    /** Set the design preset; „redaxo“ additionally with the REDAXO logo from the core (grey and white) if no logo is set yet */
    private static function design(string $preset, string $kitKey = ''): string
    {
        $kit = '' !== $kitKey ? Kit::get($kitKey) : Kit::active();
        if (null === $kit) {
            return 'Kit "' . $kitKey . '" does not exist (' . implode(', ', array_keys(Kit::all())) . ').';
        }
        $presets = (array) ($kit->design()->def()['presets'] ?? []);
        if (!isset($presets[$preset])) {
            return 'Design preset "' . $preset . '" does not exist (' . implode(', ', array_keys($presets)) . ').';
        }
        $kit->design()->save((array) $presets[$preset]['values']);
        $msg = 'Design preset "' . $presets[$preset]['label'] . '" set.';
        // directly from the configuration (Settings::all() buffers the state before the demo's settings)
        $site = (array) FluidAddon::instance()->getConfig(Settings::CONFIG, []);
        $logo = Path::core('assets/redaxo-logo.svg');
        if ('redaxo' === $preset && '' === (string) ($site['logo'] ?? '') && is_file($logo)) {
            $svg = (string) file_get_contents($logo);
            foreach (['redaxo-logo.svg' => $svg, 'redaxo-logo-weiss.svg' => preg_replace('~fill="#[0-9A-Fa-f]{6}"~', 'fill="#FFFFFF"', $svg)] as $name => $content) {
                if (!Media::get($name)) {
                    $tmp = self::tmpFile($name);
                    file_put_contents($tmp, $content);
                    MediaHandler::add(['category_id' => null, 'title' => 'REDAXO-Logo', 'file' => new File($tmp)], subindexing: false);
                    @unlink($tmp);
                    Media::clearInstances($name);
                }
            }
            $site['logo'] = 'redaxo-logo.svg';
            $site['logo_dark'] = 'redaxo-logo-weiss.svg';
            FluidAddon::instance()->setConfig(Settings::CONFIG, $site);
            $msg .= ' Logo: REDAXO.';
        }

        return $msg;
    }

    /**
     * Sample rows into the demo's YForm tables (only empty tables). The tables themselves are classes in the project
     * (#[AsTable], template: vendor/klxm/fluid/examples/yform) – YForm creates them on `console migrate`.
     *
     * @param array<string, array{rows: list<array<string, mixed>>}> $tables
     */
    private static function yform(array $tables): string
    {
        $out = [];
        foreach ($tables as $name => $t) {
            $table = Tables::find($name);
            if (!$table) {
                $out[] = $name . ' missing – copy the class from examples/yform into the project and run `console migrate`';
                continue;
            }
            if ([] === ($t['rows'] ?? []) || $table::query()->exists()) {
                continue;
            }
            foreach ($t['rows'] as $row) {
                $rec = $table->newRecord();
                foreach ($row as $k => $v) {
                    $rec->set($k, $table->getField($k) instanceof Date && is_string($v) ? new DateTimeImmutable($v) : $v);
                }
                $rec->save();
            }
            $out[] = count($t['rows']) . ' sample rows in ' . $name;
        }

        return $out ? 'YForm: ' . implode(', ', $out) : 'YForm: sample data already present.';
    }

    /** Temporary file with the name of the file in the media pool (the media pool takes over the file name) */
    private static function tmpFile(string $name): string
    {
        $dir = Path::cache('fluid-demo');
        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        return $dir . '/' . $name;
    }

    /** News of fluid_plus (demo sets with posts); without fluid_plus the posts stay normal pages */
    private static function newsMeta(Article $art, string $date, string $author, string $tags): void
    {
        $news = 'Klxm\\FluidPlus\\News\\News';
        if (class_exists($news)) {
            $news::saveMeta($art, $date, $author, $tags);
        }
    }

    private static function newsArea(int $id): void
    {
        $news = 'Klxm\\FluidPlus\\News\\News';
        if (class_exists($news)) {
            $news::setArea($id, true);
        }
    }
}
