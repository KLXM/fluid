<?php

use Klxm\Fluid\Data\YFormBridge;
use Klxm\Fluid\RecordUrl\RecordUrls;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Form\Form;
use Redaxo\Core\Form\Widget\ArticleInput;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Section;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\Message;

use function Redaxo\Core\View\escape;

$csrf = CsrfToken::factory('fluid_addresses');
$schemas = RecordUrls::schemas();
$choices = RecordUrls::choices();
$code = RecordUrls::fromCode();
$tables = [];
foreach (YFormBridge::available() ? YFormBridge::tables() : [] as $name => $label) {
    $tables[(string) $name] = (string) $label;
}
// key of an entry: table, or table@page
$validKey = static fn (string $key): bool => 1 === preg_match('~^([a-z0-9_]+)(?:@(\d+))?$~i', $key, $m) && isset($tables[$m[1]]) && (!isset($m[2]) || null !== Article::get((int) $m[2]));

if ('remove' === Request::post('func', 'string', '')) {
    if (!$csrf->isValid()) {
        echo Message::error(I18n::msg('csrf_token_invalid'));
    } else {
        RecordUrls::removeChoice(Request::post('key', 'string', ''));
        $choices = RecordUrls::choices();
        echo Message::success(I18n::msg('fluid_url_removed'));
    }
}

$key = Request::get('key', 'string', '');
$page = Request::get('article', 'int', 0);
if ('' !== $key && $page > 0 && !str_contains($key, '@')) {
    $key .= '@' . $page;
}
$schemaKey = Request::get('schema', 'string', '') ?: (string) ($choices[$key]['schema'] ?? '');
if ('' !== $key && $validKey($key) && !isset($code[$key]) && isset($schemas[$schemaKey])) {
    $stored = ($choices[$key]['schema'] ?? '') === $schemaKey ? (array) $choices[$key]['options'] : [];
    $schema = RecordUrls::schema($schemaKey, $stored);
    $form = new Form($schema, name: 'fluid_url', title: Html::raw(I18n::msg('fluid_url_settings_title', $key, $schemas[$schemaKey]['label'])));
    if ($form->handleRequest()) {
        RecordUrls::saveChoice($key, $schemaKey, $schema);
        $choices = RecordUrls::choices();
        echo Message::success(I18n::msg('fluid_url_saved'));
    }
    echo $form->render();
}

$rows = '';
foreach ([...array_keys($code), ...array_keys(array_diff_key($choices, $code))] as $entry) {
    $entry = (string) $entry;
    if (isset($code[$entry])) {
        $rows .= '<tr><td><code>' . escape($entry) . '</code></td><td>' . escape($code[$entry]) . '</td><td>' . I18n::msg('fluid_url_from_code') . '</td><td></td></tr>';
        continue;
    }
    $c = $choices[$entry];
    $options = [];
    foreach ((array) $c['options'] as $n => $v) {
        $options[] = '<code>' . escape($n . ' = ' . (is_bool($v) ? ($v ? '1' : '0') : (string) $v)) . '</code>';
    }
    $rows .= '<tr><td><code>' . escape($entry) . '</code></td><td>' . escape($schemas[$c['schema']]['label'] ?? I18n::rawMsg('fluid_url_missing')) . '</td><td>' . implode('<br>', $options) . '</td>'
        . '<td><form method="post" action="' . Url::currentBackendPage() . '">' . $csrf->getHiddenField() . '<input type="hidden" name="func" value="remove"><input type="hidden" name="key" value="' . escape($entry) . '">'
        . (isset($schemas[$c['schema']]) ? '<a class="rex-button" data-size="sm" href="' . Url::currentBackendPage(['key' => $entry]) . '">' . I18n::msg('fluid_url_edit') . '</a> ' : '')
        . '<button class="rex-button" data-size="sm" type="submit">' . I18n::msg('fluid_url_remove') . '</button></form></td></tr>';
}
$list = '<p>' . I18n::msg('fluid_url_intro') . '</p>';
if ('' !== $rows) {
    $list .= '<table class="rex-table"><thead><tr><th>' . I18n::msg('fluid_url_table') . '</th><th>' . I18n::msg('fluid_url_schema') . '</th><th>' . I18n::msg('fluid_url_settings') . '</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table>';
}
echo new Section(title: I18n::rawMsg('fluid_backend_page_addresses'), body: Html::raw($list))->render();

if ([] === $tables) {
    echo Message::info(I18n::msg('fluid_url_none'));

    return;
}
$tableOptions = $schemaOptions = '';
foreach ($tables as $name => $label) {
    $tableOptions .= '<option value="' . escape($name) . '">' . escape($label) . '</option>';
}
foreach ($schemas as $k => $s) {
    $schemaOptions .= '<option value="' . escape($k) . '">' . escape($s['label']) . '</option>';
}
$new = '<form method="get" action="' . Url::backendController() . '"><input type="hidden" name="page" value="fluid/addresses"><table class="rex-table"><tbody>'
    . '<tr><th><label for="fluid-url-table">' . I18n::msg('fluid_url_table') . '</label></th><td><select class="rex-input" id="fluid-url-table" name="key">' . $tableOptions . '</select></td></tr>'
    . '<tr><th><label for="fluid-url-page">' . I18n::msg('fluid_url_page') . '</label></th><td>' . new ArticleInput('article', 'fluid-url-page')->render() . '</td></tr>'
    . '<tr><th><label for="fluid-url-schema">' . I18n::msg('fluid_url_schema') . '</label></th><td><select class="rex-input" id="fluid-url-schema" name="schema">' . $schemaOptions . '</select></td></tr>'
    . '</tbody></table><p><button class="rex-button" data-variant="primary" type="submit">' . I18n::msg('fluid_url_choose') . '</button></p></form>';
echo new Section(title: I18n::rawMsg('fluid_url_new'), body: Html::raw($new))->render();
