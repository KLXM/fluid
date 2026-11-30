<?php

namespace Klxm\Fluid;

use InvalidArgumentException;
use Klxm\Fluid\Form\FieldForm;
use Klxm\Fluid\Form\Picker;
use Klxm\Fluid\Maps\Maps;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Language\LanguageHandler;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;
use Throwable;

use function count;
use function in_array;
use function Redaxo\Core\View\escape;

/**
 * Sidebar „Website“ on the website: tabs of the website settings (Settings::schema) and languages, admins only.
 * Domains and redirects: yrewrite in the backend. Each action responds with the tab's HTML – the editor only replaces the content of the sidebar.
 *
 * @internal
 */
final class SiteAdmin
{
    /** @return array<string, string> tabs: key => label */
    public static function tabs(?User $user = null): array
    {
        $tabs = [];
        if (null === $user || $user->admin) {
            foreach (Settings::schema() as $k => $g) {
                $tabs[$k] = $g['label'];
            }
            $tabs += ['languages' => I18n::rawMsg('fluid_site_tab_languages')];
        }

        return $tabs;
    }

    public static function handle(string $action, User $user): array
    {
        if (!$user->admin) {
            throw new ApiError(I18n::rawMsg('fluid_error_no_permission'));
        }
        $tab = Request::post('tab', 'string', 'base');
        $msg = '';
        switch ($action) {
            case 'site_save':
                Settings::save($tab, (array) Request::post('site', 'array', []), Request::post('lang', 'int', 0) ?: null);
                $msg = I18n::rawMsg('fluid_site_saved');
                break;
            case 'language_save':
                $msg = self::languageSave();
                $tab = 'languages';
                break;
            case 'geocode':
                return ['results' => Maps::geocode(Request::post('q', 'string', ''))];
        }

        return ['html' => self::render($tab, Request::post('lang', 'int', 0) ?: Language::getStartId()), 'tab' => $tab, 'tabs' => self::tabs($user), 'message' => $msg, 'reload' => in_array($action, ['site_save', 'language_save'], true)];
    }

    public static function render(string $tab, int $lang = 0): string
    {
        $lang = $lang && Language::exists($lang) ? $lang : Language::getStartId();
        return match ($tab) {
            'languages' => self::languages(),
            default => isset(Settings::schema()[$tab]) ? self::settingsForm($tab, $lang) : '',
        };
    }

    /** Tab of the website settings; from two languages with a language switch for the translatable fields */
    private static function settingsForm(string $tab, int $lang): string
    {
        $fields = Settings::schema()[$tab]['fields'];
        $values = Settings::all();
        $switch = '';
        $translatable = Settings::translatable($tab);
        if (count(Language::getAll()) > 1 && $translatable) {
            $switch = '<nav class="site-lang" aria-label="' . I18n::msg('fluid_site_lang_switch') . '">' . implode('', array_map(static fn (Language $l) => '<button type="button" data-site-lang="' . $l->id . '"'
                . ($l->id === $lang ? ' aria-current="true"' : '') . '>' . escape($l->name) . '</button>', Language::getAll())) . '</nav>';
            if ($lang !== Language::getStartId()) {
                // translatable fields only; text of the start language as placeholder
                $fields = array_map(static fn (array $f) => ['placeholder' => (string) ($values[$f['name']] ?? ''), 'help' => I18n::rawMsg('fluid_site_lang_empty_help')] + $f, $translatable);
                $values = Settings::translations($lang);
                $switch .= '<p class="site-intro">' . I18n::msg('fluid_site_lang_intro', Language::get($lang)->name ?? '') . '</p>';
            }
        }

        return $switch . '<form data-site-form="site_save" data-tab="' . escape($tab) . '"><input type="hidden" name="lang" value="' . $lang . '">'
            . FieldForm::standalone($fields, $values, 'site')
            . '<div class="site-actions"><button type="submit" class="btn btn--primary">' . I18n::msg('fluid_site_save') . '</button></div></form>';
    }

    // ------------------------------------------------------------------ Languages (core LanguageHandler)

    private static function languages(): string
    {
        $row = static function (?Language $l): string {
            $id = $l->id ?? 0;

            return '<form class="site-card" data-site-form="language_save" data-tab="languages"><input type="hidden" name="id" value="' . $id . '">'
                . '<div class="blocks-form__grid">'
                . '<div class="blocks-form__field is-half"><label class="control-label">' . I18n::msg('fluid_site_lang_code') . '</label><input class="form-control" name="code" value="' . escape($l->code ?? '') . '" placeholder="fr" required maxlength="10" pattern="[a-z]{2}(-[A-Za-z]{2})?"></div>'
                . '<div class="blocks-form__field is-half"><label class="control-label">' . I18n::msg('fluid_site_name') . '</label><input class="form-control" name="name" value="' . escape($l->name ?? '') . '" placeholder="Français" required maxlength="100"></div>'
                . '<div class="blocks-form__field"><label class="blocks-form__check"><input type="checkbox" name="online" value="1"' . ($l?->isOnline() ? ' checked' : '') . '> ' . I18n::msg('fluid_page_online') . '</label></div>'
                . '</div><div class="site-actions"><button type="submit" class="btn btn--primary">' . ($id ? I18n::msg('fluid_site_save') : I18n::msg('fluid_site_lang_add')) . '</button></div></form>';
        };
        $h = '<p class="site-intro">' . I18n::msg('fluid_site_lang_help') . '</p>';
        foreach (Language::getAll() as $l) {
            $h .= $row($l);
        }

        return $h . '<h3 class="site-h">' . I18n::msg('fluid_site_lang_new') . '</h3>' . $row(null);
    }

    private static function languageSave(): string
    {
        $id = Request::post('id', 'int', 0);
        $code = strtolower(trim(Request::post('code', 'string', '')));
        $name = trim(Request::post('name', 'string', ''));
        if (!preg_match('~^[a-z]{2}(-[a-z]{2})?$~', $code) || '' === $name) {
            throw new ApiError(I18n::rawMsg('fluid_site_lang_invalid'));
        }
        foreach (Language::getAll() as $l) {
            if ($l->code === $code && $l->id !== $id) {
                throw new ApiError(I18n::rawMsg('fluid_site_lang_exists', $code));
            }
        }
        $online = Request::post('online', 'bool', false);
        if ($id) {
            Language::get($id) ?? throw new ApiError(I18n::rawMsg('fluid_site_lang_not_found'));
            if (!$online && $id === Language::getStartId()) {
                throw new ApiError(I18n::rawMsg('fluid_site_lang_start_online'));
            }
            LanguageHandler::edit($id, ['code' => $code, 'name' => $name, 'status' => $online]);
        } else {
            LanguageHandler::add(['code' => $code, 'name' => $name, 'status' => $online]);
        }

        return $id ? I18n::rawMsg('fluid_site_lang_saved') : I18n::rawMsg('fluid_site_lang_added', $name);
    }
}
