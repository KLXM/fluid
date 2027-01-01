<?php

namespace Klxm\Fluid\Form;

use Klxm\Fluid\Backend\SliceGrid;
use Klxm\Fluid\BlockModule;
use Klxm\Fluid\Data\ListTemplates;
use Klxm\Fluid\Data\YFormBridge;
use Klxm\Fluid\Editing;
use Klxm\Fluid\Extension\FieldTypes;
use Klxm\Fluid\FluidAddon;
use Klxm\Fluid\Geo;
use Klxm\Fluid\Hotspots;
use Klxm\Fluid\Lock;
use Klxm\Fluid\Perm;
use Klxm\Fluid\RichText;
use Klxm\Maps\Maps;
use Redaxo\Core\Core;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\MediaPool\MediaCategory;
use Redaxo\Core\Translation\I18n;

use function array_filter;
use function array_key_exists;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function json_encode;
use function preg_replace;
use function Redaxo\Core\View\escape;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Form from the field schema of a block (format of the Studio kits).
 *
 * The schema is built from the field attributes (Field\BlockSchema). Field types: text, email, url, textarea, richtext,
 * select, bool, number, date, time, datetime, media, file, article, link, icon, geo, repeater (collection) and the
 * selects for media category and YForm. Options per field: name, label, type, help, required, default, max
 * (characters), min/max_value/step (number), rows, placeholder, options, multiple, width (half), variants (visible only
 * for these displays), fields/item_label/title_field/min_items/max_items (repeater).
 *
 * Field names: `{prefix}[1][field]` for the fields, `{prefix}[2][option]` for the section options. In the backend
 * (BlockModule::input()) like the core `slice[field]` and `slice[tunes][option]` – the core form reads them into the
 * module's properties.
 *
 * @internal
 */
final class FieldForm
{
    private static int $uid = 0;

    /** Block whose form is being built (field „Vorlage“ needs it) @var class-string<BlockModule>|null */
    private static ?string $module = null;

    /** Data of the form being built @var array<string, mixed> */
    private static array $data = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $tunes
     */
    /** @param bool $byProp Name inputs by property (core form) instead of by storage key */
    /** @param bool $lockable Offer locking (slices; not for blocks in records) */
    public static function render(string $module, array $data, array $tunes, string $prefix, bool $backend = true, string $dataKey = '1', string $tunesKey = '2', bool $byProp = false, bool $lockable = true): string
    {
        $p1 = '' === $dataKey ? $prefix : $prefix . '[' . $dataKey . ']';
        $p2 = $prefix . '[' . $tunesKey . ']';
        $variants = $module::variants();
        $data = self::withDefaults($module::fields(), $data, $variants);
        $variant = (string) ($data['variant'] ?? '');
        self::$module = $module;
        self::$data = $data;

        $h = '<div class="blocks-form" data-blocks-form data-variant="' . escape($variant) . '" data-a11y="' . escape(self::a11yHints()) . '">';
        $help = (string) ($module::definition()['help'] ?? '');
        if ('' !== $help) {
            $h .= '<p class="blocks-form__intro">' . escape($help) . '</p>';
        }
        $variantRow = $variants ? self::row(I18n::rawMsg('fluid_form_variant'), self::select($p1 . '[variant]', $variants, $variant, ['data-blocks-variant' => '']), '', false, 'variant') : '';
        // Tabs „Inhalt | Darstellung | Abschnitt“ on the website (as in KLXM Studio): display and #[Design] fields under
        // „Darstellung“, section options under „Abschnitt“ – only when there is more than one tab. The backend keeps one list.
        $all = $module::fields();
        $designFields = $backend ? [] : array_values(array_filter($all, static fn (array $f) => 'design' === ($f['tab'] ?? '')));
        $contentFields = $backend ? $all : array_values(array_filter($all, static fn (array $f) => 'design' !== ($f['tab'] ?? '')));
        $tabs = !$backend;
        if ($tabs) {
            $designHtml = $variantRow . ([] !== $designFields ? self::fields($designFields, $data, $p1, $backend, $byProp, '' === $variantRow) : '');
            $contentHtml = ([] !== $contentFields ? self::fields($contentFields, $data, $p1, $backend, $byProp) : '');
            if ('' !== $variantRow && '' !== $contentHtml) {
                $label = (string) ($variants[$variant] ?? $variant);
                $contentHtml = '<p class="blocks-form__chip">' . I18n::msg('fluid_form_variant') . ': <strong data-blocks-variant-label>' . escape($label) . '</strong> '
                    . '<button type="button" class="blocks-btn" data-blocks-goto="design">' . I18n::msg('fluid_form_change') . '</button></p>' . $contentHtml;
            }
        } else {
            $h .= $variantRow . self::fields($all, $data, $p1, $backend, $byProp);
        }
        // Layout: keep dragged column widths (handle on the website) when saving the form
        if (is_array($data['widths'] ?? null) && is_array($data['widths']['w'] ?? null)) {
            $h .= '<input type="hidden" name="' . escape($p1 . '[widths][preset]') . '" value="' . escape((string) ($data['widths']['preset'] ?? '')) . '">';
            foreach (array_values($data['widths']['w']) as $i => $w) {
                $h .= '<input type="hidden" name="' . escape($p1 . '[widths][w][' . $i . ']') . '" value="' . (int) $w . '">';
            }
        }

        // Section options – design only with permission (Perm::DESIGN, lock Perm::DESIGN_FULL); without permission the values
        // are kept as hidden fields (the core form in the backend saves all section options anew)
        $user = Editing::user() ?? Core::getUser();
        $design = null !== $user && Perm::can($user, Perm::DESIGN);
        $designFull = null !== $user && Perm::can($user, Perm::DESIGN_FULL);
        $hidden = static fn (string $k) => isset($tunes[$k]) && '' !== (string) $tunes[$k] && false !== $tunes[$k]
            ? '<input type="hidden" name="' . escape($p2 . '[' . $k . ']') . '" value="' . escape(true === $tunes[$k] ? '1' : (string) $tunes[$k]) . '">' : '';
        $locked = Lock::locked($tunes);
        if (!$designFull && $locked) {
            $h .= $hidden(Lock::TUNE);
        }
        if (!$design) {
            foreach (Lock::DESIGN_TUNES as $k) {
                $h .= $hidden($k);
            }
            if ($module::nestable()) {
                $cols = ['' => I18n::rawMsg('fluid_form_col_none')] + array_combine(['1', '2', '3', '4'], array_map(static fn (int $c) => I18n::rawMsg('fluid_block_column', $c), [1, 2, 3, 4]));
                $col = (string) ($tunes['col'] ?? (SliceGrid::requestedCol() ?? ''));
                $h .= '<div class="blocks-form__grid">' . self::row(I18n::rawMsg('fluid_form_col'), self::select($p2 . '[col]', $cols, $col), '', false) . '</div>';
            }

            return ($tabs ? self::tabs($h, $contentHtml, $designHtml, '') : $h) . '</div>';
        }
        $bgs = $module::kit()->backgrounds();
        $head = $h;
        $h = $tabs ? '<div class="blocks-form__grid">' : '<details class="blocks-form__tunes"' . ($locked ? ' open' : '') . '><summary>' . I18n::msg('fluid_form_section') . '</summary><div class="blocks-form__grid">';
        if ($designFull && $lockable) {
            $h .= '<div class="blocks-form__field"><input type="hidden" name="' . escape($p2 . '[' . Lock::TUNE . ']') . '" value="0"><div class="rex-check"><label class="blocks-form__check"><input type="checkbox" name="'
                . escape($p2 . '[' . Lock::TUNE . ']') . '" value="1"' . ($locked ? ' checked' : '') . '> ' . I18n::msg('fluid_form_lock') . '</label></div>'
                . '<p class="rex-field-note">' . I18n::msg('fluid_form_lock_help') . '</p></div>';
        }
        $h .= self::row(I18n::rawMsg('fluid_form_background'), self::select($p2 . '[background]', ['' => I18n::rawMsg('fluid_form_default')] + $bgs, (string) ($tunes['background'] ?? '')), I18n::rawMsg('fluid_form_background_help'), true);
        $h .= self::row(I18n::rawMsg('fluid_form_anchor'), '<input class="rex-input" type="text" name="' . escape($p2 . '[anchor]') . '" value="' . escape((string) ($tunes['anchor'] ?? '')) . '" pattern="[a-z0-9\-]*" placeholder="' . I18n::msg('fluid_form_anchor_placeholder') . '">', I18n::rawMsg('fluid_form_anchor_help'), true);
        $space = ['none' => I18n::rawMsg('fluid_form_space_none'), 'small' => I18n::rawMsg('fluid_layout_gap_small'), 'normal' => I18n::rawMsg('fluid_layout_gap_normal'), 'large' => I18n::rawMsg('fluid_layout_gap_large')];
        $h .= self::row(I18n::rawMsg('fluid_form_space_top'), self::select($p2 . '[spaceTop]', $space, (string) ($tunes['spaceTop'] ?? 'normal')), '', true);
        $h .= self::row(I18n::rawMsg('fluid_form_space_bottom'), self::select($p2 . '[spaceBottom]', $space, (string) ($tunes['spaceBottom'] ?? 'normal')), '', true);
        // Reveal effect: only if the kit offers any (kit.php → 'reveal', e.g. kit „NativeCSS“)
        if ([] !== ($reveal = $module::kit()->revealOptions())) {
            $h .= self::row(I18n::rawMsg('fluid_form_reveal'), self::select($p2 . '[reveal]', ['' => I18n::rawMsg('fluid_form_reveal_none')] + array_map(static fn (array $o) => (string) $o['label'], $reveal), (string) ($tunes['reveal'] ?? '')),
                I18n::rawMsg('fluid_form_reveal_help'), false);
        }
        if ($module::nestable()) {
            $cols = ['' => I18n::rawMsg('fluid_form_col_none')] + array_combine(['1', '2', '3', '4'], array_map(static fn (int $c) => I18n::rawMsg('fluid_block_column', $c), [1, 2, 3, 4]));
            // new block via „Block in Spalte n“ in the backend: column preselected
            $col = (string) ($tunes['col'] ?? (SliceGrid::requestedCol() ?? ''));
            $h .= self::row(I18n::rawMsg('fluid_form_col'), self::select($p2 . '[col]', $cols, $col),
                I18n::rawMsg('fluid_form_col_help'), false);
        }
        if ($tabs) {
            return self::tabs($head, $contentHtml, $designHtml, $h . '</div>') . '</div>';
        }
        $h = $head . $h . '</div></details>';

        return $h . '</div>';
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed> $data
     */
    /** Arbitrary fields (e.g. website settings) as a form on the website */
    public static function standalone(array $fields, array $data, string $base, bool $byProp = false): string
    {
        return '<div class="blocks-form" data-blocks-form>' . self::fields($fields, self::withDefaults($fields, $data), $base, false, $byProp) . '</div>';
    }

    /**
     * Fields as grid; consecutive fields of one group (core `#[Fieldset]`) together – in the backend as `<fieldset>`
     * like the core form, on the website as collapsible section (`<details>`, works without JS). A section is open when
     * it holds an empty required field, otherwise only the first one and only if nothing stands above it.
     *
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed> $data
     */
    private static function fields(array $fields, array $data, string $base, bool $backend, bool $byProp = false, bool $atTop = true): string
    {
        $h = '<div class="blocks-form__grid">';
        $count = count($fields);
        for ($i = 0; $i < $count; ++$i) {
            $gid = $fields[$i]['group_id'] ?? null;
            if (null === $gid) {
                $h .= self::field($fields[$i], $data, $base, $backend, $byProp);
                continue;
            }
            $legend = (string) ($fields[$i]['group'] ?? '');
            $first = 0 === $i && $atTop;
            $inner = '';
            $open = false;
            for (; $i < $count && ($fields[$i]['group_id'] ?? null) === $gid; ++$i) {
                $f = $fields[$i];
                $v = $data[(string) $f['name']] ?? null;
                $open = $open || (!empty($f['required']) && (null === $v || '' === $v || [] === $v));
                $inner .= self::field($f, $data, $base, $backend, $byProp);
            }
            --$i;
            $h .= $backend
                ? '<fieldset class="blocks-form__group"><legend>' . escape($legend) . '</legend><div class="blocks-form__grid">' . $inner . '</div></fieldset>'
                : '<details class="blocks-form__sec" data-blocks-sec' . ($open || $first ? ' open' : '') . '><summary>' . escape($legend) . '</summary><div class="blocks-form__grid">' . $inner . '</div></details>';
        }

        return $h . '</div>';
    }

    /**
     * @param array<string, mixed> $f
     * @param array<string, mixed> $data
     */
    private static function field(array $f, array $data, string $base, bool $backend, bool $byProp): string
    {
        $name = (string) $f['name'];
        $only = isset($f['variants']) ? ' data-variants="' . escape(implode(' ', (array) $f['variants'])) . '"' : '';
        $if = isset($f['visible_if']) ? ' data-visible-if="' . escape((string) json_encode($f['visible_if'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"' : '';
        $half = 'half' === ($f['width'] ?? '');

        return '<div class="blocks-form__field' . ($half ? ' is-half' : '') . '" data-fname="' . escape($name) . '"' . $only . $if . '>'
            . self::control($f, $data[$name] ?? null, $base . '[' . ($byProp ? (string) ($f['prop'] ?? $name) : $name) . ']', $backend, $byProp)
            . '</div>';
    }

    /**
     * Texts and words for the accessibility hints of the form (assets/form.js): vague link texts („mehr“, „hier“ –
     * WCAG 2.4.4) and an image as the only content of a link without any text (F89). In the editor's language.
     */
    private static function a11yHints(): string
    {
        return (string) json_encode([
            'vague' => I18n::rawMsg('fluid_a11y_vague_link'),
            'imageLink' => I18n::rawMsg('fluid_a11y_image_link'),
            'words' => ['hier', 'hier klicken', 'klicken sie hier', 'klick hier', 'mehr', 'mehr erfahren', 'mehr lesen', 'mehr infos', 'weiter',
                'weiterlesen', 'details', 'link', 'info', 'infos', 'here', 'click here', 'more', 'read more', 'learn more', 'continue', 'go'],
        ], \JSON_UNESCAPED_UNICODE);
    }

    /** Tabs „Inhalt | Darstellung | Abschnitt“ (ARIA tabs, assets/form.js); a single panel without tab bar */
    private static function tabs(string $head, string $content, string $design, string $section): string
    {
        $panels = array_filter(['content' => $content, 'design' => $design, 'section' => $section], static fn (string $p) => '' !== $p);
        if (count($panels) < 2) {
            return $head . implode('', $panels);
        }
        $labels = ['content' => I18n::msg('fluid_form_tab_content'), 'design' => I18n::msg('fluid_form_tab_design'), 'section' => I18n::msg('fluid_form_section')];
        $uid = 'blocks-t' . ++self::$uid;
        $bar = '';
        $body = '';
        $first = true;
        foreach ($panels as $key => $html) {
            $bar .= '<button type="button" role="tab" class="blocks-tabs__tab" id="' . $uid . '-' . $key . '" aria-controls="' . $uid . '-' . $key . '-p" aria-selected="' . ($first ? 'true' : 'false') . '" tabindex="' . ($first ? '0' : '-1') . '" data-blocks-tab="' . $key . '">' . $labels[$key] . '</button>';
            $body .= '<div role="tabpanel" class="blocks-tabs__panel" id="' . $uid . '-' . $key . '-p" aria-labelledby="' . $uid . '-' . $key . '" data-blocks-panel="' . $key . '"' . ($first ? '' : ' hidden') . '>' . $html . '</div>';
            $first = false;
        }

        return $head . '<div class="blocks-tabs" data-blocks-tabs><div role="tablist" class="blocks-tabs__list" aria-label="' . I18n::msg('fluid_form_tabs') . '">' . $bar . '</div>' . $body . '</div>';
    }

    /** @param array<string, mixed> $f */
    private static function control(array $f, mixed $value, string $name, bool $backend, bool $byProp = false): string
    {
        $type = (string) ($f['type'] ?? 'text');
        $label = (string) ($f['label'] ?? $f['name']);
        $help = (string) ($f['help'] ?? '');
        $req = !empty($f['required']) ? ' required' : '';
        $ph = isset($f['placeholder']) ? ' placeholder="' . escape((string) $f['placeholder']) . '"' : '';
        $max = isset($f['max']) ? ' maxlength="' . (int) $f['max'] . '"' : '';
        $id = 'blocks-f' . ++self::$uid;
        $n = escape($name);

        $input = match ($type) {
            'textarea' => '<textarea class="rex-input" id="' . $id . '" name="' . $n . '" rows="' . (int) ($f['rows'] ?? 3) . '"' . $req . $max . $ph . '>' . escape((string) $value) . '</textarea>',
            'richtext' => '<textarea class="rex-input" id="' . $id . '" name="' . $n . '" rows="8" data-tiptap="' . escape(RichText::profileName($f['profile'] ?? null)) . '"' . $req . '>'
                . escape(RichText::isFluid($f['profile'] ?? null) ? RichText::forEditor((string) $value) : (string) $value) . '</textarea>',
            'select' => !empty($f['multiple'])
                ? self::select($name . '[]', (array) ($f['options'] ?? []), is_array($value) ? array_map('strval', $value) : [], ['id' => $id, 'multiple' => ''])
                : self::select($name, (array) ($f['options'] ?? []), (string) $value, ['id' => $id], !$req || isset($f['placeholder']), (string) ($f['placeholder'] ?? '–')),
            'bool' => empty($f['switch'])
                ? '<input type="hidden" name="' . $n . '" value="0"><div class="rex-check"><label class="blocks-form__check"><input type="checkbox" id="' . $id . '" name="' . $n . '" value="1"' . ($value ? ' checked' : '') . '> ' . escape($label) . '</label></div>'
                // switch: backend styled by the core (data-variant), on the website like the visibility switch of the sidebar
                : '<input type="hidden" name="' . $n . '" value="0"><div class="rex-check" data-variant="switch"><label class="blocks-form__check' . ($backend ? '' : ' vis-switch') . '">'
                    . '<input type="checkbox" role="switch" id="' . $id . '" name="' . $n . '" value="1"' . ($value ? ' checked' : '') . '>'
                    . ($backend ? ' ' : '<span class="vis-switch__track" aria-hidden="true"></span>') . escape($label) . '</label></div>',
            'number' => '<input class="rex-input" type="number" id="' . $id . '" name="' . $n . '" value="' . escape((string) $value) . '"' . $req
                . (isset($f['min']) ? ' min="' . escape((string) $f['min']) . '"' : '') . (isset($f['max_value']) ? ' max="' . escape((string) $f['max_value']) . '"' : '')
                . (isset($f['step']) ? ' step="' . escape((string) $f['step']) . '"' : '') . '>',
            'color' => '<input class="rex-input" type="color" id="' . $id . '" name="' . $n . '" value="' . escape(1 === preg_match('~^#[0-9a-f]{6}$~i', (string) $value) ? (string) $value : '#000000') . '"' . $req . '>',
            'email' => '<input class="rex-input" type="email" id="' . $id . '" name="' . $n . '" value="' . escape((string) $value) . '"' . $req . $max . $ph . '>',
            'datetime' => '<input class="rex-input" type="datetime-local" id="' . $id . '" name="' . $n . '" value="' . escape(str_replace(' ', 'T', substr((string) $value, 0, 16))) . '"' . $req . '>',
            // Page (core ArticlePicker): linkmap, the ID is saved
            'article' => Picker::link(self::nameId($name), $name, '' !== (string) $value && ctype_digit((string) $value) ? 'redaxo://' . $value : (string) $value, $backend),
            // Media pool and linkmap (REDAXO popups); ID from the field name so new repeater entries stay unique
            'media', 'file' => Picker::media(self::nameId($name), $name, (string) $value, 'media' === $type, $backend, isset($f['types']) ? (array) $f['types'] : null),
            // Media category of the media pool (e.g. downloads „alle Dateien einer Kategorie“)
            'mediacategory' => self::select($name, self::mediaCategories(), (string) $value, ['id' => $id], true),
            // Table from YForm (Table Manager) – form block, data list
            'yform_table' => [] !== ($t = YFormBridge::tables())
                ? self::select($name, $t, (string) $value, ['id' => $id, 'data-yform-table' => ''], !$req)
                : '<p class="rex-field-note">' . I18n::msg(YFormBridge::available() ? 'fluid_form_no_table' : 'fluid_form_yform_required') . '</p>',
            'yform_field' => self::yformField($name, (string) $value, $id),
            // Form from YForm (#[AsForm] class in the project)
            'yform_form' => [] !== ($fo = YFormBridge::forms())
                ? self::select($name, $fo, (string) $value, ['id' => $id], !$req)
                : '<p class="rex-field-note">' . I18n::msg(YFormBridge::available() ? 'fluid_form_no_form' : 'fluid_form_yform_required') . '</p>',
            'time' => '<input class="rex-input" type="time" id="' . $id . '" name="' . $n . '" value="' . escape((string) $value) . '"' . $req . '>',
            'date' => '<input class="rex-input" type="date" id="' . $id . '" name="' . $n . '" value="' . escape((string) $value) . '"' . $req . '>',
            // Location „Breite, Länge“ – with klxm/maps: map picker and search from the address fields
            'geo' => self::geo($id, $n, (string) $value, $backend),
            'url' => '<input class="rex-input" type="url" id="' . $id . '" name="' . $n . '" value="' . escape((string) $value) . '"' . $req . $ph . ' placeholder="https://…">',
            'link' => Picker::link(self::nameId($name), $name, (string) $value, $backend),
            'repeater' => self::repeater($f, is_array($value) ? $value : [], $name, $backend, $byProp),
            'hidden' => '<input type="hidden" name="' . $n . '" value="' . escape((string) $value) . '">',
            // Markers on an image (Field\Hotspots): marker editor above one row per marker (assets/hotspots-field.js)
            'hotspots' => self::hotspots($f, $value, $name, $backend, $byProp),
            // List template (Data\ListTemplates): tiles with preview, managed in the sidebar
            'listtemplate' => null !== self::$module
                ? ListTemplates::renderInput(self::$module, $name, (string) $value, (string) (self::$data['table'] ?? ''), $label, $help, $backend)
                : '<input type="hidden" name="' . $n . '" value="' . escape((string) $value) . '">',
            // field types of other addons (#[AsFluidFieldType]), otherwise a text field
            default => FieldTypes::control($type, $f, $value, $name, $id, $backend)
                ?? '<input class="rex-input" type="text" id="' . $id . '" name="' . $n . '" value="' . escape((string) $value) . '"' . $req . $max . $ph . '>',
        };

        if ('hidden' === $type || 'listtemplate' === $type) {
            return $input;   // template: label and help are in the fieldset
        }
        if ('bool' === $type) {
            return (string) preg_replace('~ id="' . $id . '"~', ' id="' . $id . '"' . ('' !== $help ? ' aria-describedby="' . $id . '-note"' : ''), $input, 1)
                . ('' !== $help ? '<p class="rex-field-note" id="' . $id . '-note">' . escape($help) . '</p>' : '');
        }
        if ('repeater' === $type || 'hotspots' === $type) {
            return '<fieldset class="' . ($backend ? 'rex-field' : 'blocks-form__repeater') . '"><legend class="rex-field-label">' . escape($label) . '</legend>' . $input
                . ('' !== $help ? '<p class="rex-field-note">' . escape($help) . '</p>' : '') . '</fieldset>';
        }

        if ('' !== $help) {
            // help linked to the input (read out with it)
            $input = (string) preg_replace('~ id="' . $id . '"~', ' id="' . $id . '" aria-describedby="' . $id . '-note"', $input, 1);
        }

        return '<label class="rex-field-label" id="' . $id . '-label" for="' . $id . '">' . escape($label) . ('' !== $req ? ' <span class="rex-field-required" aria-hidden="true">*</span>' : '') . '</label>'
            . $input . ('' !== $help ? '<p class="rex-field-note" id="' . $id . '-note">' . escape($help) . '</p>' : '');
    }

    /**
     * @param array<string, mixed> $f
     * @param array<array-key, mixed> $items
     */
    private static function repeater(array $f, array $items, string $name, bool $backend, bool $byProp = false): string
    {
        /** @var list<array<string, mixed>> $sub */
        $sub = $f['fields'] ?? [];
        $itemLabel = (string) ($f['item_label'] ?? I18n::rawMsg('fluid_form_item'));
        $titleField = (string) ($f['title_field'] ?? ($sub[0]['name'] ?? ''));
        $maxItems = (int) ($f['max_items'] ?? 0);

        $row = static function (array $item, string $key) use ($sub, $name, $itemLabel, $titleField, $backend, $byProp): string {
            $title = trim((string) ($item[$titleField] ?? ''));
            // Select field as title: label of the option (e.g. „Montag“ instead of „1“)
            foreach ($sub as $sf) {
                if (($sf['name'] ?? '') === $titleField && 'select' === ($sf['type'] ?? '') && isset($sf['options'][$title])) {
                    $title = (string) $sf['options'][$title];
                }
            }

            $label = escape('' !== $title ? $title : $itemLabel);
            $titleProp = $titleField;
            foreach ($sub as $sf) {
                if ($byProp && ($sf['name'] ?? '') === $titleField) {
                    $titleProp = (string) ($sf['prop'] ?? $titleField);
                }
            }
            $titleAttr = 'data-blocks-item-title data-field="' . escape($titleProp) . '"';
            $fields = self::fields($sub, self::withDefaults($sub, $item), $name . '[' . $key . ']', $backend, $byProp);
            // Buttons like the core collection fields (CollectionInput): icons in the backend, characters on the website
            $tool = static fn (string $attr, string $label, string $icon, string $sign, string $class = 'blocks-btn'): string => '<button type="button" class="' . $class . '" ' . $attr
                . ' title="' . $label . '" aria-label="' . $label . '">' . ($backend ? '<i class="rex-icon ' . $icon . '" aria-hidden="true"></i>' : $sign) . '</button>';

            if ($backend) {
                // own component (fluid-rep-item, assets/form.css): single-line header with title and core button group;
                // the core handles expanding and collapsing (data-toggle="collapse", helper class .collapse/.in)
                $id = 'blocks-rep-' . self::nameId($name . '[' . $key . ']');
                $open = '' === $title;

                return '<section class="fluid-rep-item" data-blocks-item><header class="fluid-rep-item__head">'
                    . '<button type="button" class="fluid-rep-item__toggle' . ($open ? '' : ' collapsed') . '" data-toggle="collapse" data-target="#' . $id . '" aria-controls="' . $id . '" aria-expanded="' . ($open ? 'true' : 'false') . '">'
                    . '<span class="fluid-rep-item__title" ' . $titleAttr . '>' . $label . '</span></button>'
                    . '<div class="fluid-rep-item__tools"><div class="rex-button-group" data-size="xs">'
                    . $tool('data-blocks-up', I18n::msg('fluid_form_up'), 'rex-icon-up', '↑', 'rex-button')
                    . $tool('data-blocks-down', I18n::msg('fluid_form_down'), 'rex-icon-down', '↓', 'rex-button')
                    . $tool('data-blocks-remove data-variant="danger"', I18n::msg('fluid_form_remove'), 'rex-icon-delete', '✕', 'rex-button')
                    . '</div></div></header>'
                    . '<div id="' . $id . '" class="collapse' . ($open ? ' in' : '') . '"><div class="fluid-rep-item__body">' . $fields . '</div></div>'
                    . '</section>';
            }

            return '<details class="blocks-rep__item" data-blocks-item' . ('' === $title ? ' open' : '') . '>'
                . '<summary><span class="blocks-rep__title" ' . $titleAttr . '>' . $label . '</span>'
                . '<span class="blocks-rep__tools">'
                . $tool('data-blocks-up', I18n::msg('fluid_form_up'), 'rex-icon-up', '↑')
                . $tool('data-blocks-down', I18n::msg('fluid_form_down'), 'rex-icon-down', '↓')
                . $tool('data-blocks-remove', I18n::msg('fluid_form_remove'), 'rex-icon-delete', '✕', 'blocks-btn blocks-btn--danger')
                . '</span></summary>'
                . '<div class="blocks-rep__body">' . $fields . '</div>'
                . '</details>';
        };

        $h = '<div class="blocks-rep" data-blocks-repeater data-max="' . $maxItems . '">';
        $h .= '<div class="blocks-rep__list" data-blocks-list>';
        foreach (array_values($items) as $i => $item) {
            $h .= $row(is_array($item) ? $item : [], (string) $i);
        }
        $h .= '</div>';
        $h .= '<template data-blocks-template>' . $row([], '__i__') . '</template>';
        $h .= '<button type="button" class="' . ($backend ? 'rex-button' : 'blocks-btn blocks-btn--add') . '" data-blocks-add' . ($maxItems && count($items) >= $maxItems ? ' disabled' : '') . '>'
            . ($backend ? '<i class="rex-icon rex-icon-add" aria-hidden="true"></i> ' : '+ ') . escape($itemLabel) . '</button>';

        return $h . '</div>';
    }

    /**
     * Field „Markierungen“: marker editor (image from the image field of the same form, assets/hotspots-field.js) above a
     * repeater with one row per marker. The rows are the values; the server turns them into format v1.
     *
     * @param array<string, mixed> $f
     */
    private static function hotspots(array $f, mixed $value, string $name, bool $backend, bool $byProp): string
    {
        $addon = FluidAddon::instance();
        $img = (string) ($f['image_field'] ?? 'image');
        $base = (string) preg_replace('~\[[^\[\]]*\]$~', '', $name);
        $cfg = ['image' => '' !== $img ? $base . '[' . $img . ']' : '', 'max' => Hotspots::MAX, 'editors' => Hotspots::editors(),
            'css' => $addon->getAssetsUrl('hotspots-field.css'), 'src' => Url::media('__FILE__')];
        $rep = ['name' => $f['name'], 'type' => 'repeater', 'item_label' => I18n::rawMsg('fluid_form_marker'), 'title_field' => 'title', 'max_items' => Hotspots::MAX,
            'fields' => Hotspots::subFields()];
        $hint = 'hs-' . self::nameId($name) . '-h';

        return '<div class="hs-field" data-hotspots="' . escape((string) json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '">'
            . '<div class="hs-ed" data-hs-ed hidden>'
            . '<p class="hs-ed__hint" id="' . escape($hint) . '">' . I18n::msg('fluid_form_hotspots_hint') . '</p>'
            . '<div class="hs-ed__bar" data-hs-bar hidden></div>'
            . '<div class="hs-ed__stage" data-hs-stage aria-describedby="' . escape($hint) . '"><p class="hs-ed__empty">' . I18n::msg('fluid_form_hotspots_empty') . '</p></div>'
            . '<p class="hs-ed__live" aria-live="polite" data-hs-live></p></div>'
            . self::repeater($rep, Hotspots::toForm($value), $name, $backend, $byProp)
            . '</div>';
    }

    /**
     * Location „Breite, Länge“. With klxm/maps: in the backend the input becomes a picker of maps (map + search),
     * on the website (editor in a shadow root) the buttons open the picker via JS and search from the address fields.
     */
    private static function geo(string $id, string $n, string $value, bool $backend): string
    {
        $attrs = ['class' => 'rex-input', 'type' => 'text', 'id' => $id, 'name' => $n, 'value' => $value, 'placeholder' => '51.4512, 6.6263',
            'pattern' => '^-?\\d{1,2}(\\.\\d+)?,\\s*-?\\d{1,3}(\\.\\d+)?$', 'data-geo' => ''];
        if (Geo::maps() && $backend) {
            $attrs += Maps::pickerAttributes();
        }
        $input = '<input';
        foreach ($attrs as $k => $v) {
            $input .= ' ' . $k . ('' === $v ? '' : '="' . escape((string) $v) . '"');
        }
        $input .= '>';
        if (!Geo::maps() || $backend) {
            return $input;
        }

        return '<div class="blocks-geo rex-input-group">' . $input . '<span class="rex-input-group-actions">'
            . '<button type="button" class="blocks-btn rex-button" data-variant="field" data-geo-map>' . I18n::msg('fluid_form_geo_map') . '</button>'
            . '<button type="button" class="blocks-btn rex-button" data-variant="field" data-geocode>' . I18n::msg('fluid_form_geocode') . '</button></span></div>';
    }

    private static function select(string $name, array $options, string|array $value, array $attrs = [], bool $empty = false, string $emptyLabel = '–'): string
    {
        $selected = is_array($value) ? $value : [$value];
        $a = '';
        foreach ($attrs as $k => $v) {
            $a .= ' ' . $k . ('' !== $v ? '="' . escape($v) . '"' : '');
        }
        $h = '<select class="rex-input" name="' . escape($name) . '"' . $a . '>';
        if ($empty) {
            $h .= '<option value="">' . escape($emptyLabel) . '</option>';
        }
        foreach ($options as $k => $label) {
            if (is_array($label)) {   // group (core choice)
                $h .= '<optgroup label="' . escape((string) $k) . '">';
                foreach ($label as $k2 => $l2) {
                    $h .= '<option value="' . escape((string) $k2) . '"' . (in_array((string) $k2, $selected, true) ? ' selected' : '') . '>' . escape((string) $l2) . '</option>';
                }
                $h .= '</optgroup>';
                continue;
            }
            $h .= '<option value="' . escape((string) $k) . '"' . (in_array((string) $k, $selected, true) ? ' selected' : '') . '>' . escape((string) $label) . '</option>';
        }

        return $h . '</select>';
    }

    /** Field of a YForm table („table.field“), grouped by table; form.js hides the groups of other tables */
    private static function yformField(string $name, string $value, string $id): string
    {
        $h = '<select class="rex-input" name="' . escape($name) . '" id="' . $id . '" data-yform-field><option value="">–</option>';
        foreach (YFormBridge::fieldOptions() as $table => $fields) {
            $h .= '<optgroup label="' . escape($table) . '" data-table="' . escape($table) . '">';
            foreach ($fields as $k => $label) {
                $v = $table . '.' . $k;
                $h .= '<option value="' . escape($v) . '"' . ($v === $value ? ' selected' : '') . '>' . escape($label) . '</option>';
            }
            $h .= '</optgroup>';
        }

        return $h . '</select>';
    }

    /** @return array<int, string> Media categories as a tree (indented) */
    public static function mediaCategories(): array
    {
        $out = [];
        $walk = static function (array $cats, int $depth) use (&$walk, &$out): void {
            foreach ($cats as $c) {
                $out[$c->id] = str_repeat('– ', $depth) . $c->name;
                $walk($c->getChildren(), $depth + 1);
            }
        };
        $walk(MediaCategory::getRootCategories(), 0);

        return $out;
    }

    /** Element ID from the field name (`f[1][items][__i__][image]` → `blocks_f_1_items___i___image`) */
    private static function nameId(string $name): string
    {
        return 'blocks_' . trim((string) preg_replace('~[^A-Za-z0-9_]+~', '_', $name), '_');
    }

    private static function row(string $label, string $control, string $help, bool $half, string $field = ''): string
    {
        return '<div class="blocks-form__field' . ($half ? ' is-half' : '') . '"' . ('' !== $field ? ' data-fname="' . escape($field) . '"' : '') . '><label class="rex-field-label">' . escape($label) . '</label>' . $control
            . ('' !== $help ? '<p class="rex-field-note">' . escape($help) . '</p>' : '') . '</div>';
    }

    /**
     * Converts input (sidebar, editing on the page) to the storage format of the core fields: page as ID,
     * number as number, yes/no as bool, repeaters per entry.
     *
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function normalize(array $fields, array $data): array
    {
        foreach ($fields as $f) {
            $name = (string) $f['name'];
            if (!array_key_exists($name, $data)) {
                continue;
            }
            $v = $data[$name];
            $data[$name] = match ((string) ($f['type'] ?? 'text')) {
                'repeater' => is_array($v) ? array_values(array_map(static fn ($it) => self::normalize((array) ($f['fields'] ?? []), is_array($it) ? $it : []), $v)) : [],
                'hotspots' => Hotspots::fromForm($v),
                'article' => is_string($v) && preg_match('~^(?:redaxo://)?(\d+)$~', $v, $m) ? (int) $m[1] : ('' === $v ? null : $v),
                'number' => is_numeric($v) ? $v + 0 : null,
                'bool' => in_array($v, [true, 1, '1', 'on'], true),
                default => FieldTypes::normalize((string) ($f['type'] ?? 'text'), $f, $v),
            };
        }

        return $data;
    }

    /**
     * Fills data with default values; renumbers lists.
     *
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed> $data
     * @param array<string, string> $variants
     * @return array<string, mixed>
     */
    public static function withDefaults(array $fields, array $data, array $variants = []): array
    {
        foreach ($fields as $f) {
            $name = (string) $f['name'];
            $type = (string) ($f['type'] ?? 'text');
            if ('hotspots' === $type) {
                $data[$name] = Hotspots::normalize($data[$name] ?? null);
                continue;
            }
            if ('repeater' === $type) {
                // Default only if the repeater has never been saved (new block)
                $items = is_array($data[$name] ?? null) ? array_values($data[$name]) : (!array_key_exists($name, $data) && is_array($f['default'] ?? null) ? $f['default'] : []);
                /** @var list<array<string, mixed>> $sub */
                $sub = $f['fields'] ?? [];
                $data[$name] = array_map(static fn ($it) => self::withDefaults($sub, is_array($it) ? $it : []), $items);
                continue;
            }
            if (!array_key_exists($name, $data) || null === $data[$name]) {
                $data[$name] = $f['default'] ?? ('bool' === $type ? false : '');
            }
            if ('bool' === $type) {
                $data[$name] = in_array($data[$name], [true, 1, '1', 'on'], true);
            }
        }
        if ($variants && !isset($variants[(string) ($data['variant'] ?? '')])) {
            $data['variant'] = (string) array_key_first($variants);
        }

        return $data;
    }
}
