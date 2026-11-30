<?php

namespace Klxm\Fluid\Data;

use Klxm\Fluid\BlockModule;
use Klxm\Fluid\RecordUrl\RecordRef;
use Klxm\Fluid\RecordUrl\RecordUrls;
use Klxm\Routes\ExtensionPoint\ArticleMeta;
use Klxm\Routes\RouteMatch;
use Klxm\Routes\Router;
use Klxm\Routes\Routes;
use Klxm\Routes\Seo\PageMeta;
use Klxm\Routes\Sitemap;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleRevision;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Yakamara\YForm\Field\Media;
use Yakamara\YForm\Field\Text;
use Yakamara\YForm\Field\Textarea;

use function array_diff_key;
use function array_key_exists;
use function array_key_first;
use function array_pad;
use function array_search;
use function explode;
use function str_replace;
use function http_build_query;
use function is_array;
use function parse_str;


/**
 * Detail view of the data list: the page with ?eintrag={id}, or the address of a profile ({@see RecordUrls}).
 *
 * fluid does not rewrite. Addresses /{seite}/{titel}-{id} of earlier versions still resolve and redirect.
 */
final class Detail
{
    public const string PARAM = 'eintrag';

    /** Register with the routing: addresses of earlier versions (/seite/titel-ID → 301), detail pages in the sitemap.xml */
    public static function boot(): void
    {
        Router::resolver(static function (string $full, int $lang): ?RouteMatch {
            if (null === ($dm = self::match($full, $lang))) {
                return null;
            }
            [$pid, $eid] = $dm;
            $cfg = (array) self::config($pid, $lang);
            $title = self::title($cfg, $eid);
            if (null === $title) {
                return null;
            }
            // the same thing in other languages: page with a data list where the entry meets the condition
            $alternates = [];
            foreach (Language::getAll() as $l) {
                $c = $l->id === $lang ? $cfg : self::config($pid, $l->id);
                $t = $l->id === $lang ? $title : ($c ? self::title($c, $eid) : null);
                if (null !== $t && '' !== ($page = Router::url($pid, $l->id))) {
                    $alternates[$l->id] = self::url($page, $t, $eid, $c);
                }
            }

            // Titles can change (also back): do not cache the redirect to the correct address
            return new RouteMatch($pid, $lang, [self::PARAM => $eid], self::url(Router::url($pid, $lang), $title, $eid, $cfg),
                cacheRedirect: false, meta: self::meta($cfg, $eid, $title), alternates: $alternates);
        });
        Sitemap::children(static function (int $id, int $lang, string $loc): iterable {
            if ($cfg = self::config($id, $lang)) {
                foreach (self::entries($cfg) as [$eid, $etitle]) {
                    yield ['loc' => Router::absolute(self::url($loc, $etitle, $eid, $cfg))];
                }
            }
        });
    }

    /** Settings of the first data list with detail view on a page (live version) */
    public static function config(int $articleId, int $languageId): ?array
    {
        static $cache = [];
        $key = $articleId . '/' . $languageId;
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = null;
            $rows = Sql::factory()->getArray("SELECT module, data FROM rex_article_slice WHERE article_id = ? AND language_id = ? AND revision = ? AND status = 1 AND module LIKE '%.datalist' ORDER BY priority",
                [$articleId, $languageId, ArticleRevision::LIVE]);
            foreach ($rows as $r) {
                $d = BlockModule::stored($r['data'])['values'];
                // List template: image and text field of the template (title, condition and addresses stay with the block)
                if (null !== ($cls = BlockModule::classFor((string) $r['module']))) {
                    $d = ListTemplates::resolve($cls, $d);
                }
                if (!empty($d['detail']) && '' !== (string) ($d['table'] ?? '')) {
                    $cache[$key] = $d + ['_language' => $languageId, '_article' => $articleId];   // Language of the page (field „Sprache“ of the table)
                    break;
                }
            }
            // other elements with a detail view of records (e.g. posts from a table): table, title, text and image field
            if (null === $cache[$key]) {
                $other = Extension::dispatch(new ExtensionPoint('FLUID_DETAIL_CONFIG', null, ['article_id' => $articleId, 'language_id' => $languageId]));
                if (is_array($other) && '' !== (string) ($other['table'] ?? '')) {
                    $cache[$key] = $other + ['detail' => true, '_language' => $languageId, '_article' => $articleId];
                }
            }
        }

        return $cache[$key];
    }

    /** Last part of the address: „titel-des-eintrags-12“ */
    public static function slug(string $title, int $id): string
    {
        $s = substr(Routes::slugify($title), 0, 80);

        return ('' !== trim($s, '-') ? rtrim($s, '-') . '-' : '') . $id;
    }

    /**
     * Address of an entry: from the profile of its table ({@see RecordUrls}), else the page's address with `?eintrag={id}` –
     * fluid itself does not rewrite.
     *
     * @param array<string, mixed>|null $config {@see config()} or the data of the element plus `_article` and `_language`;
     *     without it always the default address
     */
    public static function url(string $pageUrl, string $title, int $id, ?array $config = null): string
    {
        [$path, $query] = array_pad(explode('?', str_replace('&amp;', '&', $pageUrl), 2), 2, '');
        parse_str($query, $params);
        unset($params[self::PARAM]);
        $table = (string) ($config['table'] ?? '');
        $article = (int) ($config['_article'] ?? 0);
        $language = (int) ($config['_language'] ?? 0);
        if ('' !== $table && $article > 0 && $language > 0 && null !== ($profile = RecordUrls::for($table))) {
            $own = array_diff_key($params, ['article_id' => 1, 'language' => 1]);
            $url = $profile->url(new RecordRef($table, $id, $title, $article, $language, $own));
            if (null !== $url && '' !== $url) {
                return str_replace('&amp;', '&', $url);
            }
        }

        return $path . '?' . http_build_query([...$params, self::PARAM => $id]);
    }

    /** @internal Page head of an entry: title, description, image, canonical and hreflang */
    #[AsExtension(level: ExtensionLevel::Late)]
    public static function articleMeta(ArticleMeta $ep): PageMeta
    {
        $m = $ep->subject;
        $article = $ep->article;
        $id = Article::getCurrentId() === $article->id ? Request::get(self::PARAM, 'int', 0) : 0;
        $config = $id > 0 ? self::config($article->id, $article->languageId) : null;
        $title = null !== $config ? self::title($config, $id) : null;
        if (null === $title) {
            return $m;
        }
        $m->merge(self::meta($config, $id, $title));
        $m->type = 'article';
        if (null !== $m->url) {
            $m->url = Router::absolute(self::url($m->url, $title, $id, $config));
        }
        $alternates = [];
        foreach (Language::getAll() as $l) {
            if (!isset($m->alternates[$l->code])) {
                continue;
            }
            $c = $l->id === $article->languageId ? $config : self::config($article->id, $l->id);
            if (null !== $c && null !== ($t = self::title($c, $id))) {
                $alternates[$l->code] = Router::absolute(self::url($m->alternates[$l->code], $t, $id, $c));
            }
        }
        if (isset($m->alternates['x-default']) && [] !== $alternates) {
            $alternates['x-default'] = $alternates[array_search($m->alternates['x-default'], $m->alternates, true)] ?? $alternates[array_key_first($alternates)];
        }
        $m->alternates = $alternates;

        return $m;
    }

    /** Meta data of an entry for the page head: title, description (text field), image */
    public static function meta(array $config, int $id, string $title): PageMeta
    {
        $t = YFormBridge::table((string) $config['table']);
        $row = $t ? YFormBridge::row($t, $id, YFormBridge::field($t, (string) ($config['filter_field'] ?? '')), trim((string) ($config['filter_value'] ?? '')), $config['_language'] ?? null) : null;
        if (!$t || !$row) {
            return new PageMeta(title: $title);
        }
        $textF = YFormBridge::field($t, (string) ($config['text_field'] ?? ''), [Textarea::class]);
        $imageF = YFormBridge::field($t, (string) ($config['image_field'] ?? ''), [Media::class]);
        $text = $textF ? trim((string) preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags(YFormBridge::text($row, $textF))))) : '';

        return new PageMeta(
            title: '' !== $title ? $title : null,
            description: '' !== $text ? mb_strimwidth($text, 0, 160, '…') : null,
            image: $imageF && '' !== ($f = YFormBridge::file($row, $imageF)) ? $f : null,
            type: 'article',
        );
    }

    /** Address without page: [page ID, entry ID] if it matches a detail view */
    public static function match(string $full, int $languageId): ?array
    {
        if (!preg_match('~^(?:(.*)/)?(?:[a-z0-9-]*-)?(\d+)$~', $full, $m)) {
            return null;
        }
        $page = '' === $m[1] ? Article::getSiteStartArticleId() : Routes::find($m[1], $languageId);

        return null !== $page && null !== self::config($page, $languageId) ? [$page, (int) $m[2]] : null;
    }

    /** All entries of a data list with detail view: [[id, title], …] (sitemap) */
    public static function entries(array $config, int $limit = 1000): array
    {
        $t = YFormBridge::table((string) $config['table']);
        if (!$t) {
            return [];
        }
        $f = YFormBridge::field($t, (string) ($config['title_field'] ?? ''), [Text::class]);
        $rows = YFormBridge::rows($t, ['filter' => YFormBridge::field($t, (string) ($config['filter_field'] ?? '')), 'value' => trim((string) ($config['filter_value'] ?? '')), 'limit' => $limit, 'language' => $config['_language'] ?? null]);

        return array_map(static fn ($r) => [(int) $r->id, $f ? YFormBridge::text($r, $f) : ''], $rows);
    }

    /** Title of an entry for the address (title field of the data list) */
    public static function title(array $config, int $id): ?string
    {
        $t = YFormBridge::table((string) $config['table']);
        if (!$t) {
            return null;
        }
        $f = YFormBridge::field($t, (string) ($config['title_field'] ?? ''), [Text::class]);
        $row = YFormBridge::row($t, $id, YFormBridge::field($t, (string) ($config['filter_field'] ?? '')), trim((string) ($config['filter_value'] ?? '')), $config['_language'] ?? null);

        return $row ? ($f ? YFormBridge::text($row, $f) : '') : null;
    }
}
