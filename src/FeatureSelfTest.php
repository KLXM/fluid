<?php

namespace Klxm\Fluid;

use Klxm\Fluid\Data\Detail;
use Klxm\Fluid\RecordUrl\RecordRef;
use Klxm\Fluid\RecordUrl\RecordUrlCallback;
use Klxm\Fluid\RecordUrl\RecordUrlConfig;
use Klxm\Fluid\RecordUrl\RecordUrlParam;
use Klxm\Fluid\RecordUrl\RecordUrlPattern;
use Klxm\Fluid\RecordUrl\RecordUrls;
use InvalidArgumentException;
use Klxm\Fluid\Data\ListTemplates;
use Redaxo\Core\Content\Article;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\Permission;
use Throwable;

use function array_slice;
use function count;
use function in_array;

use const JSON_UNESCAPED_UNICODE;

/**
 * Self-test of the features from 1.0.0-beta.10 on (`console fluid:selftest`): one method per group, without changing data.
 *
 *  - Permissions: lock and module permission (Lock), section options only with the design permission, role migration (Perm).
 *  - List templates: template fields, applying, unchanged without template, missing template, prefix of the YForm fields,
 *    templates from the extension point.
 *  - Menu: settings „Einträge im Menü“, without a setting the menu stays unchanged.
 *  - Core fragments: the column view in the backend (Backend\SliceGrid) still overrides deprecated core fragments – fails
 *    loudly as soon as the core removes or renames them, so the next core update shows it before the backend breaks.
 *  - Knowledge: chapter tree (numbers, custom numbers, reading order, loops, missing parent chapters), previous/next, sections.
 *
 * @internal
 */
final class FeatureSelfTest
{
    private int $ok = 0;
    /** @var list<string> */
    private array $fails = [];

    /** @return array<string, callable(): array{ok: int, fails: list<string>}> groups for the console */
    public static function groups(): array
    {
        return [
            'Permissions' => static fn () => new self()->run('rights'),
            'List templates' => static fn () => new self()->run('listTemplates'),
            'Menu' => static fn () => new self()->run('menu'),
            'Knowledge' => static fn () => new self()->run('knowledge'),
            'Record addresses' => static fn () => new self()->run('recordUrls'),
            'Template head' => static fn () => new self()->run('kitHead'),
            'Core fragments (backend grid)' => static fn () => new self()->run('coreFragments'),
        ];
    }

    /** @return array{ok: int, fails: list<string>} */
    private function run(string $method): array
    {
        try {
            $this->{$method}();
        } catch (Throwable $e) {
            $this->fails[] = $method . ': ' . $e->getMessage();
        }

        return ['ok' => $this->ok, 'fails' => $this->fails];
    }

    private function eq(string $label, mixed $got, mixed $want): void
    {
        if ($got === $want) {
            ++$this->ok;
        } else {
            $this->fails[] = $label . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ' instead of ' . json_encode($want, JSON_UNESCAPED_UNICODE);
        }
    }

    // ------------------------------------------------------------------ Core fragments (Backend\SliceGrid)

    /**
     * Backend\SliceGrid overrides core/structure/content/slice_list.php (variable `content`) and parses module_select.php.
     * The core deprecated the fragment system („removed before the 6.0 release“); when it goes, SliceGrid needs the
     * replacement of the new content editor.
     */
    private function coreFragments(): void
    {
        $hint = ' – Backend\SliceGrid needs adapting to the new content editor';
        $fragment = 'Redaxo\Core\View\Fragment';
        $this->eq('Fragment class with addDirectory()' . $hint, class_exists($fragment) && method_exists($fragment, 'addDirectory'), true);
        $core = dirname((string) new \ReflectionClass(\Redaxo\Core\Core::class)->getFileName(), 2);
        foreach (['slice_list', 'module_select'] as $name) {
            $this->eq('Core fragment ' . $name . '.php' . $hint, is_file($core . '/fragments/core/structure/content/' . $name . '.php'), true);
        }
        $page = (string) @file_get_contents($core . '/pages/structure/content.edit.php');
        $this->eq('Content page renders slice_list.php with `content`' . $hint, str_contains($page, "'core/structure/content/slice_list.php'") && str_contains($page, "setVar('content'"), true);
        $this->eq('Own override of slice_list.php', is_file(FluidAddon::instance()->getPath('fragments/core/structure/content/slice_list.php')), true);
    }

    // ------------------------------------------------------------------ Permissions

    private function rights(): void
    {
        $this->eq('Without module permission', Lock::reasonFor(false, false, true), 'perm');
        $this->eq('Locked without permission', Lock::reasonFor(true, true, false), 'lock');
        $this->eq('Locked with permission', Lock::reasonFor(true, true, true), '');
        $this->eq('Unlocked', Lock::reasonFor(true, false, false), '');
        $stored = ['background' => 'muted', 'spaceTop' => 'large', 'lock' => true];
        $input = ['background' => 'dark', 'spaceTop' => 'none', 'anchor' => 'x', 'col' => 2, 'lock' => '0'];
        $this->eq('Without design: section stays, column follows', Lock::tunesFor(false, false, $stored, $input), ['background' => 'muted', 'spaceTop' => 'large', 'col' => 2, 'lock' => true]);
        $this->eq('Design level 1: section yes, lock stays', Lock::tunesFor(true, false, $stored, $input), ['background' => 'dark', 'spaceTop' => 'none', 'anchor' => 'x', 'col' => 2, 'lock' => true]);
        $this->eq('Level 2 unlocks', Lock::tunesFor(true, true, $stored, $input), ['background' => 'dark', 'spaceTop' => 'none', 'anchor' => 'x', 'col' => 2]);
        $this->eq('Level 2 locks', Lock::tunesFor(true, true, [], ['lock' => '1'])['lock'] ?? null, true);
        $this->eq('Copy without permission is unlocked', Lock::forCopy(null, ['lock' => true, 'background' => 'muted']), ['background' => 'muted']);
        $role = '{"general":null,"options":"|moveSlice[]|","modules":"all"}';
        $once = Perm::withDesign($role);
        $this->eq('Role gets both options', null !== $once && str_contains($once, '|moveSlice[]|fluid[design]|fluid[design_full]|'), true);
        $this->eq('Migration idempotent', Perm::withDesign((string) $once), null);
        $this->eq('Empty options', json_decode((string) Perm::withDesign('{"options":null}'), true)['options'] ?? null, '|fluid[design]|fluid[design_full]|');
        $this->eq('Options registered', Permission::has(Perm::DESIGN) && Permission::has(Perm::DESIGN_FULL), true);
    }

    // ------------------------------------------------------------------ List templates

    private function listTemplates(): void
    {
        $m = BlockModule::classFor('fluid.datalist');
        if (null === $m) {
            // the element „Datenliste“ comes with a kit (fluid_plus) – fluid alone has none, nothing to check
            ++$this->ok;

            return;
        }
        $keys = ListTemplates::keys($m);
        $this->eq('Display belongs to the template', in_array('variant', $keys, true), true);
        $this->eq('Table, title, condition and URLs stay with the block', array_values(array_intersect($keys, ['table', 'title', 'title_field', 'filter_field', 'detail', 'template', 'limit'])), []);
        $data = ['table' => 'rex_x', 'variant' => 'cards', 'size' => 's', 'title' => 'Hallo'];
        $this->eq('Unchanged without template', ListTemplates::resolve($m, $data), $data);
        $this->eq('Missing template: own values', ListTemplates::resolve($m, $data + ['template' => 'gibt-es-nicht']), $data + ['template' => 'gibt-es-nicht']);
        $tpl = ['variant' => 'table', 'options' => ['table_sort' => true, 'image_field' => 'bild', 'sort_field' => 'rex_x.datum']];
        $out = ListTemplates::apply($m, $data, $tpl, 'rex_x');
        $this->eq('Template sets the display', $out['variant'], 'table');
        $this->eq('Template option', $out['table_sort'], true);
        $this->eq('Field without prefix gets the table', $out['image_field'], 'rex_x.bild');
        $this->eq('Field with prefix stays', $out['sort_field'], 'rex_x.datum');
        $this->eq('Missing option = field default', $out['size'], 'm');
        $this->eq('Content stays with the block', $out['title'], 'Hallo');
        $opts = ListTemplates::optionsFrom($m, ['variant' => 'list', 'image_field' => 'rex_x.bild', 'title' => 'nicht'], 'rex_x');
        $this->eq('Save as template: prefix removed, template fields only', [$opts['variant'] ?? null, $opts['image_field'] ?? null, isset($opts['title'])], ['list', 'bild', false]);
        // Extension point: an extension's template, only for its table
        Extension::register('FLUID_LIST_TEMPLATES', static function (ExtensionPoint $ep): array {
            return (array) $ep->subject + ['selbsttest' => ['name' => 'Selbsttest', 'tables' => ['rex_selbsttest'], 'default' => true, 'options' => ['variant' => 'list']]];
        });
        $code = ListTemplates::code($m, 'rex_selbsttest');
        $this->eq('Template from the extension point', isset($code['ext:selbsttest']) ? [$code['ext:selbsttest']['variant'], $code['ext:selbsttest']['locked']] : null, ['list', true]);
        $this->eq('Only for its table', isset(ListTemplates::code($m, 'rex_andere')['ext:selbsttest']), false);
        $this->eq('Preview per display', str_contains(ListTemplates::preview('table'), '<svg') && str_contains(ListTemplates::preview('table'), 'aria-hidden="true"'), true);
    }

    // ------------------------------------------------------------------ Addresses of records

    private function recordUrls(): void
    {
        $before = RecordUrls::$config;
        $home = Article::getSiteStartArticleId();
        $language = Language::getStartId();
        $config = ['table' => 'rex_selbsttest', '_article' => $home, '_language' => $language];
        $page = Address::url($home, $language);
        try {
            RecordUrls::$config = null;
            $this->eq('Default', Detail::url('/projekte/?eintrag=1&fluid_edit=1', 'Titel', 5, $config), '/projekte/?fluid_edit=1&eintrag=5');
            $this->eq('Core address', Detail::url('./index.php?article_id=3&amp;language=1', 'Titel', 5), './index.php?article_id=3&language=1&eintrag=5');
            RecordUrls::$config = new RecordUrlConfig(['rex_selbsttest' => 'probe-id']);
            $this->eq('URL profile (parameter)', Detail::url($page, 'Titel', 5, $config), Address::url($home, $language, ['probe-id' => 5]));
            $this->eq('Parameters stay', str_contains(Detail::url('/x?fluid_edit=1', 'Titel', 5, $config), 'fluid_edit=1'), true);
            $this->eq('Read from an address', RecordUrls::fromQuery('rex_selbsttest', ['probe-id' => '5']), 5);
            $this->eq('Other table: default', Detail::url('/x', 'Titel', 5, ['table' => 'rex_andere'] + $config), '/x?eintrag=5');
            RecordUrls::$config = new RecordUrlConfig(['rex_selbsttest' => new RecordUrlCallback(static fn (RecordRef $r): ?string => null, static fn (): ?int => null)]);
            $this->eq('Profile without address: default', Detail::url('/x', 'Titel', 5, $config), '/x?eintrag=5');
            RecordUrls::$config = new RecordUrlConfig(['rex_selbsttest' => 'probe-id', 'rex_selbsttest@' . $home => new RecordUrlPattern('{page}/probe/{slug}-{id}', static fn (): ?int => 7)]);
            $this->eq('Trigger in the path, for one page', Detail::url($page, 'Über Öl', 5, $config), str_contains($page, '?') ? Address::url($home, $language) . '&eintrag=5' : rtrim($page, '/') . '/probe/ueber-oel-5');
            $this->eq('Other page: profile of the table', RecordUrls::for('rex_selbsttest', $home + 1) instanceof RecordUrlParam, true);
        } finally {
            RecordUrls::$config = $before;
        }
    }

    // ------------------------------------------------------------------ KitHead (own templates)

    private function kitHead(): void
    {
        $marker = KitHead::render();
        $html = '<html><head>' . $marker . '</head><body>' . $marker . '</body></html>';
        $out = KitHead::replace($html);
        $this->eq('Marker replaced once (first one)', [substr_count($out, $marker), str_contains($out, '</head><body>' . $marker)], [1, true]);
        $attrs = KitHead::htmlAttributes();
        $this->eq('html attributes', [str_starts_with($attrs, 'class="no-js '), str_contains($attrs, 'data-fluid-classes="')], [true, true]);
        $this->eq('Native kit class', Kit::get('native')?->htmlClass() ?? 'kit-native', 'kit-native');
    }

    // ------------------------------------------------------------------ Menu

    private function menu(): void
    {
        $this->eq('Off by default', Data\MenuEntries::config(null), ['mode' => '', 'limit' => 12]);
        $this->eq('Sanitising', Data\MenuEntries::config(['menu_entries' => 'quatsch', 'menu_limit' => 999]), ['mode' => '', 'limit' => 50]);
        $this->eq('Two levels', Data\MenuEntries::config(['menu_entries' => 'two', 'menu_limit' => '5']), ['mode' => 'two', 'limit' => 5]);
        $this->eq('Unchanged without setting', Data\MenuEntries::extend([['id' => 0, 'label' => 'A', 'href' => '/a', 'current' => false, 'active' => false, 'children' => []]], 1),
            [['id' => 0, 'label' => 'A', 'href' => '/a', 'current' => false, 'active' => false, 'children' => []]]);
    }

    // ------------------------------------------------------------------ Knowledge

    private function knowledge(): void
    {
        $rows = [
            ['id' => 1, 'parent' => 0, 'title' => 'Einleitung', 'number' => '', 'sort' => 1, 'area' => ''],
            ['id' => 2, 'parent' => 0, 'title' => 'Praxis', 'number' => '', 'sort' => 2, 'area' => ''],
            ['id' => 3, 'parent' => 2, 'title' => 'B-Teil', 'number' => '', 'sort' => 0, 'area' => ''],
            ['id' => 4, 'parent' => 2, 'title' => 'A-Teil', 'number' => '', 'sort' => 0, 'area' => ''],
            ['id' => 5, 'parent' => 4, 'title' => 'Tief', 'number' => '', 'sort' => 0, 'area' => ''],
            ['id' => 6, 'parent' => 0, 'title' => 'Anhang', 'number' => 'A', 'sort' => 3, 'area' => ''],
            ['id' => 7, 'parent' => 6, 'title' => 'Liste', 'number' => '', 'sort' => 0, 'area' => ''],
            ['id' => 8, 'parent' => 9, 'title' => 'Schleife 1', 'number' => '', 'sort' => 9, 'area' => ''],
            ['id' => 9, 'parent' => 8, 'title' => 'Schleife 2', 'number' => '', 'sort' => 9, 'area' => ''],
            ['id' => 10, 'parent' => 99, 'title' => 'Ohne Oberkapitel', 'number' => '', 'sort' => 8, 'area' => ''],
        ];
        $tree = Data\Knowledge::build($rows);
        $num = static fn (int $id) => $tree['nodes'][$id]['number'];
        $this->eq('Automatic numbers', [$num(1), $num(2), $num(4), $num(3), $num(5)], ['1', '2', '2.1', '2.2', '2.1.1']);
        $this->eq('Number can be overridden, children follow', [$num(6), $num(7)], ['A', 'A.1']);
        $this->eq('Reading order', array_slice($tree['order'], 0, 5), [1, 2, 4, 5, 3]);
        $this->eq('Missing parent chapter = top level', in_array(10, $tree['roots'], true), true);
        $this->eq('Loop does not break', count($tree['order']), 10);
        $this->eq('Parent chapters', array_column(Data\Knowledge::ancestors($tree, 5), 'id'), [2, 4]);
        [$prev, $next] = Data\Knowledge::neighbours($tree, 4);
        $this->eq('Previous/next', [$prev['id'] ?? null, $next['id'] ?? null], [2, 5]);
        [$html, $secs] = Data\Knowledge::sections('<h2>Erster Teil</h2><p>x</p><h2 id="da">Zweiter</h2>');
        $this->eq('Sections with anchors', [$secs, str_contains($html, 'id="kn-s-1"')], [[['id' => 'kn-s-1', 'title' => 'Erster Teil'], ['id' => 'da', 'title' => 'Zweiter']], true]);
    }
}
