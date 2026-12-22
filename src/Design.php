<?php

namespace Klxm\Fluid;

use Klxm\Fonts\Fonts;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Filesystem\Url;

use function array_key_exists;
use function in_array;
use function is_array;
use function is_file;
use function Redaxo\Core\View\escape;

/**
 * Style editor (from KLXM Studio, Core\Design): the kit declares in design.php what can be adjusted
 * (groups with tokens, fonts, presets, dark mode); this yields CSS variables and classes on <html>.
 *
 * Token types: color (#RRGGBB, optional dark value "name@dark"), range (number + unit), choice (options; 'values' → variable,
 * 'class' → class on <html>), bool ('class' or variable 1/0), font (key from 'fonts' → font stack).
 * Fonts with 'fontsource' => id are installed on demand and self-hosted under assets/fonts/{id}/ by klxm/fonts ({@see KitFonts});
 * 'always' => true links a font on every page (the kit's CSS uses it without a token).
 *
 * Stored in the addon's configuration ("design.{kit}"), output as file assets/fluid-design/design-{kit}-{hash}.css.
 * A page or category can have its own values ({@see Area}) – they replace the website's values there
 * (file design-{kit}~a{id}-{hash}.css).
 */
final class Design
{
    /** @var array<string, array<string, mixed>> */
    private static array $values = [];

    public function __construct(
        private readonly Kit $kit,
    ) {}

    public static function for(Kit $kit): self
    {
        return new self($kit);
    }

    /** @return array<string, mixed> */
    public function def(): array
    {
        /** @var array<string, mixed> */
        return $this->kit->definition()['design'] ?? [];
    }

    /** @return array<string, array<string, mixed>> */
    public function tokens(): array
    {
        $out = [];
        foreach ((array) ($this->def()['groups'] ?? []) as $g) {
            foreach ((array) ($g['tokens'] ?? []) as $t) {
                if (!empty($t['name'])) {
                    $out[(string) $t['name']] = $t + ['group' => $g['id'] ?? ''];
                }
            }
        }

        return $out;
    }

    /** @return array<string, array<string, mixed>> Fonts the kit declares (design.php → fonts), without installed extras */
    public function kitFonts(): array
    {
        /** @var array<string, array<string, mixed>> */
        return array_filter((array) ($this->def()['fonts'] ?? []), is_array(...));
    }

    /**
     * Fonts for the font tokens: those of the kit ('href' once installed, {@see Fonts}) and further installed fonts
     * as "installed:{id}" (unless the kit sets 'fonts_extra' => false).
     *
     * @return array<string, array<string, mixed>>
     */
    public function fonts(): array
    {
        $fonts = $this->kitFonts();
        $ids = [];
        foreach ($fonts as $k => $f) {
            $id = (string) ($f['fontsource'] ?? '');
            if ('' === $id) {
                continue;
            }
            $ids[] = $id;
            if (null !== Fonts::get($id)) {
                $fonts[$k]['href'] = Fonts::cssUrl($id);
            }
        }
        if (false !== ($this->def()['fonts_extra'] ?? true)) {
            $fonts += Fonts::options($ids);
        }

        return $fonts;
    }

    /**
     * Stored values, completed with defaults. A kit without own values takes those of its parent kit
     * (colors, fonts …) – so the website doesn't suddenly look different after switching to a derived kit.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $area = Area::design($this->kit->key());
        if (null !== $area) {
            return self::$values[$this->kit->key() . '~a' . $area['id']] ??= $this->normalize($area['values']);
        }

        return $this->siteValues();
    }

    /** Values of the whole website (without the area of the current page) @return array<string, mixed> */
    public function siteValues(): array
    {
        return self::$values[$this->kit->key()] ??= $this->normalize($this->stored());
    }

    /** Id of the area whose values apply to the current page (null = website) */
    public function areaId(): ?int
    {
        return Area::design($this->kit->key())['id'] ?? null;
    }

    /** @internal clear the cache after a change of the areas */
    public static function forget(): void
    {
        self::$values = [];
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        foreach ($this->kit->lineage() as $kit) {
            $v = FluidAddon::instance()->getConfig('design.' . $kit->key());
            if (is_array($v) && [] !== $v) {
                return $v;
            }
        }

        return [];
    }

    public function get(string $name): mixed
    {
        return $this->values()[$name] ?? ($this->tokens()[$name]['default'] ?? null);
    }

    /**
     * Limit input to allowed values; unknown ones are dropped.
     *
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    public function normalize(array $in): array
    {
        $out = [];
        $fonts = $this->fonts();
        foreach ($this->tokens() as $n => $t) {
            $v = $in[$n] ?? null;
            $out[$n] = match ($t['type'] ?? 'color') {
                'color' => self::color($v) ?? self::color($t['default'] ?? '') ?? '#000000',
                'range' => is_numeric($v) ? max((float) ($t['min'] ?? 0), min((float) ($t['max'] ?? 999), (float) $v)) : (float) ($t['default'] ?? 0),
                'choice' => array_key_exists((string) $v, (array) ($t['options'] ?? [])) ? (string) $v : (string) ($t['default'] ?? array_key_first((array) ($t['options'] ?? [])) ?? ''),
                'bool' => null === $v ? (bool) ($t['default'] ?? false) : in_array($v, [true, 1, '1', 'on', 'true'], true),
                'font' => isset($fonts[(string) $v]) ? (string) $v : (string) ($t['default'] ?? array_key_first($fonts) ?? ''),
                default => null,
            };
            if ('color' === ($t['type'] ?? '') && isset($t['dark'])) {
                $out[$n . '@dark'] = self::color($in[$n . '@dark'] ?? null) ?? self::color((string) $t['dark']) ?? $out[$n];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return $this->normalize([]);
    }

    public static function color(mixed $v): ?string
    {
        $s = strtoupper(trim((string) $v));
        if (preg_match('~^#?([0-9A-F]{3})$~', $s, $m)) {
            $s = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
        }
        if ('' !== $s && '#' !== $s[0]) {
            $s = '#' . $s;
        }

        return preg_match('~^#[0-9A-F]{6}$~', $s) ? $s : null;
    }

    // ------------------------------------------------------------------ Ausgabe

    /** CSS with all variables (light + dark) */
    public function css(?array $values = null): string
    {
        $values ??= $this->values();
        $fonts = $this->fonts();
        $light = $dark = [];
        foreach ($this->tokens() as $n => $t) {
            $v = $values[$n] ?? null;
            $var = (string) ($t['var'] ?? '');
            $css = match ($t['type'] ?? 'color') {
                'color' => $v,
                'range' => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') . (string) ($t['unit'] ?? ''),
                'choice' => isset($t['values']) ? (string) ($t['values'][$v] ?? '') : null,
                'bool' => isset($t['var']) ? ($v ? '1' : '0') : null,
                'font' => (string) ($fonts[$v]['stack'] ?? ''),
                default => null,
            };
            if ('' !== $var && null !== $css && '' !== $css) {
                $light[] = $var . ':' . $css;
            }
            if ('' !== $var && isset($values[$n . '@dark'])) {
                $dark[] = $var . ':' . $values[$n . '@dark'];
            }
        }
        $out = ':root{' . implode(';', $light) . '}';
        $d = (array) ($this->def()['dark'] ?? []);
        if ($dark && !empty($d['scope'])) {
            // 'attr' (e.g. data-theme): the visitor's explicit choice on <html> beats the device setting –
            // "light" reverts the dark scheme, "dark" forces it (kit „NativeCSS“, <ncss-preferences>)
            $attr = (string) ($d['attr'] ?? '');
            $scope = (string) $d['scope'] . ('' !== $attr && !empty($d['media']) ? ':not([' . $attr . '="light"])' : '');
            $rule = $scope . '{' . implode(';', $dark) . '}';
            $out .= "\n" . (!empty($d['media']) ? '@media ' . $d['media'] . '{' . $rule . '}' : $rule);
            if ('' !== $attr) {
                $out .= "\n" . $d['scope'] . '[' . $attr . '="dark"]{' . implode(';', $dark) . '}';
            }
        }

        return $out . "\n" . TextFormats::of($this->kit)->css();
    }

    /** Classes for <html> from choice/bool values with 'class' */
    public function classes(?array $values = null): string
    {
        $values ??= $this->values();
        $out = [];
        foreach ($this->tokens() as $n => $t) {
            if (empty($t['class'])) {
                continue;
            }
            $v = $values[$n] ?? null;
            if ('bool' === ($t['type'] ?? '')) {
                if ($v) {
                    $out[] = (string) $t['class'];
                }
                continue;
            }
            $out[] = str_replace('{value}', (string) preg_replace('~[^a-z0-9_-]~i', '', (string) $v), (string) $t['class']);
        }

        return implode(' ', $out);
    }

    /** @return list<string> URLs of the font files (font.css) of the chosen fonts */
    public function fontLinks(?array $values = null): array
    {
        $values ??= $this->values();
        $fonts = $this->fonts();
        $out = [];
        foreach ($this->tokens() as $n => $t) {
            if ('font' === ($t['type'] ?? '') && !empty($fonts[$values[$n] ?? '']['href'])) {
                $out[] = (string) $fonts[$values[$n]]['href'];
            }
        }
        foreach ($fonts as $f) {
            if (!empty($f['always']) && !empty($f['href'])) {
                $out[] = (string) $f['href'];
            }
        }

        return array_values(array_unique($out));
    }

    /** Public CSS file of the values → URL (null = kit defaults, no file needed) */
    public function fileUrl(bool $force = false): ?string
    {
        // Always a file: the base CSS of a kit carries other defaults than its design (NativeCSS: token bridge) –
        // $force stays for callers that want to be sure (dark values with data-theme="dark")
        $css = $this->css();
        $area = $this->areaId();
        $base = 'design-' . $this->kit->key() . (null !== $area ? '~a' . $area : '');
        $name = $base . '-' . substr(sha1($css), 0, 10) . '.css';
        $file = Path::assets('fluid-design/' . $name);
        if (!is_file($file)) {
            foreach (glob(Path::assets('fluid-design/' . $base . '-*.css')) ?: [] as $old) {
                @unlink($old);
            }
            File::put($file, "/* Design-Werte (Style-Editor) – automatisch erzeugt */\n" . $css);
        }

        return Url::assets('fluid-design/' . $name);
    }

    /** <link> tags: fonts + design variables (include after the kit's CSS) */
    public function head(bool $force = false): string
    {
        $h = '';
        foreach ($this->fontLinks() as $href) {
            $h .= '<link rel="stylesheet" href="' . escape($href) . '" data-fluid-font>' . "\n";
        }
        $url = $this->fileUrl($force);

        return $h . ($url ? '<link rel="stylesheet" href="' . escape($url) . '" data-fluid-design>' . "\n" : '');
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        $clean = $this->normalize($values);
        FluidAddon::instance()->setConfig('design.' . $this->kit->key(), $clean);
        self::$values[$this->kit->key()] = $clean;
    }

    /**
     * Own values for a page or category ({@see Area}); $values = null keeps them (e.g. only the logo changes).
     *
     * @param array<string, mixed>|null $values
     */
    public function saveArea(int $id, ?array $values, bool $sub, ?string $logo = null, ?string $logoDark = null): void
    {
        Area::save($id, $this->kit->key(), null === $values ? null : $this->normalize($values), $sub, $logo, $logoDark);
    }

    /**
     * Where the editor can save: website, this page, its main category – with the values stored there
     * (null = nothing own yet) and the logo.
     *
     * @return list<array{key: string, id: int, label: string, sub: bool, values: array<string, mixed>|null, logo: string, logo_dark: string}>
     */
    public function scopes(Article $article): array
    {
        $out = [['key' => 'site', 'id' => 0, 'label' => '', 'sub' => true, 'values' => $this->siteValues(), 'logo' => '', 'logo_dark' => '']];
        foreach (Area::scopes($article) as $key => $s) {
            $a = Area::get($s['id']);
            // page and main category can be the same id (start article of the main category): one entry, 'sub' decides
            $own = null !== $a && ('area' === $key ? $a['sub'] : ($s['id'] !== (Area::scopes($article)['area']['id'] ?? 0) || !$a['sub']));
            $v = $own && isset($a['design'][$this->kit->key()]) ? $this->normalize($a['design'][$this->kit->key()]) : null;
            $out[] = ['key' => $key, 'id' => $s['id'], 'label' => $s['label'], 'sub' => 'area' === $key,
                'values' => $v, 'logo' => $own ? $a['logo'] : '', 'logo_dark' => $own ? $a['logo_dark'] : ''];
        }

        return $out;
    }

    /** Definition for the editor (groups, fonts, presets) – JSON-ready */
    public function schema(?Article $article = null): array
    {
        $def = $this->def();
        $article ??= Area::article();

        return [
            'groups' => array_values(array_map(static fn ($g) => ['id' => (string) ($g['id'] ?? ''), 'label' => (string) ($g['label'] ?? ''),
                'tokens' => array_values(array_filter((array) ($g['tokens'] ?? []), static fn ($t) => !empty($t['name'])))], (array) ($def['groups'] ?? []))),
            'fonts' => array_map(static fn ($f) => ['label' => (string) ($f['label'] ?? ''), 'stack' => (string) ($f['stack'] ?? '')], $this->fonts()),
            'presets' => array_map(static fn ($p) => ['label' => (string) ($p['label'] ?? ''), 'description' => (string) ($p['description'] ?? ''), 'values' => (array) ($p['values'] ?? [])], (array) ($def['presets'] ?? [])),
            'values' => $this->values(),
            'defaults' => $this->defaults(),
            'scopes' => null !== $article ? $this->scopes($article) : [],
            'scope' => $this->scopeOf($article),
        ];
    }

    /** Key of the scope whose values the page shows: 'site', 'page' or 'area' */
    private function scopeOf(?Article $article): string
    {
        $id = null !== $article ? Area::design($this->kit->key(), $article)['id'] ?? null : null;
        if (null === $id) {
            return 'site';
        }
        $a = Area::get($id);

        return $id === $article->id && !(($a['sub'] ?? false) && $id === (Area::scopes($article)['area']['id'] ?? 0)) ? 'page' : 'area';
    }

    /**
     * Contrast checks (WCAG) for tokens with 'contrast' => ['with' => color|token, 'min' => 4.5].
     *
     * @return list<array{token: string, mode: string, ratio: float, min: float, ok: bool}>
     */
    public function checks(?array $values = null): array
    {
        $values ??= $this->values();
        $tokens = $this->tokens();
        $resolve = static function (string $ref, bool $dark) use ($values, $tokens): ?string {
            if (isset($tokens[$ref])) {
                return $dark ? ($values[$ref . '@dark'] ?? $values[$ref] ?? null) : ($values[$ref] ?? null);
            }

            return self::color($ref);
        };
        $out = [];
        foreach ($tokens as $n => $t) {
            if ('color' !== ($t['type'] ?? 'color') || empty($t['contrast']['with'])) {
                continue;
            }
            $min = (float) ($t['contrast']['min'] ?? 4.5);
            foreach (['light', 'dark'] as $mode) {
                $fg = 'light' === $mode ? ($values[$n] ?? null) : ($values[$n . '@dark'] ?? null);
                $with = 'dark' === $mode ? (string) ($t['contrast']['dark_with'] ?? (isset($tokens[$t['contrast']['with']]) ? $t['contrast']['with'] : '')) : (string) $t['contrast']['with'];
                $bg = '' !== $with ? $resolve($with, 'dark' === $mode && isset($tokens[$with])) : null;
                if (!$fg || !$bg) {
                    continue;
                }
                $r = self::contrast((string) $fg, $bg);
                $out[] = ['token' => $n, 'mode' => $mode, 'ratio' => $r, 'min' => $min, 'ok' => $r >= $min];
            }
        }

        return $out;
    }

    /** Contrast according to WCAG 2.x (1–21) */
    public static function contrast(string $a, string $b): float
    {
        $l = static function (string $hex): float {
            $hex = ltrim($hex, '#');
            $c = array_map(static fn ($i) => hexdec(substr($hex, $i, 2)) / 255, [0, 2, 4]);
            $c = array_map(static fn ($x) => $x <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, $c);

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$x, $y] = [$l($a), $l($b)];

        return round((max($x, $y) + 0.05) / (min($x, $y) + 0.05), 2);
    }
}
