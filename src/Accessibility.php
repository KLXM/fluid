<?php

namespace Klxm\Fluid;

use Klxm\Tiptap\Accessibility as Fix;
use Klxm\Tiptap\Output;
use Redaxo\Core\Content\ExtensionPoint\ArticleContentOutput;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;

use function function_exists;
use function is_string;
use function parse_url;
use function preg_match;
use function preg_replace;
use function str_contains;

use const PHP_URL_HOST;

/**
 * Accessible page content by default (WCAG 2.2, EN 301 549, BITV 2.0): fluid corrects what the markup of blocks, kits
 * and native modules states, for visitors only – while editing the page stays as stored.
 *
 *  - one h1 per page, heading levels without skips (1.3.1, 2.4.6) – the order chosen by the editors stays,
 *  - image and text in one link: the image gets alt="" (H2); image-only links keep or get a name (F89),
 *  - alt that repeats the caption becomes alt="",
 *  - links opening a new window get a visually hidden notice (G201), links to files type and size (2.4.4),
 *  - header cells of tables get scope (H63).
 *
 * The fixes come from klxm/tiptap ({@see Fix}); texts in the language of the page (the kit's `lt()` if present). Kits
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
            $html = Fix::headings($html, 2, !self::$h1Seen);
            self::$h1Seen = self::$h1Seen || 1 === preg_match('~<h1[\s>]~i', $html);
        }

        return Fix::fix($html, self::text('(öffnet in neuem Tab)', 'tiptap_a11y_new_window'), self::hiddenClass(), self::targetName(...));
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

    /** Website text: the kit's translation (lt(), project overrides) – otherwise klxm/tiptap's in the page language */
    private static function text(string $german, string $key): string
    {
        return function_exists('lt') ? (string) lt($german) : Output::text($key);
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
