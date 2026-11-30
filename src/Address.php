<?php

namespace Klxm\Fluid;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Core;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Util\Str;
use Yakamara\YRewrite\YRewrite;

use function in_array;
use function array_key_first;
use function class_exists;
use function ltrim;
use function preg_match;
use function reset;
use function rtrim;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strrpos;
use function strip_tags;
use function substr;
use function trim;

/** Addresses of pages – from the core and, if installed, yrewrite; fluid has no routing of its own. */
final class Address
{
    /** Is yrewrite installed (clean addresses, domains, SEO fields)? */
    public static function yrewrite(): bool
    {
        return class_exists(YRewrite::class);
    }

    /** Base path of the website without a slash at the end ('' in the web root) */
    public static function base(): string
    {
        if (!Core::hasRequest()) {
            return '';
        }
        $base = Core::getRequest()->getBasePath();
        if (Core::isBackend()) {
            $base = substr($base, 0, (int) strrpos($base, '/'));
        }

        return rtrim($base, '/');
    }

    /** @param array<string, mixed> $params */
    public static function url(int $articleId, int $languageId, array $params = []): string
    {
        return str_replace('&amp;', '&', Url::article($articleId, $languageId, $params));
    }

    public static function absolute(string $url): string
    {
        if (1 === preg_match('~^https?://~i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '//')) {
            return (Core::hasRequest() ? Core::getRequest()->getScheme() : 'https') . ':' . $url;
        }
        $url = str_starts_with($url, './') ? substr($url, 1) : $url;
        $base = self::base();
        $path = '' !== $base && str_starts_with($url, $base . '/') ? substr($url, strlen($base)) : $url;

        return self::origin() . (str_starts_with($path, '/') || '' === $path ? '' : '/') . $path;
    }

    /** Canonical, absolute address of a page */
    public static function canonical(int $articleId, int $languageId): string
    {
        return self::absolute(self::yrewrite() ? str_replace('&amp;', '&', YRewrite::getFullUrlByArticleId($articleId, $languageId)) : self::url($articleId, $languageId));
    }

    /**
     * The page in all languages.
     *
     * @return list<array{id: int, code: string, name: string, url: string, current: bool, online: bool}>
     */
    public static function languages(Article $article, bool $all = false): array
    {
        $out = [];
        // a domain may have only some of the languages
        $domain = self::yrewrite() ? YRewrite::getDomainByArticleId($article->id, $article->languageId) : null;
        $allowed = $domain?->getClangs() ?: null;
        foreach (Language::getAll() as $l) {
            if (null !== $allowed && !in_array($l->id, $allowed, true)) {
                continue;
            }
            $a = Article::get($article->id, $l->id);
            $online = $l->isOnline() && true === $a?->isOnline();
            if (null !== $a && ($all || $online)) {
                $out[] = ['id' => $l->id, 'code' => $l->code, 'name' => $l->name, 'url' => self::url($a->id, $l->id), 'current' => $l->id === $article->languageId, 'online' => $online];
            }
        }

        return $out;
    }

    /**
     * Page and language an address path of this website leads to (yrewrite).
     *
     * @return array{int, int}|null [article, language]
     */
    public static function find(string $path): ?array
    {
        if (!self::yrewrite()) {
            return null;
        }
        $path = ltrim($path, '/');
        $domain = YRewrite::getCurrentDomain() ?? YRewrite::getDefaultDomain();
        foreach ([$domain, YRewrite::getDefaultDomain()] as $d) {
            foreach ([$path, rtrim($path, '/'), rtrim($path, '/') . '/'] as $try) {
                $hit = YRewrite::getArticleIdByUrl($d, $try);
                if (false !== $hit && [] !== $hit) {
                    return [(int) array_key_first($hit), (int) reset($hit)];
                }
            }
        }

        return null;
    }

    /** A typed path of this website („/news“) as the address of the page in the current language; anything else unchanged */
    public static function localize(string $href): string
    {
        if (Language::count() < 2 || 1 !== preg_match('~^(/(?!/)[^?#]*)(.*)$~s', $href, $m)) {
            return $href;
        }
        $hit = self::find($m[1]);
        $article = null !== $hit && $hit[1] !== Language::getCurrentId() ? Article::get($hit[0], Language::getCurrentId()) : null;

        return null !== $article && $article->isOnline() ? self::url($article->id, $article->languageId) . $m[2] : $href;
    }

    /** Part of an address from a name */
    public static function slugify(string $text): string
    {
        return self::yrewrite() ? trim(YRewrite::getScheme()->normalize(strip_tags($text), Language::getCurrentId()), '-') : Str::normalize(strip_tags($text), '-');
    }

    private static function origin(): string
    {
        return Core::hasRequest() ? Core::getRequest()->getSchemeAndHttpHost() . self::base() : rtrim((string) Core::getProject()->baseUrl, '/');
    }
}
