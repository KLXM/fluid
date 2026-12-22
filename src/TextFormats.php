<?php

namespace Klxm\Fluid;

use Redaxo\Core\Translation\I18n;

use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function preg_match;
use function preg_replace;
use function preg_split;
use function str_replace;
use function strtolower;
use function trim;

use const PREG_SPLIT_NO_EMPTY;

/**
 * Text formats of a kit: classes for rich text that the kit's CSS styles – paragraph and heading styles, text colors,
 * list and link formats. The text editor offers exactly these ({@see Tiptap\FluidProfile}), and the output keeps only
 * these ({@see RichText::html()}).
 *
 * Optional in kit.php under `text`, class => label. A kit inherits its parent kit's formats (`fluid`) and adds to
 * them; `false` removes an inherited one:
 *
 *     'text' => [
 *         'paragraphs' => ['ncss-text-lead' => 'Einleitung'],
 *         'headings' => ['ncss-text-gradient-brand' => 'Farbverlauf'],       // any heading level
 *         'colors' => ['ncss-text-brand' => ['label' => 'Markenfarbe', 'swatch' => 'accent']],   // circle: token or #hex
 *         'lists' => ['ncss-list--dot' => 'Punkte', 'ncss-list--steps' => ['label' => 'Schritte', 'list' => 'ol']],
 *         'links' => ['btn btn--primary' => false, 'ncss-btn ncss-btn--primary' => 'Button'],
 *     ],
 *
 * Lists apply to `ul` and `ol` unless `list` says otherwise.
 *
 * **Formats from the design:** under `design` a kit names tokens of its style editor (type `font` or `color`). Each
 * becomes a text format whose class points to the CSS variable of the token – changed in the style editor, the text
 * follows. Fonts are listed under „Schrift“, colors under „Farbe“ (also the classes of `colors`); formats of one group
 * replace each other. Colors whose contrast check fails with the current values are left out.
 *
 *     'text' => [
 *         'design' => ['font_head', 'font_body', 'font_mono' => 'Code', 'accent' => false],   // own label, removed
 *     ],
 *
 * The rules (`.fluid-text-font-head{font-family:var(--f-font-head)}`) are part of the design file ({@see Design::css()}).
 */
final readonly class TextFormats
{
    public const array GROUPS = ['paragraphs', 'headings', 'colors', 'lists', 'links'];

    /**
     * @param array<string, string> $paragraphs class => label
     * @param array<string, string> $headings class => label
     * @param array<string, string> $colors class => label
     * @param array<string, array{label: string, list: 'ul'|'ol'|'both'}> $lists class => format
     * @param array<string, string> $links class => label
     */
    public function __construct(
        public array $paragraphs = [],
        public array $headings = [],
        public array $colors = [],
        public array $lists = [],
        public array $links = [],
        /** @var array<string, array{label: string, group: 'font'|'color', css: string, token: string}> formats from design tokens, by class */
        public array $tokens = [],
        /** @var array<string, string> color for the circle in the editor menu, by class (colors and color tokens) */
        public array $swatches = [],
    ) {}

    /** Formats of the website's kit */
    public static function active(): self
    {
        return self::of(Kit::active());
    }

    public static function of(Kit $kit): self
    {
        /** @var array<string, self> $cache */
        static $cache = [];

        return $cache[$kit->key()] ??= self::fromArray($kit->definition()['text'] ?? [], Design::for($kit));
    }

    /**
     * From kit.php `text` (already merged with the parent kit): invalid classes and removed entries are skipped. The
     * formats from `design` need the design of the kit.
     */
    public static function fromArray(mixed $text, ?Design $design = null): self
    {
        $text = is_array($text) ? $text : [];
        $groups = [];
        $swatchRefs = [];
        foreach (self::GROUPS as $group) {
            $groups[$group] = [];
            foreach (is_array($text[$group] ?? null) ? $text[$group] : [] as $class => $entry) {
                $class = self::classList((string) $class);
                $label = is_array($entry) ? ($entry['label'] ?? null) : $entry;
                if ('' === $class || !is_string($label) || '' === trim($label)) {
                    continue;
                }
                if ('colors' === $group && is_array($entry) && is_string($entry['swatch'] ?? null)) {
                    $swatchRefs[$class] = $entry['swatch'];
                }
                if ('lists' === $group) {
                    $list = is_array($entry) ? ($entry['list'] ?? 'both') : 'both';
                    $groups[$group][$class] = ['label' => trim($label), 'list' => in_array($list, ['ul', 'ol'], true) ? $list : 'both'];
                } else {
                    $groups[$group][$class] = trim($label);
                }
            }
        }

        /** @var array<string, string> $paragraphs */
        $paragraphs = $groups['paragraphs'];
        /** @var array<string, string> $headings */
        $headings = $groups['headings'];
        /** @var array<string, string> $colors */
        $colors = $groups['colors'];
        /** @var array<string, array{label: string, list: 'ul'|'ol'|'both'}> $lists */
        $lists = $groups['lists'];
        /** @var array<string, string> $links */
        $links = $groups['links'];

        $tokens = null === $design ? [] : self::tokenFormats($text['design'] ?? [], $design);

        // circles in the menu: a token name takes the current value of the design, otherwise a fixed color
        $values = null === $design ? [] : $design->values();
        $swatches = [];
        foreach ($swatchRefs as $class => $ref) {
            $color = Design::color($values[$ref] ?? null) ?? Design::color($ref);
            if (null !== $color && isset($colors[$class])) {
                $swatches[$class] = $color;
            }
        }
        foreach ($tokens as $class => $format) {
            if ('color' === $format['group'] && null !== $color = Design::color($values[$format['token']] ?? null)) {
                $swatches[$class] = $color;
            }
        }

        return new self($paragraphs, $headings, $colors, $lists, $links, $tokens, $swatches);
    }

    /**
     * Formats for the tokens named under `design`: name, or name => label / `false`.
     *
     * @return array<string, array{label: string, group: 'font'|'color', css: string, token: string}>
     */
    private static function tokenFormats(mixed $names, Design $design): array
    {
        $tokens = $design->tokens();
        $failed = [];
        foreach ($design->checks() as $check) {
            if (!$check['ok']) {
                $failed[$check['token']] = true;
            }
        }

        $out = [];
        foreach (is_array($names) ? $names : [] as $key => $value) {
            [$name, $label] = is_int($key) ? [$value, null] : [$key, $value];
            if (!is_string($name) || false === $label || !isset($tokens[$name]) || isset($failed[$name])) {
                continue;
            }
            $token = $tokens[$name];
            $var = (string) ($token['var'] ?? '');
            $type = $token['type'] ?? 'color';
            if (!preg_match('~^--[a-zA-Z0-9_-]+$~', $var) || !in_array($type, ['font', 'color'], true)) {
                continue;
            }
            $label = is_string($label) && '' !== trim($label) ? trim($label) : (string) ($token['label'] ?? $name);
            $slug = str_replace('_', '-', strtolower((string) preg_replace('~[^a-zA-Z0-9_-]~', '', $name)));
            $out['fluid-text-' . $slug] = [
                'label' => $label,
                'group' => $type,
                'css' => ('font' === $type ? 'font-family' : 'color') . ':var(' . $var . ')',
                'token' => $name,
            ];
        }

        return $out;
    }

    /** CSS rules of the formats from design tokens (part of the design file) */
    public function css(): string
    {
        $out = '';
        foreach ($this->tokens as $class => $format) {
            $out .= '.' . $class . '{' . $format['css'] . '}';
        }
        // The kit's own CSS (and so its color classes) is missing in the backend: there the editor
        // shows the swatch color. The backend body carries .rex-is-logged-in, the website does not.
        foreach ($this->swatches as $class => $color) {
            if (isset($this->colors[$class])) {
                $out .= '.rex-is-logged-in .ProseMirror .' . str_replace(' ', '.', $class) . '{color:' . $color . '}';
            }
        }

        return '' === $out ? '' : "/* text formats from the design */\n" . $out . "\n";
    }

    /**
     * Settings for the TipTap profile: block, text, list and link formats.
     *
     * @return array{blockStyles: list<array{label: string, class: string, element: string}>, inlineStyles: list<array{label: string, class: string, group: string, swatch?: string}>, listStyles: list<array{label: string, class: string, list: string}>, linkStyles: list<array{label: string, class: string}>}
     */
    public function profileConfig(): array
    {
        $block = [];
        foreach ($this->paragraphs as $class => $label) {
            $block[] = ['label' => $label, 'class' => $class, 'element' => 'p'];
        }
        foreach ($this->headings as $class => $label) {
            $block[] = ['label' => $label, 'class' => $class, 'element' => 'heading'];
        }
        $pairs = static function (array $styles): array {
            $out = [];
            foreach ($styles as $class => $label) {
                $out[] = ['label' => $label, 'class' => (string) $class];
            }

            return $out;
        };
        $lists = [];
        foreach ($this->lists as $class => $list) {
            $lists[] = ['label' => $list['label'], 'class' => $class, 'list' => $list['list']];
        }

        // colors of the kit and of the design replace each other (group „Farbe“), fonts too (group „Schrift“)
        $inline = [];
        foreach ($this->tokens as $class => $format) {
            if ('font' === $format['group']) {
                $inline[] = ['label' => $format['label'], 'class' => $class, 'group' => I18n::msg('fluid_text_group_font')];
            }
        }
        $color = fn (string $class, string $label): array => ['label' => $label, 'class' => $class, 'group' => I18n::msg('fluid_text_group_color')]
            + (isset($this->swatches[$class]) ? ['swatch' => $this->swatches[$class]] : []);
        foreach ($this->colors as $class => $label) {
            $inline[] = $color((string) $class, $label);
        }
        foreach ($this->tokens as $class => $format) {
            if ('color' === $format['group']) {
                $inline[] = $color($class, $format['label']);
            }
        }

        return ['blockStyles' => $block, 'inlineStyles' => $inline, 'listStyles' => $lists, 'linkStyles' => $pairs($this->links)];
    }

    /**
     * Classes the output keeps on an element (single class names).
     *
     * @return list<string>
     */
    public function allowed(string $element): array
    {
        $classes = match ($element) {
            'p' => array_keys($this->paragraphs),
            'h2', 'h3', 'h4' => array_keys($this->headings),
            'span' => [...array_keys($this->colors), ...array_keys($this->tokens)],
            'ul', 'ol' => array_keys(array_filter($this->lists, static fn (array $l): bool => 'both' === $l['list'] || $element === $l['list'])),
            'a' => array_keys($this->links),
            default => [],
        };

        return array_values(array_unique(array_merge([], ...array_map(static fn (string $c): array => explode(' ', $c), $classes))));
    }

    /** Space-separated CSS class names, empty if one is invalid */
    private static function classList(string $value): string
    {
        $classes = preg_split('~\s+~', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($classes as $class) {
            if (!preg_match('~^-?[_a-zA-Z][_a-zA-Z0-9-]*$~', $class)) {
                return '';
            }
        }

        return implode(' ', $classes);
    }
}
