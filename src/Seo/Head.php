<?php

namespace Klxm\Fluid\Seo;

use Klxm\Fluid\Address;
use Klxm\Fluid\Editing;
use Klxm\Fluid\ExtensionPoint\PageMetaResolved;
use Klxm\Fluid\Settings;
use Klxm\ImageEditor\ImageEditor;
use Klxm\Fluid\Media\AltText;
use Redaxo\Core\Content\Article;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Language\Language;
use Redaxo\Core\MediaPool\Media;
use Yakamara\YRewrite\Seo;

use function count;
use function is_array;
use function preg_match;
use function property_exists;
use function Redaxo\Core\View\escape;
use function str_replace;

use const DATE_ATOM;
use const FILTER_VALIDATE_EMAIL;
use const JSON_HEX_TAG;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Page head: values from yrewrite's SEO fields, entries of a data list and what elements set; image for social networks
 * with image_editor (1200 × 630 as JPEG around the focal point), schema.org (StructuredData). The tags go through
 * yrewrite's extension point YREWRITE_SEO_TAGS, so addons for yrewrite work here too.
 */
final class Head
{
    private static ?PageMeta $override = null;

    /** @var array<string, PageMeta> */
    private static array $resolved = [];

    /**
     * Override data from an output – e.g. an element that shows an entry. Arrays: title, description, image,
     * canonical (or url), type ….
     *
     * @param PageMeta|array<string, mixed> $meta
     */
    public static function override(PageMeta|array $meta): void
    {
        if (is_array($meta)) {
            $m = new PageMeta();
            foreach ($meta as $k => $v) {
                $k = 'canonical' === $k ? 'url' : $k;
                if (property_exists($m, $k) && null !== $v && '' !== $v) {
                    $m->$k = $v;
                }
            }
            $meta = $m;
        }
        self::$override = (self::$override ?? new PageMeta())->merge($meta);
        self::$resolved = [];
    }

    public static function meta(Article $article): PageMeta
    {
        $key = $article->id . '|' . $article->languageId;
        if (isset(self::$resolved[$key])) {
            return self::$resolved[$key];
        }
        $seo = Address::yrewrite() ? new Seo($article->id, $article->languageId) : null;
        $index = null !== $seo ? (int) ($article->getValue(Seo::$metaIndexField) ?? Seo::$indexSettingDefault) : 0;
        $title = null !== $seo ? trim((string) $article->getValue(Seo::$metaTitleField)) : '';
        $m = new PageMeta(
            title: $article->name,
            documentTitle: '' !== $title ? $seo?->getTitle() : null,
            siteName: Settings::name(),
            description: $seo?->getDescription() ?: (trim((string) Settings::get('default_meta_description', '')) ?: null),
            image: $seo?->getImage() ?: null,
            url: null !== $seo ? Address::absolute(str_replace('&amp;', '&', $seo->getCanonicalUrl())) : Address::canonical($article->id, $article->languageId),
            locale: Language::get($article->languageId)->code ?? null,
            alternates: array_map(static fn (string $u): string => Address::absolute(str_replace('&amp;', '&', $u)), $article->id === Article::getCurrentId() ? $seo?->getHrefLangs() ?? self::languageUrls($article) : []),
            robots: match (true) {
                1 === $index, 0 === $index && $article->isOnline() => 'index, follow',
                2 === $index => 'noindex, follow',
                default => 'noindex, nofollow',
            },
            modified: $article->updateDate > 0 ? $article->updateDate : null,
        );
        $m = \Klxm\Fluid\Data\Detail::pageMeta($m, $article);
        if (null !== self::$override) {
            if (null !== self::$override->url) {
                $m->alternates = [];   // own address: the page's language versions no longer match
            }
            $m->merge(self::$override);
        }
        // networks: 1200 × 630 as JPEG around the focal point (LinkedIn can't handle WebP)
        if (null !== $m->image && '' !== $m->image && 1 !== preg_match('~^https?://~i', $m->image) && class_exists(ImageEditor::class)
            && ($media = Media::get($m->image)) && null !== ($share = ImageEditor::shareUrl($media->fileName))) {
            $m->imageAlt ??= AltText::of($media) ?: null;
            $m->image = Address::absolute($share);
            $m->imageType = 'image/jpeg';
            $m->imageWidth = 1200;
            $m->imageHeight = 630;
        }

        return self::$resolved[$key] = Extension::dispatch(new PageMetaResolved($m, $article));
    }

    /** @return array<string, string> language versions without yrewrite */
    private static function languageUrls(Article $article): array
    {
        return array_column(Address::languages($article), 'url', 'code');
    }

    /** Title of the browser tab: yrewrite's title, else „Seite – Website“ (start page: website) */
    public static function title(Article $article): string
    {
        $m = self::meta($article);
        if (null !== $m->documentTitle && '' !== $m->documentTitle) {
            return $m->documentTitle;
        }
        $site = (string) $m->siteName;
        if ($article->id === Article::getSiteStartArticleId() && $m->title === $article->name && '' !== $site) {
            return $site;
        }

        return '' !== $site && $site !== $m->title ? $m->title . ' – ' . $site : (string) $m->title;
    }

    /** Description, robots, canonical, hreflang, Open Graph and schema.org ({@see title()} is separate) */
    public static function render(Article $article): string
    {
        $m = self::meta($article);
        $meta = static fn (string $attr, string $name, string $value): string => '<meta ' . $attr . '="' . $name . '" content="' . escape($value) . '">';
        $t = [];
        if (null !== $m->description && '' !== $m->description) {
            $t['description'] = $meta('name', 'description', $m->description);
        }
        $t['robots'] = $meta('name', 'robots', $m->robots);
        if (null !== $m->url && $m->indexable()) {
            $t['canonical'] = '<link rel="canonical" href="' . escape($m->url) . '">';
        }
        if (count($m->alternates) > 1 && $m->indexable()) {
            foreach ($m->alternates as $code => $href) {
                $t['hreflang:' . $code] = '<link rel="alternate" hreflang="' . escape($code) . '" href="' . escape($href) . '">';
            }
        }
        foreach (['og:type' => $m->type, 'og:url' => $m->url, 'og:title' => $m->title ?: $m->siteName, 'og:description' => $m->description, 'og:site_name' => $m->siteName] as $k => $v) {
            if (null !== $v && '' !== $v) {
                $t[$k] = $meta('property', $k, $v);
            }
        }
        $image = self::image($m);
        foreach ($image as $k => $v) {
            $t['og:image' . ('url' === $k ? '' : ':' . $k)] = $meta('property', 'og:image' . ('url' === $k ? '' : ':' . $k), $v);
        }
        if ('article' === $m->type) {
            foreach (['published' => $m->published, 'modified' => $m->modified] as $k => $time) {
                if (null !== $time) {
                    $t['article:' . $k . '_time'] = $meta('property', 'article:' . $k . '_time', date(DATE_ATOM, $time));
                }
            }
        }
        $t['twitter:card'] = $meta('name', 'twitter:card', [] !== $image ? 'summary_large_image' : 'summary');
        /** @var array<string, string> $t */
        $t = Extension::dispatch(new ExtensionPoint('YREWRITE_SEO_TAGS', [...$t, ...$m->tags]));
        $graph = Editing::active() ? [] : (array) (StructuredData::graph($article, $m)['@graph'] ?? []);

        return implode("\n", $t) . "\n" . ([] !== $graph
            ? '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => array_values($graph)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . "</script>\n" : '');
    }

    /** @return array<string, string> url, type, width, height, alt – empty without an image */
    private static function image(PageMeta $m): array
    {
        $file = (string) $m->image;
        $external = 1 === preg_match('~^https?://~i', $file);
        $media = !$external && '' !== $file ? Media::get($file) : null;
        $url = $external ? $file : (null !== $media ? Address::absolute($media->getUrl()) : '');
        if ('' === $url) {
            return [];
        }

        return array_filter([
            'url' => $url,
            'type' => (string) ($m->imageType ?? $media?->type),
            'width' => (string) ($m->imageWidth ?? $media?->width),
            'height' => (string) ($m->imageHeight ?? $media?->height),
            'alt' => (string) ($m->imageAlt ?? (null !== $media ? AltText::of($media) : '')),
        ], static fn (string $v): bool => '' !== $v && '0' !== $v);
    }

    /** schema.org node of the organization: name, logo, address, phone, email, geo, opening hours, social media */
    public static function organizationNode(): array
    {
        $s = static fn (string $k) => trim((string) Settings::get($k, ''));
        $type = $s('schema_type') ?: 'Organization';
        $origin = Address::canonical(Article::getSiteStartArticleId(), Language::getCurrentId());
        $data = ['@type' => $type, '@id' => $origin . '#org', 'name' => Settings::name(), 'url' => $origin];
        if ('' !== $s('logo') && ($m = Media::get($s('logo')))) {
            $data['logo'] = Address::absolute($m->getUrl());
        }
        if ('' !== $s('street') || '' !== $s('city')) {
            $data['address'] = array_filter(['@type' => 'PostalAddress', 'streetAddress' => $s('street'), 'postalCode' => $s('zip'), 'addressLocality' => $s('city'), 'addressCountry' => $s('country')]);
        }
        if ('' !== $s('phone')) {
            $data['telephone'] = $s('phone');
        }
        if (filter_var($s('email'), FILTER_VALIDATE_EMAIL)) {
            $data['email'] = $s('email');
        }
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $spec = [];
        foreach ((array) Settings::get('hours', []) as $r) {
            if (isset($days[(int) ($r['tag'] ?? -1)]) && !empty($r['von']) && !empty($r['bis'])) {
                $slots = !empty($r['pause_von']) && !empty($r['pause_bis']) ? [[$r['von'], $r['pause_von']], [$r['pause_bis'], $r['bis']]] : [[$r['von'], $r['bis']]];
                foreach ($slots as [$o, $c]) {
                    $spec[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $days[(int) $r['tag']], 'opens' => $o, 'closes' => $c];
                }
            }
        }
        if ($spec && 'Organization' !== $type && 'Person' !== $type) {
            $data['openingHoursSpecification'] = $spec;
        }
        $same = array_values(array_filter(array_map(static fn ($x) => (string) ($x['url'] ?? ''), (array) Settings::get('social', [])), static fn ($u) => (bool) preg_match('~^https?://~', $u)));
        if ($same) {
            $data['sameAs'] = $same;
        }

        return $data;
    }
}
