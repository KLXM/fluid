<?php

namespace Klxm\Fluid\Data;

use Klxm\Fluid\Address;
use Klxm\Fluid\BlockModule;
use Klxm\Fluid\PageSettings;
use Klxm\Fluid\RecordUrl\RecordRef;
use Klxm\Fluid\RecordUrl\RecordUrls;
use Klxm\Fluid\Seo\PageMeta;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleRevision;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Yakamara\YForm\Field\Media;
use Yakamara\YForm\Field\Text;
use Yakamara\YForm\Field\Textarea;
use Yakamara\YRewrite\Domain;
use Yakamara\YRewrite\YRewrite;

use function array_diff_key;
use function array_key_exists;
use function array_key_first;
use function array_keys;
use function array_pad;
use function array_search;
use function explode;
use function http_build_query;
use function is_array;
use function parse_str;
use function Redaxo\Core\View\escape;
use function str_replace;

/**
 * Detail view of the data list: the page with ?eintrag={id}, or the address of a profile ({@see RecordUrls}).
 *
 * fluid does not rewrite.
 */
final class Detail
{
    public const string PARAM = 'eintrag';

    /**
     * Records in yrewrite's sitemap.xml.
     *
     * @internal
     * @param ExtensionPoint<list<string>> $ep
     * @return list<string>
     */
    #[AsExtension('YREWRITE_DOMAIN_SITEMAP')]
    public static function sitemap(ExtensionPoint $ep): array
    {
        $out = (array) $ep->subject;
        $domain = $ep->getParam('domain');
        foreach ($domain instanceof Domain ? YRewrite::getPathsByDomain($domain->getName()) : [] as $articleId => $paths) {
            foreach (array_keys($paths) as $languageId) {
                $article = Article::get($articleId, $languageId);
                if (null === $article || !$article->isOnline() || !$article->isPermitted() || PageSettings::noindex($articleId, $languageId)
                    || null === ($config = self::config($articleId, $languageId))) {
                    continue;
                }
                foreach (self::entries($config) as [$id, $title]) {
                    $out[] = "\n<url>\n\t<loc>" . escape(Address::absolute(self::url(Address::canonical($articleId, $languageId), $title, $id, $config))) . "</loc>\n</url>";
                }
            }
        }

        return $out;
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
        if ('' !== $table && $article > 0 && $language > 0 && null !== ($profile = RecordUrls::for($table, $article))) {
            $own = array_diff_key($params, ['article_id' => 1, 'language' => 1]);
            $url = $profile->url(new RecordRef($table, $id, $title, $article, $language, $own));
            if (null !== $url && '' !== $url) {
                return str_replace('&amp;', '&', $url);
            }
        }

        return $path . '?' . http_build_query([...$params, self::PARAM => $id]);
    }

    /** @internal Page head of an entry: title, description, image, canonical and hreflang */
    public static function pageMeta(PageMeta $m, Article $article): PageMeta
    {
        $id = Article::getCurrentId() === $article->id ? Request::get(self::PARAM, 'int', 0) : 0;
        $config = $id > 0 ? self::config($article->id, $article->languageId) : null;
        $title = null !== $config ? self::title($config, $id) : null;
        if (null === $title) {
            return $m;
        }
        $m->merge(self::meta($config, $id, $title));
        $m->type = 'article';
        if (null !== $m->url) {
            $m->url = Address::absolute(self::url($m->url, $title, $id, $config));
        }
        $alternates = [];
        foreach (Language::getAll() as $l) {
            if (!isset($m->alternates[$l->code])) {
                continue;
            }
            $c = $l->id === $article->languageId ? $config : self::config($article->id, $l->id);
            if (null !== $c && null !== ($t = self::title($c, $id))) {
                $alternates[$l->code] = Address::absolute(self::url($m->alternates[$l->code], $t, $id, $c));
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
