<?php

namespace Klxm\Fluid;

use Klxm\Fluid\Data\Detail;
use Klxm\Fluid\Tiptap\FluidProfile;
use Klxm\Tiptap\Mode;
use Klxm\Tiptap\Tiptap;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Language\Language;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\Util\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

use function in_array;

use const ENT_QUOTES;

/**
 * Output rich text safely: paragraphs, headings h2–h4, quote, lists, <mark>, <code>, <sup>, <sub>, links (also
 * data-link="redaxo://ID"). Classes only as the text formats of fluid's editor profile (the kit's {@see TextFormats} and
 * those of other addons via `#[AsTiptapStyles]`) – others are dropped, also those of another kit. No style attributes; links to articles get the
 * current address on output.
 */
final class RichText
{
    /**
     * @param string|null $profile TipTap profile of the field (RichText field with `profile:`); other profiles than
     *                             fluid's are rendered by klxm/tiptap (Markdown, own sanitizing and classes)
     */
    public static function html(?string $html, ?string $profile = null): string
    {
        if (!self::isFluid($profile)) {
            return Tiptap::render($html, $profile);
        }
        $html = trim((string) $html);
        if ('' === $html) {
            return '';
        }
        // Plain text from a text field → paragraphs
        if (!preg_match('~<(p|h[2-4]|ul|ol|dl|blockquote)\b~i', $html)) {
            $html = '<p>' . preg_replace('~\R{2,}~', '</p><p>', nl2br(htmlspecialchars($html, ENT_QUOTES), false)) . '</p>';
        }
        // TipTap writes link targets into href (redaxo://12, media://file …) – store them like before as data-link,
        // the sanitizer would drop the scheme
        $html = (string) preg_replace_callback('~<a\b([^>]*)\shref="((?:redaxo|media|detail|route)://[^"]*)"([^>]*)>~i', static function (array $m): string {
            $attrs = (string) preg_replace('~\sdata-link="[^"]*"~', '', $m[1] . $m[3]);

            return '<a href="#" data-link="' . $m[2] . '"' . $attrs . '>';
        }, $html);
        $html = Str::sanitizeHtml($html, self::config());

        // Restrict classes to the text formats of fluid's editor profile (kit and other addons, #[AsTiptapStyles])
        $profile = Tiptap::profile(FluidProfile::NAME);
        $html = (string) preg_replace_callback('~<(p|span|ul|ol|h[2-4]|a)\b([^>]*?)\sclass="([^"]*)"~i', static function (array $m) use ($profile): string {
            $allowed = $profile->styleClasses($m[1]);
            $keep = array_filter(explode(' ', $m[3]), static fn (string $c): bool => in_array($c, $allowed, true));

            return '<' . $m[1] . $m[2] . ($keep ? ' class="' . implode(' ', $keep) . '"' : '');
        }, $html);

        // Links: current address from data-link – redaxo://ID (page), media://datei (media pool), detail://seite/id and
        // route://quelle/id (record)
        return (string) preg_replace_callback('~<a\b([^>]*)>~i', static function (array $m): string {
            $attrs = $m[1];
            if (!preg_match('~\sdata-link="([^"]+)"~', $attrs, $l)) {
                // typed path of the website („/news“): address in the language of the page
                if (1 === preg_match('~\shref="(/[^/"][^"]*|/)"~', $attrs, $h)) {
                    $local = Address::localize($href = html_entity_decode($h[1], ENT_QUOTES));
                    if ($local !== $href) {
                        return '<a' . str_replace($h[0], ' href="' . htmlspecialchars($local, ENT_QUOTES) . '"', $attrs) . '>';
                    }
                }

                return $m[0];
            }
            $url = self::linkUrl(html_entity_decode($l[1], ENT_QUOTES));
            if (null === $url) {
                return $m[0];
            }
            $attrs = preg_replace('~\shref="[^"]*"~', '', $attrs) ?? $attrs;
            // the core replaces redaxo://ID in the whole output of a slice – also here, where the editor needs the
            // reference; as entity the browser still reads redaxo://ID (dataset), the replacement does not see it
            $attrs = str_replace('://', ':&#47;&#47;', $attrs);

            return '<a href="' . htmlspecialchars($url, ENT_QUOTES) . '"' . $attrs . '>';
        }, $html);
    }

    /** Name of the TipTap profile of a field: its own one, otherwise fluid's */
    public static function profileName(?string $profile): string
    {
        return null !== $profile && '' !== $profile ? $profile : FluidProfile::NAME;
    }

    /** Does the field use fluid's profile (HTML with fluid's links and text formats)? */
    public static function isFluid(?string $profile): bool
    {
        return FluidProfile::NAME === self::profileName($profile);
    }

    /** Does the field store Markdown (profile in Markdown mode)? Edited on the page with its source, see Block::edit() */
    public static function isMarkdown(?string $profile): bool
    {
        return !self::isFluid($profile) && Mode::Markdown === Tiptap::profile(self::profileName($profile))->mode;
    }

    /**
     * Stored rich text for the editor (TipTap): link targets from data-link back into href, so the link dialog shows the
     * page or file instead of its current address.
     */
    public static function forEditor(?string $html): string
    {
        return (string) preg_replace_callback('~<a\b([^>]*)\sdata-link="([^"]+)"([^>]*)>~i', static function (array $m): string {
            $attrs = (string) preg_replace('~\shref="[^"]*"~', '', $m[1] . $m[3]);

            return '<a href="' . $m[2] . '"' . $attrs . '>';
        }, (string) $html);
    }

    /** Address for a stored link target ('#' if the target no longer exists, null for an unknown format) */
    public static function linkUrl(string $ref): ?string
    {
        if (preg_match('~^redaxo://(\d+)(?:-(\d+))?(#[\w-]+)?$~', $ref, $r)) {
            $art = Article::get((int) $r[1], '' !== ($r[2] ?? '') ? (int) $r[2] : null);

            return $art ? $art->getUrl() . ($r[3] ?? '') : '#';
        }
        if (preg_match('~^media://(.+)$~', $ref, $r)) {
            $media = Media::get(rawurldecode($r[1]));

            return null !== $media ? $media->getUrl() : '#';
        }
        if (preg_match('~^detail://(\d+)/(\d+)(#[\w-]+)?$~', $ref, $r)) {
            $lang = Language::getCurrentId();
            $cfg = Detail::config((int) $r[1], $lang);
            $title = null !== $cfg ? Detail::title($cfg, (int) $r[2]) : null;

            return null === $title ? '#' : Detail::url(Address::url((int) $r[1], $lang), $title, (int) $r[2], $cfg) . ($r[3] ?? '');
        }
        if (preg_match('~^route://([\w.-]+)/([^/#]+)(#[\w-]+)?$~', $ref, $r)) {
            return '#';   // sources of klxm/routes (until 1.0.0-beta.49) no longer exist
        }

        return null;
    }

    private static function config(): HtmlSanitizerConfig
    {
        static $config = null;

        return $config ??= new HtmlSanitizerConfig()
            ->allowElement('p', ['class'])->allowElement('br')->allowElement('strong')->allowElement('b')->allowElement('em')->allowElement('i')
            ->allowElement('mark')->allowElement('code')->allowElement('sup')->allowElement('sub')->allowElement('span', ['class'])
            ->allowElement('h2', ['id', 'class'])->allowElement('h3', ['id', 'class'])->allowElement('h4', ['id', 'class'])
            ->allowElement('ul', ['class'])->allowElement('ol', ['class', 'type', 'start'])->allowElement('li')->allowElement('blockquote')
            ->allowElement('dl')->allowElement('dt')->allowElement('dd')
            ->allowElement('a', ['href', 'title', 'target', 'rel', 'class', 'data-link', 'data-video-lb'])
            ->allowRelativeLinks()->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])->withMaxInputLength(-1);
    }
}
