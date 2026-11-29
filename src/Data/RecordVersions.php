<?php

namespace Klxm\Fluid\Data;

use Klxm\Fluid\Editing;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Exception\SqlException;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Yakamara\YForm\Data\Record;
use Yakamara\YForm\Table\Table;

use function array_key_exists;
use function count;
use function is_array;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

// Only with YForm (fluid also runs without it)
if (!class_exists(Table::class)) {
    return;
}

/**
 * Versions of records – for every YForm table with a field „Fluid-Blöcke“ or „Status“ (content edited on the website):
 * every save keeps the stored state of the record (columns as in the database; YForm event YFORM_RECORD_SAVED). Saves by the same person within MERGE seconds become one state (typing, several blocks). The last KEEP
 * states per post are kept. Restore writes a state back via YForm's record API (validation, hooks) – that save is a
 * new state itself, so nothing is lost. On the website: „Versionen“ in the detail view (API record, op versions/restore).
 */
final class RecordVersions
{
    public const string TABLE = 'rex_fluid_record_version';
    public const int KEEP = 40;
    private const int MERGE = 120;
    /** Columns that are not content */
    private const array SKIP = ['id'];

    public static function boot(): void
    {
        // first change of an older record: keep the state before it as the original (nothing is lost)
        Extension::register('YFORM_RECORD_SAVE', static function (ExtensionPoint $ep): void {
            $t = $ep->getParam('table');
            $r = $ep->subject;
            if ($t instanceof Table && $r instanceof Record && null !== $r->id && self::applies($t) && [] === self::list($t, (int) $r->id)) {
                self::snapshot($t, (int) $r->id);
            }
        });
        Extension::register('YFORM_RECORD_SAVED', static function (ExtensionPoint $ep): void {
            $t = $ep->getParam('table');
            $r = $ep->subject;
            if ($t instanceof Table && $r instanceof Record && self::applies($t)) {
                self::snapshot($t, (int) $r->id);
            }
        });
    }

    /** Tables with versions: those with a field „Fluid-Blöcke“ or „Status“ */
    public static function applies(Table $t): bool
    {
        foreach ($t->getFields() as $f) {
            if ($f instanceof FluidBlocks || $f instanceof FluidStatus) {
                return true;
            }
        }

        return false;
    }

    /** Keep the current state of a record */
    public static function snapshot(Table $t, int $id): void
    {
        try {
            $row = Sql::factory()->getArray('SELECT * FROM ' . Sql::factory()->escapeIdentifier($t->definition->name) . ' WHERE id = ?', [$id])[0] ?? null;
            if (null === $row) {
                return;
            }
            $data = json_encode(array_diff_key($row, array_flip(self::SKIP)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $user = Editing::user() ?? Core::getUser();
            $login = null !== $user ? $user->login : '';
            $sql = Sql::factory();
            $last = $sql->getArray('SELECT id, data, user, created FROM ' . self::TABLE . ' WHERE table_name = ? AND record_id = ? ORDER BY id DESC LIMIT 1', [$t->definition->name, $id])[0] ?? null;
            if (null !== $last && $last['data'] === $data) {
                return;   // nothing changed
            }
            $now = date('Y-m-d H:i:s');
            $merge = null !== $last && $last['user'] === $login && time() - (int) strtotime((string) $last['created']) < self::MERGE
                && count(self::list($t, $id)) > 1;   // the first state stays (original)
            $s = Sql::factory()->setTable(self::TABLE)->setValue('data', $data)->setValue('created', $now)->setValue('user', $login);
            if ($merge) {
                $s->setWhere(['id' => $last['id']])->update();
            } else {
                $s->setValue('table_name', $t->definition->name)->setValue('record_id', $id)->insert();
                $ids = array_column($sql->getArray('SELECT id FROM ' . self::TABLE . ' WHERE table_name = ? AND record_id = ? ORDER BY id DESC LIMIT 1000 OFFSET ' . self::KEEP, [$t->definition->name, $id]), 'id');
                if ($ids) {
                    $sql->setQuery('DELETE FROM ' . self::TABLE . ' WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')');
                }
            }
        } catch (SqlException) {
            // version table not created yet (before `migrate`) – saving the post itself must not fail
        }
    }

    /**
     * States of a post, newest first.
     *
     * @return list<array{id: int, created: string, user: string, title: string}>
     */
    public static function list(Table $t, int $id): array
    {
        try {
            $rows = Sql::factory()->getArray('SELECT id, created, user, data FROM ' . self::TABLE . ' WHERE table_name = ? AND record_id = ? ORDER BY id DESC', [$t->definition->name, $id]);
        } catch (SqlException) {
            return [];
        }

        return array_map(static function (array $r): array {
            $d = json_decode((string) $r['data'], true);

            return ['id' => (int) $r['id'], 'created' => (string) $r['created'], 'user' => (string) $r['user'], 'title' => is_array($d) ? (string) ($d['title'] ?? '') : ''];
        }, $rows);
    }

    /** Write a state back into the record (via YForm: validation and hooks apply) */
    public static function restore(Table $t, int $id, int $version): bool
    {
        $row = Sql::factory()->getArray('SELECT data FROM ' . self::TABLE . ' WHERE id = ? AND table_name = ? AND record_id = ?', [$version, $t->definition->name, $id])[0] ?? null;
        $record = $t::query()->where('id', $id)->first();
        $data = null !== $row ? json_decode((string) $row['data'], true) : null;
        if (null === $record || !is_array($data)) {
            return false;
        }
        foreach ($t->storedFields() as $name => $field) {
            if (array_key_exists($name, $data)) {
                $record->set($name, $field->fromDb($data[$name]));
            }
        }
        $record->save();

        return true;
    }
}
