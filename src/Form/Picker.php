<?php

namespace Klxm\Fluid\Form;

use Klxm\Fluid\Editing;
use Klxm\Fluid\Extension\Dialogs;
use Redaxo\Core\Core;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Language\Language;
use Redaxo\Core\MediaManager\MediaManager;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\Translation\I18n;

use function in_array;
use function Redaxo\Core\View\escape;

/**
 * Selection of media (images, files) and articles – in the backend and in the website editor, without popup windows.
 * In the backend assets/form.js opens the core's media pool or linkmap as an overlay (rex.pick), on the website its own
 * selection in the editor (Media\Library, Links).
 *
 * Link fields store `redaxo://ID` (article) or an address (https://…, mailto:, tel:, #anchor).
 *
 * @internal
 */
final class Picker
{
    public const array IMAGE_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'];
    public const array VIDEO_TYPES = ['mp4', 'm4v', 'mov', 'webm', 'mkv', 'ogv', 'avi'];

    /** @param list<string>|null $types erlaubte Endungen (Feldoption `types`, z. B. ['vtt', 'srt']) */
    public static function media(string $id, string $name, string $value, bool $images, bool $backend, ?array $types = null): string
    {
        $types ??= $images ? self::IMAGE_TYPES : null;
        $preview = MediaManager::getUrl('rex_media_small', '__FILE__');
        $media = '' !== $value ? Media::get($value) : null;
        $thumb = $media && in_array(strtolower($media->getExtension()), self::IMAGE_TYPES, true) ? '<img src="' . escape(self::thumb($media->fileName)) . '" alt="">' : '';
        // Dialogs of other addons (#[AsFluidDialog]): image editor for image fields, video editor for fields that take videos
        $target = $images ? 'image' : (null === $types || [] !== array_intersect($types, self::VIDEO_TYPES) ? 'video' : null);
        $dialogs = null !== $target ? Dialogs::forUser(Core::isBackend() ? Core::getUser() : Editing::user(), $target) : [];

        return '<div class="blocks-pick blocks-pick--media" data-blocks-pick="media" data-types="' . escape(implode(',', $types ?? [])) . '" data-preview="' . escape($preview) . '"'
            . ([] !== $dialogs ? ' data-dialogs="' . escape((string) json_encode($dialogs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"' : '') . '>'
            . '<div class="blocks-pick__row">'
            . '<span class="blocks-pick__thumb" data-blocks-pick-thumb' . ('' === $thumb ? ' hidden' : '') . '>' . $thumb . '</span>'
            . self::group($backend, '<input class="rex-input" type="text" id="' . escape($id) . '" name="' . escape($name) . '" value="' . escape($value) . '" placeholder="' . I18n::msg('fluid_picker_media_placeholder') . '">', I18n::rawMsg('fluid_picker_media_title'), 'rex-icon-open-mediapool', I18n::rawMsg('fluid_picker_media_btn'), $dialogs)
            . '</div></div>';
    }

    /**
     * Link field with the switch „Page | Address“ (assets/form.js): page = selection of the website (linkmap in the
     * backend, FrontendPicker on the website), address = free input (/path, https://…, mailto:, tel:, #anchor). One
     * value under `$name`: `redaxo://ID` or the address; the position follows from the value. Without JavaScript only
     * the free input shows.
     */
    public static function link(string $id, string $name, string $value, bool $backend): string
    {
        $art = preg_match('~^redaxo://(\d+)~', $value, $m) ? Article::get((int) $m[1]) : null;
        $category = $art->categoryId ?? Category::getCurrent()->id ?? 0;
        $mode = '' === $value || 1 === preg_match('~^redaxo://\d+$~', $value) ? 'page' : 'url';
        $hidden = ' hidden' . ($backend ? ' class="rex-u-hidden"' : '');
        $switch = static fn (string $key, string $label): string => '<button type="button" class="' . ($backend ? 'rex-button' : 'blocks-seg__btn') . '" data-blocks-pick-mode="' . $key . '" aria-pressed="' . ($key === $mode ? 'true' : 'false') . '">' . $label . '</button>';
        // shown in „Page“ instead of the free input: name of the page (no name attribute, nothing is submitted)
        $label = '<input class="rex-input" type="text" readonly tabindex="-1" data-blocks-pick-label value="' . escape($art ? $art->name . ' [' . $art->id . ']' : '') . '" placeholder="' . I18n::msg('fluid_picker_link_none') . '" aria-label="' . I18n::msg('fluid_picker_link_page') . '"' . $hidden . '>';

        return '<div class="blocks-pick blocks-pick--link" data-blocks-pick="link" data-mode="' . $mode . '" data-category="' . $category . '" data-language="' . Language::getCurrentId() . '">'
            . '<div class="blocks-pick__modes" data-blocks-pick-modes' . $hidden . '><span class="' . ($backend ? 'rex-button-group" data-size="sm' : 'blocks-seg') . '" role="group" aria-label="' . I18n::msg('fluid_picker_link_kind') . '">'
            . $switch('page', I18n::msg('fluid_picker_link_page')) . $switch('url', I18n::msg('fluid_picker_link_address')) . '</span></div>'
            . '<div class="blocks-pick__row">'
            . self::group($backend, $label . '<input class="rex-input" type="text" id="' . escape($id) . '" name="' . escape($name) . '" value="' . escape($value) . '" placeholder="' . I18n::msg('fluid_picker_link_placeholder') . '" spellcheck="false">', I18n::rawMsg('fluid_picker_link_title'), 'rex-icon-open-linkmap', I18n::rawMsg('fluid_picker_link_btn'))
            . '</div>'
            . '<span class="blocks-pick__name" data-blocks-pick-name>' . escape($art ? $art->name . ' [' . $art->id . ']' : '') . '</span>'
            . '</div>';
    }

    /** Preview image – as it appears on the website if a dialog offers that (e.g. image editor: edited version) */
    public static function thumb(string $file): string
    {
        return Dialogs::thumb($file, 320) ?? MediaManager::getUrl('rex_media_small', $file);
    }

    /**
     * Input field with buttons – in the backend with the classes of the core widgets (rex-input-group), plain on the
     * website. Actions of dialogs (data-fluid-dialog/-action) come after „choose“; form.js runs them.
     *
     * @param list<array{key: string, targets: list<string>, config: array<string, mixed>}> $dialogs
     */
    private static function group(bool $backend, string $input, string $title, string $icon, string $label, array $dialogs = []): string
    {
        $actions = [];
        foreach ($dialogs as $d) {
            foreach ($d['config']['actions'] as $a) {
                if (null === ($a['needs'] ?? null)) {   // fields have no fixed format – actions that need one stay on the page
                    $actions[] = ['dialog' => $d['key'], 'target' => $d['targets'][0] ?? '', 'key' => (string) $a['key'], 'label' => (string) $a['label'],
                        'hint' => (string) ($a['hint'] ?? $a['label']), 'icon' => (string) ($a['icon'] ?? 'fa-solid fa-pen')];
                }
            }
        }
        $attr = static fn (array $a): string => 'data-fluid-dialog="' . escape($a['dialog']) . '" data-fluid-action="' . escape($a['key']) . '" data-fluid-target="' . escape($a['target']) . '"';
        if ($backend) {
            $btn = static fn (string $attr, string $title, string $icon): string => '<button type="button" class="rex-button" data-variant="field" ' . $attr
                . ' title="' . escape($title) . '" aria-label="' . escape($title) . '"><i class="rex-icon ' . $icon . '" aria-hidden="true"></i></button>';

            return '<div class="blocks-pick__field"><div class="rex-input-group">' . $input . '<span class="rex-input-group-actions">'
                . $btn('data-blocks-pick-open', $title, $icon)
                . implode('', array_map(static fn (array $a) => $btn($attr($a), $a['hint'], $a['icon']), $actions))
                . $btn('data-blocks-pick-clear', I18n::rawMsg('fluid_form_remove'), 'rex-icon-delete-media')
                . '</span></div></div>';
        }

        return $input . '<span class="blocks-pick__btns">'
            . '<button type="button" class="blocks-btn" data-blocks-pick-open title="' . escape($title) . '">' . escape($label) . '</button>'
            . implode('', array_map(static fn (array $a) => '<button type="button" class="blocks-btn" ' . $attr($a) . ' title="' . escape($a['hint']) . '">' . escape($a['label']) . '</button>', $actions))
            . '<button type="button" class="blocks-btn" data-blocks-pick-clear title="' . I18n::msg('fluid_form_remove') . '" aria-label="' . I18n::msg('fluid_form_remove') . '">✕</button>'
            . '</span>';
    }
}
