<?php

namespace Klxm\Fluid;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleCache;
use Redaxo\Core\Content\ArticleSlice;
use Redaxo\Core\Content\ArticleSliceReference;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Database\Table;
use Redaxo\Core\Http\Session;
use Redaxo\Core\Translation\I18n;
use Throwable;

use function array_key_exists;
use function array_keys;
use function array_map;
use function array_pop;
use function array_slice;
use function count;
use function date;
use function in_array;
use function is_array;
use function time;

/**
 * Undo and redo of the actions on blocks (add, delete, move, layout, status, paste, saving fields) per person and page.
 *
 * Before and after each action the slices of the edited revision are read; only the slices that changed are kept (whole
 * rows, IDs included), in the session of the person. Undo writes the rows from before back: deleted slices return with
 * their ID, added ones disappear. Redo does the opposite.
 *
 * Safe with several people on a page: a step is only undone if its slices still look exactly like after the step.
 * Otherwise (someone else changed them, or a way past fluid did) the history of the page is dropped with a message.
 *
 * @internal
 *
 * @phpstan-type Step array{action: string, time: int, before: array<int, array<string, mixed>|null>, after: array<int, array<string, mixed>|null>}
 * @phpstan-type History array{undo: list<Step>, redo: list<Step>}
 */
final class Undo
{
    /** Actions of the editor API that can be undone */
    public const array ACTIONS = ['add', 'module_add', 'delete', 'move', 'reorder', 'col_move', 'paste', 'duplicate', 'status',
        'save', 'module_save', 'lang_copy', 'version_restore'];

    /** Actions that replace the draft as a whole: the history of the page ends there */
    public const array RESET = ['discard'];

    /** Steps kept per page */
    private const int DEPTH = 30;
    /** Pages kept per person (the oldest drop out) */
    private const int PAGES = 8;
    /** Saves of the same blocks within this many seconds are one step (typing, saving again) */
    private const int MERGE = 60;

    private const string KEY = 'fluid_undo';

    /** Columns that don't make the content of a slice (not compared) */
    private const array IGNORE = ['updatedate', 'updateuser'];

    /** @var array<int, array<string, mixed>>|null slices before the running action */
    private static ?array $before = null;

    /** Read the slices before an action */
    public static function begin(Article $article, string $action): void
    {
        self::$before = in_array($action, self::ACTIONS, true) ? self::rows($article) : null;
        if (in_array($action, self::RESET, true)) {
            self::write($article, ['undo' => [], 'redo' => []]);
        }
    }

    /** After a successful action: remember what it changed */
    public static function commit(Article $article, string $action): void
    {
        if (null === self::$before) {
            return;
        }
        $before = self::$before;
        self::$before = null;
        $after = self::rows($article);
        $step = ['action' => $action, 'time' => time(), 'before' => [], 'after' => []];
        foreach (array_keys($before + $after) as $id) {
            $b = $before[$id] ?? null;
            $a = $after[$id] ?? null;
            if (null === $a || null === $b || self::content($a) !== self::content($b)) {
                $step['before'][$id] = $b;
                $step['after'][$id] = $a;
            }
        }
        if (!$step['before']) {
            return;
        }
        $history = self::read($article);
        $last = $history['undo'][count($history['undo']) - 1] ?? null;
        // saving the same blocks again shortly after: one step (the state before the first save stays)
        if ($last && 'save' === $action && 'save' === $last['action'] && time() - $last['time'] < self::MERGE
            && array_keys($last['after']) === array_keys($step['after'])) {
            $step['before'] = $last['before'];
            array_pop($history['undo']);
        }
        $history['undo'][] = $step;
        $history['undo'] = array_slice($history['undo'], -self::DEPTH);
        $history['redo'] = [];
        self::write($article, $history);
    }

    /** The action failed: nothing to remember */
    public static function abort(): void
    {
        self::$before = null;
    }

    /**
     * Undo (or redo) the last step.
     *
     * @return array{action: string}
     */
    public static function apply(Article $article, bool $redo): array
    {
        $history = self::read($article);
        [$from, $to] = $redo ? ['redo', 'undo'] : ['undo', 'redo'];
        $step = array_pop($history[$from]) ?? throw new ApiError(I18n::rawMsg($redo ? 'fluid_undo_none_redo' : 'fluid_undo_none'), 409);
        [$expect, $target] = $redo ? [$step['before'], $step['after']] : [$step['after'], $step['before']];
        $now = self::rows($article);
        foreach ($expect as $id => $row) {
            $current = $now[$id] ?? null;
            if ((null === $row) !== (null === $current) || (null !== $row && self::content($row) !== self::content($current))) {
                // changed meanwhile – the remaining steps can't be trusted either
                self::write($article, ['undo' => [], 'redo' => []]);
                throw new ApiError(I18n::rawMsg('fluid_undo_changed'), 409);
            }
        }
        if (null !== ($user = Editing::user())) {
            foreach (array_keys($expect) as $id) {
                if (null !== ($slice = ArticleSlice::getArticleSliceById($id, $article->languageId, FluidAddon::revision()))) {
                    Lock::assert($user, $slice);
                }
            }
        }
        self::put($article, $target);
        $history[$to][] = $step;
        self::write($article, $history);
        ArticleCache::delete($article->id, $article->languageId);
        Versions::snapshot($article->id, $article->languageId, FluidAddon::revision(), 'fluid_save');
        FluidAddon::contentChanged($article->id, $article->languageId, $redo ? 'fluid_redo' : 'fluid_undo');

        return ['action' => (string) $step['action']];
    }

    /** @return array{undo: ?string, redo: ?string} label of the next step in each direction (null: none) */
    public static function state(Article $article): array
    {
        try {
            $history = self::read($article);
        } catch (Throwable) {
            return ['undo' => null, 'redo' => null];
        }
        $label = static fn (?array $step): ?string => null === $step ? null : self::label((string) $step['action']);

        return ['undo' => $label($history['undo'][count($history['undo']) - 1] ?? null), 'redo' => $label($history['redo'][count($history['redo']) - 1] ?? null)];
    }

    /** Label of an action for the editor and the activity log */
    public static function label(string $action): string
    {
        return I18n::rawMsg('fluid_undo_action_' . match ($action) {
            'add', 'module_add', 'paste', 'duplicate' => 'add',
            'move', 'reorder', 'col_move' => 'move',
            'save', 'module_save' => 'save',
            default => $action,
        });
    }

    /** @param array<int, array<string, mixed>|null> $rows ID → row (null: the slice must not exist) */
    private static function put(Article $article, array $rows): void
    {
        $sql = Sql::factory();
        $columns = array_map(static fn ($c) => $c->name, Table::get('rex_article_slice')->getColumns());
        $user = Editing::user()->login ?? '';
        foreach ($rows as $id => $row) {
            if (null === $row) {
                $sql->setQuery('DELETE FROM rex_article_slice WHERE id = ? AND article_id = ? AND language_id = ? AND revision = ?',
                    [$id, $article->id, $article->languageId, FluidAddon::revision()]);
                $sql->setQuery('DELETE FROM rex_article_slice_reference WHERE slice_id = ?', [$id]);
                continue;
            }
            $set = Sql::factory()->setTable('rex_article_slice');
            foreach ($row as $column => $value) {
                if (in_array($column, $columns, true) && 'id' !== $column) {
                    $set->setValue($column, $value);
                }
            }
            $set->setValue('updatedate', date(Sql::FORMAT_DATETIME))->setValue('updateuser', $user);
            if ($sql->getArray('SELECT 1 FROM rex_article_slice WHERE id = ?', [$id])) {
                $set->setWhere(['id' => $id])->update();
            } else {
                $set->setValue('id', $id)->insert();
            }
            if (null !== ($slice = ArticleSlice::getArticleSliceById($id, $article->languageId, FluidAddon::revision()))) {
                ArticleSliceReference::update($slice);
            }
        }
    }

    /** @return array<int, array<string, mixed>> slices of the edited revision, ID → row */
    private static function rows(Article $article): array
    {
        $rows = [];
        foreach (Sql::factory()->getArray('SELECT * FROM rex_article_slice WHERE article_id = ? AND language_id = ? AND revision = ?',
            [$article->id, $article->languageId, FluidAddon::revision()]) as $row) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, string|null>
     */
    private static function content(?array $row): array
    {
        if (null === $row) {
            return [];
        }
        foreach (self::IGNORE as $column) {
            unset($row[$column]);
        }
        foreach ($row as $column => $value) {
            $row[$column] = null === $value ? null : (string) $value;
        }

        return $row;
    }

    /** @return History */
    private static function read(Article $article): array
    {
        $all = Session::getAttributes()->get(self::KEY, []);
        $page = is_array($all) ? ($all[self::page($article)] ?? null) : null;
        /** @var History $page written only by write() */
        return is_array($page) && array_key_exists('undo', $page) && array_key_exists('redo', $page) ? $page : ['undo' => [], 'redo' => []];
    }

    /** @param History $history */
    private static function write(Article $article, array $history): void
    {
        $all = Session::getAttributes()->get(self::KEY, []);
        $all = is_array($all) ? $all : [];
        unset($all[self::page($article)]);
        if ($history['undo'] || $history['redo']) {
            $all[self::page($article)] = $history;   // most recent page last
        }
        Session::getAttributes()->set(self::KEY, array_slice($all, -self::PAGES, null, true));
    }

    private static function page(Article $article): string
    {
        return $article->id . '-' . $article->languageId . '-' . FluidAddon::revision();
    }
}
