<?php

namespace Klxm\Fluid;

use Klxm\Fluid\Seo\Head;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleCache;
use Redaxo\Core\Content\ArticleHandler;
use Redaxo\Core\Content\ArticleRevision;
use Redaxo\Core\Content\CategoryHandler;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\Translation\I18n;
use Yakamara\YRewrite\YRewrite;

use function array_key_exists;
use function in_array;
use function mb_strlen;
use function mb_substr;
use function preg_match;

/**
 * Page settings on the website: title and online status (core) plus the SEO and address fields of yrewrite.
 */
final class PageSettings
{
    /** Old table (until 1.0.0-beta.16), kept for the data */
    public const string TABLE = 'rex_fluid_page';

    /** Is the page set to „nicht indexieren“ (yrewrite)? */
    public static function noindex(int $articleId, int $languageId): bool
    {
        return self::get($articleId, $languageId)['noindex'];
    }

    /**
     * SEO fields of yrewrite. They belong to the article, so they apply to all languages.
     *
     * @return array{description: string, image: string, noindex: bool, title: string, canonical: string, url: string, urlType: string}
     */
    public static function get(int $articleId, int $languageId): array
    {
        $a = Address::yrewrite() ? Article::get($articleId, $languageId) : null;   // without yrewrite there are no SEO fields
        $v = static fn (string $key): string => trim((string) $a?->getValue($key));

        return ['description' => $v('yrewrite_description'), 'image' => $v('yrewrite_image'), 'noindex' => in_array((int) $v('yrewrite_index'), [-1, 2], true),
            'title' => $v('yrewrite_title'), 'canonical' => $v('yrewrite_canonical_url'), 'url' => $v('yrewrite_url'), 'urlType' => $v('yrewrite_url_type') ?: 'AUTO'];
    }

    /**
     * Overrides the page head data from an output – e.g. an element showing an entry:
     * PageSettings::override(['title' => …, 'description' => …, 'image' => 'datei.jpg', 'canonical' => 'https://…']).
     */
    public static function override(array $values): void
    {
        Head::override($values);
    }

    /** Title in the browser tab and in search results: custom SEO title or „Seite – Website“ (start page: website) */
    public static function title(Article $article, string $siteName = ''): string
    {
        return Head::title($article);
    }

    /**
     * Saves title, status and yrewrite's fields (SEO and address belong to the article: all languages).
     *
     * @param string|null $slug own address (yrewrite „CUSTOM“); empty = automatic, null = unchanged
     */
    public static function save(Article $article, string $name, bool $online, string $description, string $image, bool $noindex, string $title = '', ?string $slug = null, ?string $canonical = null): void
    {
        $name = trim($name);
        if ('' === $name) {
            throw new ApiError(I18n::rawMsg('fluid_error_title_required'));
        }
        if ($name !== $article->name) {
            ArticleHandler::edit($article->id, $article->languageId, ['name' => $name, 'template' => $article->templateKey]);
            if ($article->isStartArticle() && $article->categoryId) {
                CategoryHandler::edit($article->categoryId, $article->languageId, ['name' => $name]);
            }
        }
        if ($online !== $article->isOnline()) {
            if ($article->isStartArticle() && $article->categoryId) {
                CategoryHandler::changeStatus($article->categoryId, $article->languageId, $online ? 1 : 0);
            } else {
                ArticleHandler::changeStatus($article->id, $article->languageId, $online ? 1 : 0);
            }
        }
        if (!Address::yrewrite()) {
            ArticleCache::delete($article->id);

            return;
        }
        // a setting fluid does not know (index always; noindex, follow) stays as long as „nicht indexieren“ is not changed
        $index = (int) ($article->getValue('yrewrite_index') ?? 0);
        $isNoindex = in_array($index, [-1, 2], true);
        $row = ['yrewrite_title' => trim($title), 'yrewrite_description' => mb_substr(trim($description), 0, 300),
            'yrewrite_image' => '' !== $image && Media::get($image) ? $image : '', 'yrewrite_index' => $noindex === $isNoindex ? $index : ($noindex ? -1 : 0)];
        if (null !== $canonical) {
            $row['yrewrite_canonical_url'] = trim($canonical);
        }
        // a page that redirects (set in yrewrite) keeps its type
        $type = (string) ($article->getValue('yrewrite_url_type') ?: 'AUTO');
        if (null !== $slug && $article->id !== Article::getSiteStartArticleId() && in_array($type, ['AUTO', 'CUSTOM'], true)) {
            $slug = trim($slug);
            if (1 !== preg_match('~^[%#_.+\-/a-zA-Z0-9]*$~', $slug) || mb_strlen($slug) > 250) {
                throw new ApiError(I18n::rawMsg('fluid_address_invalid'));
            }
            $row += ['yrewrite_url' => $slug, 'yrewrite_url_type' => '' !== $slug ? 'CUSTOM' : 'AUTO'];
        }
        $sql = Sql::factory();
        // yrewrite keeps URL and SEO settings per language version (rex_article_translation, yrewrite #640)
        $sql->setTable('rex_article_translation')->setWhere(['article_id' => $article->id, 'language_id' => $article->languageId])->setValues($row)->update();
        ArticleCache::delete($article->id);
        if (array_key_exists('yrewrite_url', $row) && $row['yrewrite_url'] !== (string) $article->getValue('yrewrite_url')) {
            YRewrite::generatePathFile(['id' => $article->id, 'parent_id' => $article->categoryId ?? 0, 'language' => $article->languageId, 'extension_point' => 'ART_UPDATED']);
        }
    }

    /** Page head for the template (description, robots, canonical, hreflang, Open Graph, JSON-LD) – shorthand for Seo\Head::render() */
    public static function head(Article $article, string $siteName = ''): string
    {
        return Head::render($article);
    }

    /**
     * Images of a page for the sitemap: preview image, then images of the published, visible blocks (the core's
     * references, rex_article_slice_reference).
     *
     * @return list<string>
     */
    public static function sitemapImages(int $articleId, int $languageId): array
    {
        $files = [];
        $own = (string) (self::get($articleId, $languageId)['image'] ?? '');
        if ('' !== $own) {
            $files[] = $own;
        }
        $rows = Sql::factory()->getArray(
            'SELECT r.target FROM rex_article_slice_reference r JOIN rex_article_slice s ON s.id = r.slice_id
             WHERE r.type = ? AND s.article_id = ? AND s.language_id = ? AND s.revision = ? AND s.status = 1 ORDER BY s.content_section_id, s.priority',
            ['media', $articleId, $languageId, ArticleRevision::LIVE],
        );
        foreach ($rows as $r) {
            $files[] = (string) $r['target'];
        }
        $out = [];
        foreach (array_unique($files) as $file) {
            if (1 === preg_match('~\.(jpe?g|png|webp|avif|gif|svg)$~i', $file) && ($m = Media::get($file))) {
                $out[] = $m->getUrl();
            }
        }

        return $out;
    }
}
