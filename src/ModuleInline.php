<?php

namespace Klxm\Fluid;

use Klxm\Tiptap\Field\Editor;
use Redaxo\Core\Content\ArticleSlice;
use Redaxo\Core\Content\ContentHandler;
use Redaxo\Core\Content\Module;
use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Form\Field\Textarea;
use Redaxo\Core\Form\Form;
use Redaxo\Core\Form\FormSchema;
use Redaxo\Core\Translation\I18n;
use Throwable;

use function array_pop;
use function count;
use function html_entity_decode;
use function implode;
use function in_array;
use function is_string;
use function mb_chr;
use function mb_ord;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function preg_replace_callback;
use function Redaxo\Core\View\escape;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function strrpos;
use function strtolower;
use function substr;
use function trim;

use const ENT_HTML5;
use const ENT_QUOTES;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

/**
 * Text of ordinary REDAXO modules (no fluid blocks) directly on the page.
 *
 * In edit mode the module is rendered a second time with marked values: each non-empty `Text`/`Textarea` property
 * (and TipTap field `Editor` of klxm/tiptap) gets
 * invisible characters of the Unicode private use area around it (start mark with the field number, end mark).
 * `escape()` keeps them, so afterwards the output shows where a value ended up unchanged:
 *
 * - in the text of an element → `<span data-edit="property">…</span>`, editable like the fields of fluid blocks; a TipTap
 *   field → `<div data-edit="property" data-edit-mode="rich">`, the editor starts with the stored value (links and
 *   Markdown stay as stored), the rendered HTML only has to be complete
 * - in an attribute (`alt`, `href` …), in `<script>`/`<style>`/`<textarea>`/`<title>`/`<option>`/`<button>`, or
 *   changed by the module (shortened, upper case, with markup) → only the marks are removed, the field stays in the
 *   sidebar form
 *
 * Visitors never get the second rendering. Saving converts and checks the value like the backend form of the core
 * (field types, `validate()`, `beforeSave()`/`afterSave()`).
 *
 * @internal
 */
final class ModuleInline
{
    /** End mark of every value */
    private const string END = "\u{E0FF}";

    /** Start mark of field n: U+E100 + n */
    private const int FIRST = 0xE100;

    /** At most this many fields per module are marked */
    private const int MAX = 0xFF;

    /** Elements without closing tag */
    private const array VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

    /** Elements whose content can't be edited as text */
    private const string RAW = 'script|style|textarea|title|option|select|button|template';

    /**
     * Properties of the module that can be edited on the page, by field number.
     *
     * @param class-string<Module> $class
     * @return array<int, string>
     */
    public static function props(string $class): array
    {
        $props = [];
        foreach (FormSchema::of($class)->fields as $prop => $definition) {
            if (count($props) >= self::MAX) {
                break;
            }
            if (in_array($definition->field::class, [Text::class, Textarea::class, Editor::class], true) && 'string' === $definition->type->name) {
                $props[] = (string) $prop;
            }
        }

        return $props;
    }

    /**
     * Output of the slice with its text fields made editable – null if nothing can be edited or the second rendering
     * differs from the normal output (then the normal output is used).
     *
     * @param string $output normal output of the slice
     */
    public static function render(ArticleSlice $slice, string $output): ?string
    {
        // a problem of the second rendering must never break the page: then the normal output stays
        try {
            return self::marked($slice, $output);
        } catch (Throwable) {
            return null;
        }
    }

    private static function marked(ArticleSlice $slice, string $output): ?string
    {
        $class = Module::getClass($slice->moduleKey);
        if (null === $class) {
            return null;
        }
        $props = self::props($class);
        if (!$props) {
            return null;
        }

        // own instance: the one of Module::of() is shared and would keep the marks
        $module = new $class($slice);
        $schema = FormSchema::of($class);
        $schema->hydrate($module, $slice->data);

        /** @var array<int, array{string, string, string, ?string}> $marked field number → property, value, mode, TipTap profile */
        $marked = [];
        foreach ($props as $i => $prop) {
            $definition = $schema->fields[$prop];
            if (!$definition->isInitialized($module)) {
                continue;
            }
            $value = $definition->getValue($module);
            if (!is_string($value) || '' === trim($value) || preg_match('/[\x{E000}-\x{E1FF}]/u', $value)) {
                continue;
            }
            $definition->setValue($module, mb_chr(self::FIRST + $i) . $value . self::END);
            $field = $definition->field;
            $marked[$i] = match (true) {
                $field instanceof Editor => [$prop, $value, 'rich', $field->profile ?? 'tiptap.default'],
                $field instanceof Textarea => [$prop, $value, 'lines', null],
                default => [$prop, $value, 'plain', null],
            };
        }
        if (!$marked) {
            return null;
        }

        $html = self::align($module->output(), $output);

        return null === $html ? null : self::resolve($html, $marked);
    }

    /**
     * The marked output, if it matches the normal one without the marks – or misses one contiguous part of it, e.g. a
     * `<style>` a module adds only once per page (`static $done`): that part is put back at its place. Any other
     * difference (counters, random ids …) gives null.
     */
    public static function align(string $marked, string $output): ?string
    {
        $plain = (string) preg_replace('/[\x{E0FF}-\x{E1FF}]/u', '', $marked);
        if ($plain === $output) {
            return $marked;
        }
        // escaped marks (JSON, URL) would shift the positions
        if (self::strip($plain) !== $plain) {
            return null;
        }
        $missing = strlen($output) - strlen($plain);
        if ($missing <= 0) {
            return null;
        }
        $prefix = 0;
        $max = strlen($plain);
        while ($prefix < $max && $plain[$prefix] === $output[$prefix]) {
            ++$prefix;
        }
        if (substr($plain, $prefix) !== substr($output, $prefix + $missing)) {
            return null;
        }

        // position in the marked output: every mark before it is three bytes long
        $at = $prefix;
        if (preg_match_all('/[\x{E0FF}-\x{E1FF}]/u', $marked, $marks, PREG_OFFSET_CAPTURE)) {
            foreach ($marks[0] as [, $offset]) {
                if ($offset >= $at) {
                    break;
                }
                $at += 3;
            }
        }

        return substr($marked, 0, $at) . substr($output, $prefix, $missing) . substr($marked, $at);
    }

    /**
     * Marks → editable spans or nothing.
     *
     * @param array<int, array{string, string, string, ?string}> $marked
     */
    public static function resolve(string $html, array $marked): string
    {
        $html = (string) preg_replace_callback('/([\x{E100}-\x{E1FF}])(.*?)\x{E0FF}/us', static function (array $m) use ($html, $marked): string {
            [$whole, $offset] = $m[0];
            $inner = $m[2][0];
            $i = mb_ord($m[1][0]) - self::FIRST;
            // another mark inside: a value was shortened, the pair is not reliable
            if (!isset($marked[$i]) || preg_match('/[\x{E000}-\x{E1FF}]/u', $inner) || self::inTag($html, $offset) || self::inRaw($html, $offset)) {
                return self::strip($whole);
            }
            [$prop, $value, $mode, $profile] = $marked[$i];
            $attr = ' data-edit="' . escape($prop) . '"';

            // TipTap: the output differs from the stored value (links, Markdown), it only has to be complete HTML
            if ('rich' === $mode) {
                if (!self::balanced($inner)) {
                    return self::strip($whole);
                }

                return '<div' . $attr . ' data-edit-mode="rich" data-edit-profile="' . escape((string) $profile) . '" data-edit-value="' . escape($value) . '">' . $inner . '</div>';
            }

            // multi-line: line breaks of nl2br() are allowed, any other markup means the module changed the value
            // (the core's textarea stores line breaks as CRLF)
            $lines = 'lines' === $mode;
            $text = str_replace("\r\n", "\n", $lines ? (string) preg_replace('~<br\s*/?>(\r?\n)?~i', "\n", $inner) : $inner);
            if (str_contains($text, '<') || html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8') !== str_replace("\r\n", "\n", $value)) {
                return self::strip($whole);
            }
            if ($lines) {
                // the line break of nl2br() after <br> would count as a second line in the editable element
                $inner = (string) preg_replace('~(<br\s*/?>)\r?\n~i', '$1', $inner);
            }

            return '<span' . $attr . ($lines ? ' data-edit-mode="lines"' : '') . '>' . $inner . '</span>';
        }, $html, flags: PREG_OFFSET_CAPTURE);

        return self::strip($html);
    }

    /**
     * API "save" of an ordinary module: the changed text fields, converted and checked like the backend form.
     *
     * @param array<array-key, mixed> $patch property → value
     */
    public static function save(ArticleSlice $slice, array $patch): void
    {
        $class = Module::getClass($slice->moduleKey) ?? throw new ApiError(I18n::rawMsg('fluid_error_block_not_found'), 404);
        $props = self::props($class);
        $module = Module::of($slice);
        $schema = FormSchema::of($class);

        $raw = [];
        foreach ($schema->fields as $prop => $definition) {
            $raw[$prop] = $definition->field->toRaw($definition->getValue($module));
        }
        foreach ($patch as $prop => $value) {
            if (!in_array($prop, $props, true) || !is_string($value)) {
                throw new ApiError(I18n::rawMsg('fluid_moduleform_invalid'), 400);
            }
            $raw[$prop] = $value;
        }

        $form = new Form($module, name: 'fluid_module', csrf: false);
        if (!$form->submit($raw)) {
            $messages = [];
            foreach ($form->getFieldErrors() as $prop => $error) {
                $messages[] = I18n::rawMsg('fluid_moduleform_field_error', ModuleForm::text($schema->fields[$prop]->field->label), ModuleForm::text($error));
            }
            throw new ApiError(implode(' ', $messages) ?: I18n::rawMsg('fluid_moduleform_invalid'));
        }
        $error = $module->validate();
        if (null !== $error) {
            throw new ApiError(ModuleForm::text($error));
        }
        $module->beforeSave();
        // afterSave() on a fresh instance of the saved slice (as in the backend)
        Module::of(ContentHandler::editSlice($slice->id, $schema->encode($module)))->afterSave();
    }

    /** Every element opened in the HTML is closed in it, and nothing else is closed (void elements aside) */
    private static function balanced(string $html): bool
    {
        preg_match_all('~<(/?)([a-z][a-z0-9-]*)\b[^>]*>~i', $html, $tags, PREG_SET_ORDER);
        $open = [];
        foreach ($tags as [$tag, $close, $name]) {
            $name = strtolower($name);
            if (in_array($name, self::VOID, true) || str_ends_with($tag, '/>')) {
                continue;
            }
            if ('' === $close) {
                $open[] = $name;
            } elseif (array_pop($open) !== $name) {
                return false;
            }
        }

        return !$open;
    }

    /** Inside a tag, i.e. in an attribute value? */
    private static function inTag(string $html, int $offset): bool
    {
        $before = substr($html, 0, $offset);
        $lt = strrpos($before, '<');
        $gt = strrpos($before, '>');

        return false !== $lt && (false === $gt || $lt > $gt);
    }

    /** Inside an element whose content is no editable text? */
    private static function inRaw(string $html, int $offset): bool
    {
        if (!preg_match_all('~<(/?)(' . self::RAW . ')\b~i', substr($html, 0, $offset), $tags, PREG_SET_ORDER)) {
            return false;
        }
        $last = $tags[count($tags) - 1];

        return '' === $last[1];
    }

    /** Removes the marks, also JSON-escaped (`\ue100`) and URL-encoded (`%EE%84%80`) ones */
    private static function strip(string $html): string
    {
        $html = (string) preg_replace('/[\x{E0FF}-\x{E1FF}]/u', '', $html);
        if (str_contains($html, '\u') || str_contains($html, '\U')) {
            $html = (string) preg_replace('/\\\\u(?:e0ff|e1[0-9a-f]{2})/i', '', $html);
        }
        if (str_contains($html, '%')) {
            $html = (string) preg_replace('/%EE%(?:83%BF|8[4-7]%[89AB][0-9A-F])/i', '', $html);
        }

        return $html;
    }
}
