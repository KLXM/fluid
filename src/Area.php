<?php

namespace Klxm\Fluid;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\Category;
use Redaxo\Core\MediaPool\Media;

use function array_key_exists;
use function is_array;

/**
 * Own style for a part of the website: a page alone or a category with all its pages (e.g. „plus“ in its own look).
 * An area holds design values per kit (same tokens as the style editor) and optionally its own logo.
 *
 * Stored in the addon's configuration "areas": [article id => ['sub' => bool, 'logo' => '', 'logo_dark' => '',
 * 'design' => [kit key => values]]]. The id is the page, for a category its start article (same id in REDAXO).
 *
 * Which area applies: the page's own entry first, then its categories from the nearest upwards – those only
 * with 'sub' (applies to the pages below). Nothing found → the website's design.
 */
final class Area
{
    private static ?Article $article = null;

    /** @var array<int, array{sub: bool, logo: string, logo_dark: string, design: array<string, array<string, mixed>>}>|null */
    private static ?array $all = null;

    /** @var array<int, array<string, mixed>|false> resolved area per article id */
    private static array $for = [];

    /** Context for API calls (the edited page); otherwise the current article */
    public static function use(?Article $article): void
    {
        self::$article = $article;
    }

    public static function article(): ?Article
    {
        return self::$article ?? Article::getCurrent();
    }

    /** @return array<int, array{sub: bool, logo: string, logo_dark: string, design: array<string, array<string, mixed>>}> */
    public static function all(): array
    {
        if (null !== self::$all) {
            return self::$all;
        }
        $out = [];
        foreach ((array) FluidAddon::instance()->getConfig('areas', []) as $id => $a) {
            if ((int) $id > 0 && is_array($a)) {
                $out[(int) $id] = self::clean($a);
            }
        }

        return self::$all = $out;
    }

    /** @return array{sub: bool, logo: string, logo_dark: string, design: array<string, array<string, mixed>>}|null */
    public static function get(int $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    /**
     * The area that applies to the page (with its id), or null.
     *
     * @return array{id: int, sub: bool, logo: string, logo_dark: string, design: array<string, array<string, mixed>>}|null
     */
    public static function for(?Article $article = null): ?array
    {
        $article ??= self::article();
        if (null === $article) {
            return null;
        }
        $all = self::all();
        if ([] === $all) {
            return null;
        }
        if (isset(self::$for[$article->id])) {
            return self::$for[$article->id] ?: null;
        }
        foreach (self::chain($article) as $i => $id) {
            if (isset($all[$id]) && (0 === $i || $all[$id]['sub'])) {
                return self::$for[$article->id] = ['id' => $id] + $all[$id];
            }
        }
        self::$for[$article->id] = false;

        return null;
    }

    /** Design values of the area for a kit (null = website design) */
    public static function design(string $kit, ?Article $article = null): ?array
    {
        $a = self::for($article);

        return null !== $a && isset($a['design'][$kit]) && [] !== $a['design'][$kit] ? ['id' => $a['id'], 'values' => $a['design'][$kit]] : null;
    }

    /** Logo of the area (file name) or null – $dark: logo for the dark scheme */
    public static function logo(bool $dark = false, ?Article $article = null): ?string
    {
        $a = self::for($article);
        $v = null !== $a ? $a[$dark ? 'logo_dark' : 'logo'] : '';

        return '' !== $v ? $v : null;
    }

    /**
     * Where an own style can apply from this page: the page alone, and its main category (with all its pages).
     *
     * @return array<string, array{id: int, label: string}> keys 'page', 'area'
     */
    public static function scopes(Article $article): array
    {
        $out = ['page' => ['id' => $article->id, 'label' => $article->name]];
        $top = (int) ($article->path[0] ?? $article->categoryId ?? 0);
        if ($top > 0 && ($cat = Category::get($top, $article->languageId))) {
            $out['area'] = ['id' => $top, 'label' => $cat->name];
        }

        return $out;
    }

    /**
     * Save an area. $design: values for the kit (null = keep), empty array = remove the kit's values.
     * An area without design and logo is removed.
     */
    public static function save(int $id, string $kit, ?array $design, bool $sub, ?string $logo = null, ?string $logoDark = null): void
    {
        $all = self::all();
        $a = $all[$id] ?? self::clean([]);
        $a['sub'] = $sub;
        if (null !== $design) {
            if ([] === $design) {
                unset($a['design'][$kit]);
            } else {
                $a['design'][$kit] = $design;
            }
        }
        if (null !== $logo) {
            $a['logo'] = self::media($logo);
        }
        if (null !== $logoDark) {
            $a['logo_dark'] = self::media($logoDark);
        }
        if ([] === $a['design'] && '' === $a['logo'] && '' === $a['logo_dark']) {
            unset($all[$id]);
        } else {
            $all[$id] = $a;
        }
        self::store($all);
    }

    public static function remove(int $id): void
    {
        $all = self::all();
        if (array_key_exists($id, $all)) {
            unset($all[$id]);
            self::store($all);
        }
    }

    /**
     * Ids to check, nearest first: the page, its category, then the parent categories.
     *
     * @return list<int>
     */
    private static function chain(Article $article): array
    {
        $ids = [$article->id];
        if ($article->categoryId) {
            $ids[] = $article->categoryId;
        }
        foreach (array_reverse($article->path) as $p) {
            $ids[] = (int) $p;
        }

        return array_values(array_unique(array_filter($ids, static fn (int $i) => $i > 0)));
    }

    /** @param array<int, array<string, mixed>> $all */
    private static function store(array $all): void
    {
        ksort($all);
        FluidAddon::instance()->setConfig('areas', $all);
        self::reset();
    }

    /** @internal clear the caches (after a change of the configuration) */
    public static function reset(): void
    {
        self::$all = null;
        self::$for = [];
        Design::forget();
    }

    private static function media(string $file): string
    {
        $file = trim($file);

        return '' !== $file && null !== Media::get($file) ? $file : '';
    }

    /** @return array{sub: bool, logo: string, logo_dark: string, design: array<string, array<string, mixed>>} */
    private static function clean(array $a): array
    {
        $design = [];
        foreach ((array) ($a['design'] ?? []) as $kit => $v) {
            if (is_array($v) && [] !== $v) {
                $design[(string) $kit] = $v;
            }
        }

        return ['sub' => (bool) ($a['sub'] ?? false), 'logo' => (string) ($a['logo'] ?? ''), 'logo_dark' => (string) ($a['logo_dark'] ?? ''), 'design' => $design];
    }
}
