<?php

namespace Klxm\Fluid\Data;

use Klxm\Fluid\Address;
use IntlDateFormatter;
use Klxm\Fluid\ApiError;
use Klxm\Fluid\Editing;
use Klxm\Fluid\Extension\AsFluidApi;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;
use Yakamara\YForm\Data\Record;
use Yakamara\YForm\Field\Text;
use Yakamara\YForm\Table\Table;
use Yakamara\YForm\Validation\ValidationException;

use function array_slice;
use function count;
use function implode;
use function Redaxo\Core\View\escape;

// Only with YForm (fluid also runs without it)
if (!class_exists(Table::class)) {
    return;
}

/**
 * Records on the website, for any YForm table: create („+ Neuer Eintrag“), switch the status (field „Status“), show and
 * restore versions (Data\RecordVersions). Permission: like editing the record's blocks (YForm „Tabelle bearbeiten“),
 * never for guests. bar() renders the editor's bar for a detail view (status, scheduled date, versions).
 */
final class RecordApi
{
    /**
     * Editor API „record“: op = create | status | restore.
     *
     * @return array<string, mixed>
     */
    #[AsFluidApi('record')]
    public static function api(Article $article, User $user): array
    {
        $table = YFormBridge::table(Request::post('table', 'string', '')) ?? throw new ApiError(I18n::rawMsg('fluid_data_table_not_found'));
        if (Editing::isGuest() || !RecordBlocks::canEdit($user, $table)) {
            throw new ApiError(I18n::rawMsg('fluid_error_yform_table_perm'), 403);
        }
        $op = Request::post('op', 'string', '');
        if ('create' === $op) {
            $record = $table->newRecord();
            $field = Request::post('field', 'string', '');
            $f = '' !== $field && $table->hasField($field) ? $table->getField($field) : YFormBridge::field($table, '', [Text::class]);
            $name = trim(Request::post('name', 'string', ''));
            if (null !== $f && '' !== $name) {
                $record->set($f->name, mb_substr($name, 0, 191));
            }
            foreach ($table->getFields() as $lf) {
                if ($lf instanceof FluidLanguage && Language::count() > 1) {
                    $record->set($lf->name, Language::get($article->languageId)?->code ?? '');   // new entry in the page's language
                }
            }
            self::save($record);

            return ['url' => self::detailUrl($article, $table, $record, null !== $f ? (string) $record->get($f->name) : ''), 'message' => I18n::rawMsg('fluid_record_created')];
        }
        $record = $table::query()->where('id', Request::post('id', 'int', 0))->first() ?? throw new ApiError(I18n::rawMsg('fluid_error_entry_not_found'));
        if ('status' === $op) {
            $f = FluidStatus::of($table) ?? throw new ApiError(I18n::rawMsg('fluid_data_field_not_found'));
            $record->set($f->name, FluidStatus::ONLINE === Request::post('value', 'string', '') ? FluidStatus::ONLINE : FluidStatus::DRAFT);
            self::save($record);

            return ['refresh' => true];
        }
        if ('restore' === $op) {
            if (!RecordVersions::restore($table, (int) $record->id, Request::post('version', 'int', 0))) {
                throw new ApiError(I18n::rawMsg('fluid_record_version_missing'));
            }

            return ['refresh' => true];
        }
        throw new ApiError(I18n::rawMsg('fluid_record_unknown_op'));
    }

    private static function save(Record $record): void
    {
        try {
            $record->save();
        } catch (ValidationException $e) {
            throw new ApiError(implode(' ', $e->errors->all()) ?: I18n::rawMsg('fluid_data_value_invalid'));
        }
    }

    /** Detail view of a new entry: on this page if it shows the table with a detail view, otherwise the page itself */
    private static function detailUrl(Article $article, Table $table, Record $record, string $title): string
    {
        $cfg = Detail::config($article->id, $article->languageId);
        $page = Address::url($article->id, $article->languageId, [Editing::PARAM => 1]);   // stay in edit mode

        return $cfg && $cfg['table'] === $table->definition->name ? Detail::url($page, $title, (int) $record->id, $cfg) : $page;
    }

    // ------------------------------------------------------------------ Output

    /**
     * Bar of a record in the detail view (edit mode, with permission): status with switch, scheduled date, versions.
     * Empty for visitors and for tables without status field and versions.
     */
    public static function bar(Table $table, Record $record): string
    {
        if (!Editing::active() || !YFormBridge::canPreview($table)) {
            return '';
        }
        $name = escape($table->definition->name);
        $id = (int) $record->id;
        $html = '';
        if (null !== ($f = FluidStatus::of($table))) {
            $state = $f->state($record);
            $date = null !== $f->dateField ? $record->get($f->dateField) : null;
            $label = match ($state) {
                'draft' => I18n::msg('fluid_status_draft'),
                'scheduled' => I18n::msg('fluid_record_scheduled', $date instanceof \DateTimeInterface ? self::date($date) : ''),
                default => I18n::msg('fluid_status_online'),
            };
            $to = 'draft' === $state ? FluidStatus::ONLINE : FluidStatus::DRAFT;
            $html .= '<span class="frb-state frb-state--' . $state . '">' . $label . '</span>'
                . '<button type="button" class="btn btn--sm' . ('draft' === $state ? ' btn--primary' : '') . '" data-fluid-record-status="' . escape($to) . '" data-table="' . $name . '" data-id="' . $id . '">'
                . I18n::msg('draft' === $state ? 'fluid_record_publish' : 'fluid_record_unpublish') . '</button>';
        }
        $versions = RecordVersions::applies($table) ? RecordVersions::list($table, $id) : [];
        if (count($versions) > 1) {
            $items = '';
            foreach (array_slice($versions, 1) as $v) {
                $items .= '<li><span>' . escape(self::date(new \DateTimeImmutable($v['created']))) . ('' !== $v['user'] ? ' · ' . escape($v['user']) : '') . '</span>'
                    . ' <button type="button" class="btn btn--sm" data-fluid-record-restore="' . $v['id'] . '" data-table="' . $name . '" data-id="' . $id . '">' . I18n::msg('fluid_record_restore') . '</button></li>';
            }
            $html .= '<details class="frb-versions"><summary>' . I18n::msg('fluid_record_versions', count($versions) - 1) . '</summary><ol>' . $items . '</ol></details>';
        }

        return '' === $html ? '' : '<div class="fluid-record-bar">' . $html . '</div>';
    }

    private static function date(\DateTimeInterface $d): string
    {
        $f = new IntlDateFormatter(Language::getCurrent()->code ?? 'de', IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT);

        return (string) $f->format($d);
    }
}
