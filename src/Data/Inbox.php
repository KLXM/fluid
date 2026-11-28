<?php

namespace Klxm\Fluid\Data;

use Klxm\Fluid\ApiError;
use Klxm\Fluid\BlockModule;
use Klxm\Fluid\Extension\AsFluidApi;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;
use Yakamara\YForm\Field\CreatedAt;
use Yakamara\YForm\Field\Email;
use Yakamara\YForm\Permission\Access;
use Yakamara\YForm\Table\Table;

use function sprintf;

/**
 * Inquiry inbox (model from KLXM Studio – inquiries): entries of the tables the website forms save
 * into (blocks „Formular“/„Kontakt“ → #[AsForm] class → action SaveRecord). Status new/done in rex_fluid_inbox –
 * the YForm tables stay unchanged. Visible only with permission „Tabellen ansehen“, deleting with „bearbeiten“ (YForm).
 *
 * @internal
 */
final class Inbox
{
    public const string TABLE = 'rex_fluid_inbox';

    /** @return list<Table> */
    public static function tables(User $user): array
    {
        if (!YFormBridge::available()) {
            return [];
        }
        $names = [];
        foreach (Sql::factory()->getArray('SELECT data FROM rex_article_slice WHERE module IN ("fluid.form", "fluid.contact")') as $r) {
            $d = BlockModule::stored($r['data'])['values'];
            $form = YFormBridge::formDefinition((string) ($d['form'] ?? ''));
            foreach ($form ? YFormBridge::formTables($form) : [] as $t) {
                $names[$t] = true;
            }
            // custom form (BuiltForm): saves into „Formular-Eingänge“ or the selected table
            if (!$form && [] !== (array) ($d['fields'] ?? []) && 'mail' !== ($d['mode'] ?? 'save_mail')) {
                $names[trim((string) ($d['target'] ?? '')) ?: 'rex_fluid_form_entry'] = true;
            }
        }
        $out = [];
        foreach (array_keys($names) as $n) {
            if (($t = YFormBridge::table($n)) && Access::canView($t, $user)) {
                $out[] = $t;
            }
        }

        return $out;
    }

    public static function countNew(User $user): int
    {
        $n = 0;
        foreach (self::tables($user) as $t) {
            $n += (int) Sql::factory()->getArray('SELECT COUNT(*) AS n FROM ' . Sql::factory()->escapeIdentifier($t->definition->name) . ' d
                LEFT JOIN ' . self::TABLE . ' s ON s.table_name = ? AND s.dataset_id = d.id WHERE COALESCE(s.state, "new") = "new"', [$t->definition->name])[0]['n'];
        }

        return $n;
    }

    /** @return list<array<string, mixed>> newest first (at most 100 per table) */
    public static function list(User $user, string $filter = 'new'): array
    {
        $out = [];
        foreach (self::tables($user) as $t) {
            $name = $t->definition->name;
            $states = [];
            foreach (Sql::factory()->getArray('SELECT dataset_id, state FROM ' . self::TABLE . ' WHERE table_name = ?', [$name]) as $s) {
                $states[(int) $s['dataset_id']] = (string) $s['state'];
            }
            $fields = YFormBridge::detailFields($t);
            $stamp = null;
            $email = null;
            foreach ($t->getFields() as $f) {
                $stamp ??= $f instanceof CreatedAt ? $f : null;
                $email ??= $f instanceof Email ? $f : null;
            }
            foreach ($t::query()->orderBy('id', 'DESC')->limit(100)->find() as $rec) {
                $state = $states[$rec->id] ?? 'new';
                if ('all' !== $filter && $state !== $filter) {
                    continue;
                }
                $values = [];
                foreach ($fields as $f) {
                    if ('' !== ($v = YFormBridge::text($rec, $f))) {
                        $values[] = ['label' => $f->translatedLabel(), 'value' => $v];
                    }
                }
                $out[] = [
                    'table' => $name, 'tableLabel' => $t->label(), 'id' => $rec->id, 'state' => $state,
                    'when' => $stamp ? ($rec->get($stamp->name)?->format('Y-m-d H:i:s') ?? '') : '',
                    'email' => $email ? YFormBridge::text($rec, $email) : '',
                    'title' => $values[0]['value'] ?? ('#' . $rec->id), 'values' => $values,
                    'edit' => YFormBridge::editUrl($t, $rec->id), 'canDelete' => Access::canEdit($t, $user),
                ];
            }
        }
        usort($out, static fn ($a, $b) => strcmp($b['when'] ?: sprintf('%012d', $b['id']), $a['when'] ?: sprintf('%012d', $a['id'])));

        return $out;
    }

    public static function setState(User $user, string $table, int $id, string $state): void
    {
        self::guard($user, $table, false);
        Sql::factory()->setQuery('REPLACE INTO ' . self::TABLE . ' (table_name, dataset_id, state, updated, user) VALUES (?, ?, ?, NOW(), ?)',
            [$table, $id, 'done' === $state ? 'done' : 'new', $user->login]);
    }

    public static function delete(User $user, string $table, int $id): void
    {
        $t = self::guard($user, $table, true);
        $t::find($id)?->delete();
        Sql::factory()->setQuery('DELETE FROM ' . self::TABLE . ' WHERE table_name = ? AND dataset_id = ?', [$table, $id]);
    }

    private static function guard(User $user, string $table, bool $edit): Table
    {
        foreach (self::tables($user) as $t) {
            if ($t->definition->name === $table && (!$edit || Access::canEdit($t, $user))) {
                return $t;
            }
        }
        throw new ApiError(I18n::rawMsg('fluid_data_inbox_perm'));
    }

    // ------------------------------------------------------------------ editor API (#[AsFluidApi])

    #[AsFluidApi('inbox')]
    public static function apiList(Article $article, User $user): array
    {
        return ['items' => self::list($user, Request::post('filter', 'string', 'new')), 'new' => self::countNew($user)];
    }

    #[AsFluidApi('inbox_state')]
    public static function apiState(Article $article, User $user): array
    {
        self::setState($user, Request::post('table', 'string', ''), Request::post('id', 'int', 0), Request::post('state', 'string', 'done'));

        return self::apiList($article, $user);
    }

    #[AsFluidApi('inbox_delete')]
    public static function apiDelete(Article $article, User $user): array
    {
        self::delete($user, Request::post('table', 'string', ''), Request::post('id', 'int', 0));

        return self::apiList($article, $user) + ['message' => I18n::rawMsg('fluid_api_inbox_deleted')];
    }
}
