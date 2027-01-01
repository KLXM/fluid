<?php

namespace Klxm\Fluid;

use Klxm\Tiptap\Accessibility as Fix;
use Redaxo\Core\Content\ExtensionPoint\ArticleContentOutput;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\Language\Language;

use function array_pop;
use function function_exists;
use function is_string;
use function parse_url;
use function preg_replace;
use function preg_replace_callback;
use function str_contains;
use function strtolower;
use function substr;

use const PHP_URL_HOST;

/**
 * Accessible page content by default (WCAG 2.2, EN 301 549, BITV 2.0): fluid corrects what the markup of blocks, kits
 * and native modules states, for visitors only – while editing the page stays as stored.
 *
 *  - one h1 per page (further h1 become h2); other heading levels stay as the editors chose them,
 *  - image and text in one link: the image gets alt="" (H2); image-only links keep or get a name (F89),
 *  - alt that repeats the caption becomes alt="",
 *  - links opening a new window get a visually hidden notice (G201), links to files type and size (2.4.4),
 *  - header cells of tables get scope (H63).
 *
 * The fixes come from klxm/tiptap ({@see Fix}); texts in the language of the page ({@see self::newWindow()}). Kits
 * name their class for visually hidden text with `'sr_only' => 'sr-only'` in kit.php.
 */
final class Accessibility
{
    private static bool $h1Seen = false;

    /** @internal content of the page (all slices, also native modules) */
    #[AsExtension(ArticleContentOutput::class, ExtensionLevel::Late)]
    public static function content(ArticleContentOutput $ep): string
    {
        $html = (string) $ep->subject;
        if (!Core::isFrontend() || Editing::active() || '' === $html) {
            return $html;
        }

        return self::html($html);
    }

    /**
     * Fixes for a piece of page content. $headings: levels without skips and at most one h1 per request (false for
     * parts whose headings are fixed elsewhere, e.g. a dialog).
     */
    public static function html(string $html, bool $headings = true): string
    {
        if ($headings) {
            $html = self::oneH1($html);
        }

        return Fix::fix($html, self::newWindow(), self::hiddenClass(), self::targetName(...));
    }

    /**
     * At most one h1 per request: every further h1 becomes h2. Other levels stay as the editors chose them – skipped
     * levels are no WCAG failure and changing them would change the look; the editor hints point them out instead.
     */
    private static function oneH1(string $html): string
    {
        if (!str_contains($html, '<h1') && !str_contains($html, '<H1')) {
            return $html;
        }
        $open = [];

        return (string) preg_replace_callback('~<(/?)h1(?=[\s>])~i', static function (array $m) use (&$open): string {
            if ('/' === $m[1]) {
                return '</h' . (array_pop($open) ?? 1);
            }
            $level = self::$h1Seen ? 2 : 1;
            self::$h1Seen = true;
            $open[] = $level;

            return '<h' . $level;
        }, $html);
    }

    /** Has the page got its h1 already (e.g. from the template before the content)? */
    public static function h1(bool $seen = true): void
    {
        self::$h1Seen = $seen;
    }

    /** Class of the active kit for visually hidden text (kit.php → sr_only), without a kit the one of klxm/tiptap */
    public static function hiddenClass(): string
    {
        try {
            $class = Kit::active()->definition()['sr_only'] ?? null;
        } catch (\Throwable) {
            $class = null;
        }

        return is_string($class) && '' !== $class ? $class : 'rex-sr-only';
    }

    /**
     * Notice „(öffnet in neuem Tab)“ in the language of the page: the kit's translation (lt(), projects via
     * FLUID_SITE_TRANSLATIONS) if it has one, otherwise the one of klxm/tiptap (many languages, English as fallback).
     */
    public static function newWindow(): string
    {
        $german = '(öffnet in neuem Tab)';
        if (function_exists('lt')) {
            $text = (string) lt($german);
            if ($text !== $german || 'de' === self::language()) {
                return $text;
            }
        }

        return Fix::siteText('new_window');
    }

    private static function language(): string
    {
        try {
            return substr(strtolower(Language::getCurrent()->code), 0, 2);
        } catch (\Throwable) {
            return 'de';
        }
    }

    /** Name for an image-only link without alt text: host of an external address */
    private static function targetName(string $href): ?string
    {
        if (!str_contains($href, '://')) {
            return null;
        }
        $host = (string) parse_url($href, PHP_URL_HOST);

        return '' !== $host ? (string) preg_replace('~^www\.~', '', $host) : null;
    }
}
