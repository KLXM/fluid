<?php

namespace Klxm\Fluid;

use Klxm\Fluid\Extension\ApiActions;
use Klxm\Fluid\Extension\Panels;
use Klxm\Fluid\Media\ImagePlaces;
use Klxm\Fonts\Fonts;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleCache;
use Redaxo\Core\Content\ArticleHandler;
use Redaxo\Core\Content\ArticleRevision;
use Redaxo\Core\Content\ArticleSlice;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Content\CategoryHandler;
use Redaxo\Core\Content\ContentHandler;
use Redaxo\Core\Content\Module;
use Redaxo\Core\Content\ModulePermission;
use Redaxo\Core\Content\StructurePermission;
use Redaxo\Core\Content\Template;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Exception\UserMessageException;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Session;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\BackendLogin;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;
use Throwable;
use Yakamara\YRewrite\YRewrite;

use function count;
use function in_array;
use function is_array;
use function Redaxo\Core\View\escape;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_URL_PATH;

/**
 * Endpoints of the editor on the website: `{page address}?rex-api-call=fluid&fluid_api={action}` (POST, CSRF token
 * `_csrf_token`), transported by the core's API function {@see ApiFunction\EditorApi}. Actions come from the list below
 * and from methods with #[AsFluidApi] (fluid's own and other addons').
 *
 * Always works on the editor's revision (working version, if enabled) of the requested article.
 * Permissions: category permission on the article (Editing::user()) and module permission for adding/saving.
 */
final class Api
{
    /** Page the editor was opened on */
    public const string ARTICLE = 'fluid_article';
    public const string PARAM = 'fluid_api';
    public const string CSRF = 'fluid_editor';

    /** Actions that change the page – locked while someone else is editing it (EditLock) */
    private const array LOCKED = ['save', 'module_save', 'module_add', 'add', 'move', 'reorder', 'col_move', 'paste', 'duplicate', 'status', 'delete',
        'publish', 'discard', 'page_save', 'lang_copy', 'version_restore', 'undo', 'redo'];

    public static function handle(): never
    {
        $user = Editing::user();
        try {
            if (!$user) {
                self::send(['ok' => false, 'error' => I18n::rawMsg('fluid_api_error_login')], 403);
            }
            if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || !CsrfToken::factory(self::CSRF)->isValid()) {
                self::send(['ok' => false, 'error' => I18n::rawMsg('fluid_api_error_session')], 419);
            }
            if ('logout' === Request::get(self::PARAM, 'string') && !Editing::isGuest()) {
                self::logout();
            }
            $article = Article::getCurrent() ?? self::fail(I18n::rawMsg('fluid_api_error_article'), 404);
            // the address changed meanwhile (other tab, other editor): yrewrite then shows the error page – never write there
            if (Request::get(self::ARTICLE, 'int', $article->id) !== $article->id) {
                self::fail(I18n::rawMsg('fluid_api_error_article'), 404);
            }
            // Action permissions of the core (as in the backend)
            $action = Request::get(self::PARAM, 'string');
            // FLUID_API_ACTION: addons can take over an action – return ['result' => array, 'state' => array].
            // Parameters: action, article, user, guest, run (executes the action) and state (state of the article).
            // fluid never serves guests (Editing::isGuest(), e.g. addon fluid_demo) itself: without an addon → 403.
            $taken = Extension::dispatch(new ExtensionPoint('FLUID_API_ACTION', null, [
                'action' => $action, 'article' => $article, 'user' => $user, 'guest' => Editing::isGuest(),
                'run' => static fn () => self::dispatch($action, $article, $user), 'state' => static fn () => self::state($article),
            ]));
            if (is_array($taken) && is_array($taken['result'] ?? null)) {
                self::send(['ok' => true, 'state' => (array) ($taken['state'] ?? self::state($article))] + $taken['result']);
            }
            if (Editing::isGuest()) {
                self::fail(I18n::rawMsg('fluid_api_error_guest'), 403);
            }
            // Edit lock: changes to the page only for the person currently holding it (HTTP 423)
            if (in_array($action, self::LOCKED, true) || (ApiActions::get($action)['attribute']->locked ?? false)) {
                EditLock::assert($article);
            }
            $result = self::dispatch($action, $article, $user);
            self::send(['ok' => true, 'state' => self::state($article)] + $result);
        } catch (ApiError $e) {
            self::send(['ok' => false, 'error' => $e->getMessage()], $e->getCode() ?: 400);
        } catch (UserMessageException $e) {
            // Errors of the core handlers (page not found, rule violated …) with translated message
            self::send(['ok' => false, 'error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            self::send(['ok' => false, 'error' => I18n::rawMsg('fluid_error_prefix', $e->getMessage())], 500);
        }
    }

    /**
     * Executes an editor action (checks permissions, returns the result) – also for addons (FLUID_API_ACTION, e.g. fluid_demo).
     *
     * @internal
     */
    public static function dispatch(string $action, Article $article, User $user): array
    {
        // Blocks of a YForm record (field „Fluid-Blöcke“): own handler, YForm permissions
        $ref = Request::post('slice', 'string', '') ?: Request::post('after', 'string', '');
        if (Data\RecordBlocks::is($ref) && in_array($action, Data\RecordBlocks::ACTIONS, true)) {
            return Editing::render(static fn () => Data\RecordBlocks::handle($action, $user, $article->id));
        }
        // Actions registered at methods (#[AsFluidApi]) – fluid's own and those of other addons
        if (null !== ($registered = ApiActions::get($action))) {
            $permission = $registered['attribute']->permission;
            if (null !== $permission && !Perm::can($user, $permission)) {
                Perm::require($user, $permission);
            }
            $callable = [$registered['class'], $registered['method']];

            return Editing::render(static fn () => (array) $callable($article, $user));
        }
        $isCat = $article->isStartArticle() && null !== Category::get($article->id);
        $need = match ($action) {
            'publish' => 'version[live_version]',
            'move', 'reorder', 'col_move' => 'moveSlice[]',
            'status' => 'publishSlice[]',
            'lang_copy' => 'copyContent[]',
            'page_save' => $isCat ? 'editCategory[]' : 'editArticle[]',
            'page_add' => 'menu' === Request::post('kind', 'string', 'page') ? 'addCategory[]' : 'addArticle[]',
            'template_save' => 'addArticle[]',
            default => null,
        };
        if (null !== $need && !Perm::can($user, $need)) {
            Perm::require($user, $need);
        }
        // the working version starts with the live content before the first change (core: ArticleRevision::prepare)
        FluidAddon::prepare($article->id, $article->languageId);
        // Detail view of a record (Data\Detail): blocks like the data list are re-rendered with the entry
        if (($entry = Request::post(Data\Detail::PARAM, 'int', 0)) > 0) {
            Core::getRequest()->query->set(Data\Detail::PARAM, (string) $entry);
            $_GET[Data\Detail::PARAM] = (string) $entry;
        }
        // undo/redo: remember what the action changes (Undo)
        Undo::begin($article, $action);
        $result = Editing::render(static fn () => match (Request::get(self::PARAM, 'string')) {
            'form' => self::form($article),
            'preview' => self::preview($article),
            'save' => self::save($article, $user),
            'add' => self::add($article, $user),
            'move' => self::move($article),
            'reorder' => (static function () use ($article) {
                BlockOps::reorder($article, Request::post('slice', 'int', 0), Request::post('before', 'int', 0));
                return [];
            })(),
            'col_move' => (static function () use ($article) {
                BlockOps::column($article, Request::post('slice', 'int', 0), 'left' === Request::post('dir', 'string') ? -1 : 1);
                return [];
            })(),
            'copy' => BlockOps::payload($article, Request::post('slice', 'int', 0)),
            'paste', 'duplicate' => (static function () use ($article, $user) {
                $clip = 'duplicate' === Request::get(self::PARAM, 'string')
                    ? BlockOps::payload($article, Request::post('slice', 'int', 0))['clip']
                    : (json_decode(Request::post('clip', 'string', ''), true) ?: self::fail(I18n::rawMsg('fluid_api_clipboard_empty')));
                // Cut: remove the original only after pasting – not behind itself
                $cut = 'paste' === Request::get(self::PARAM, 'string') ? json_decode(Request::post('cut', 'string', ''), true) : null;
                if (is_array($cut) && (int) ($cut['slice'] ?? 0) === Request::post('after', 'int', 0)) {
                    self::fail(I18n::rawMsg('fluid_api_move_self'));
                }
                $id = BlockOps::insert($article, $user, Request::post('after', 'int', 0), $clip);
                if (is_array($cut) && (int) ($cut['slice'] ?? 0) > 0) {
                    BlockOps::finishCut($user, $cut, $id);
                }

                return ['slice' => $id] + self::render($article, $id, false);
            })(),
            'render' => self::render($article, Request::post('slice', 'int', 0), false),
            'undo', 'redo' => (static function () use ($article): array {
                $redo = 'redo' === Request::get(self::PARAM, 'string');
                $step = Undo::apply($article, $redo);
                $message = I18n::rawMsg($redo ? 'fluid_undo_redone' : 'fluid_undo_undone', Undo::label($step['action']));
                Activity::log('save', $article->id, $message);

                return ['reload' => true, 'message' => $message];
            })(),
            'status' => self::status($article, $user),
            'delete' => self::delete($article, $user),
            'publish' => self::publish($article),
            'discard' => self::discard($article),
            'site', 'site_save', 'language_save', 'geocode' => SiteAdmin::handle(Request::get(self::PARAM, 'string'), $user),
            'tree', 'tree_move', 'tree_status', 'tree_menu', 'tree_delete' => Structure::handle(Request::get(self::PARAM, 'string'), $user, $article->languageId),
            'versions' => ['versions' => Versions::list($article->id, $article->languageId), 'work' => Versions::isWorkVersion()],
            'version_view' => Versions::view($article),
            'version_restore' => (static function () use ($article) {
                // the versions view sends the key of the state (<revision>-<YmdHis>)
                $state = Versions::parseKey(Request::post('key', 'string', ''));
                Versions::restore($article->id, $article->languageId, $state['date'] ?? Request::post('date', 'string', ''), $state['revision'] ?? Request::post('revision', 'int', 0));
                Activity::log('restore', $article->id, Request::post('date', 'string', ''));

                return ['reload' => true, 'message' => I18n::rawMsg('fluid_api_version_restored')];
            })(),
            'drafts' => ['drafts' => Drafts::all($article->languageId, $user)],
            'activity' => ['activity' => Activity::recent(150)],
            // Copy the content of a page from another language (into the draft, or live without working version)
            'lang_copy' => (static function () use ($article) {
                $from = Request::post('from', 'int', Language::getStartId());
                if ($from === $article->languageId || !Language::exists($from)) {
                    self::fail(I18n::rawMsg('fluid_api_lang_other'));
                }
                // into the draft, or live without working version – live stays unchanged until „Veröffentlichen“
                ContentHandler::copyContent($article->id, $article->id, $from, $article->languageId, FluidAddon::revision(), true);
                ArticleCache::delete($article->id, $article->languageId);
                Activity::log('save', $article->id, I18n::rawMsg('fluid_api_lang_copied_log', (string) (Language::get($from)->name ?? $from)));

                return ['reload' => true, 'message' => I18n::rawMsg('fluid_api_lang_copied')];
            })(),
            'page' => self::page($article),
            'page_save' => self::pageSave($article, $user),
            'page_add' => self::pageAdd($article, $user),
            'template_save' => (static function () use ($article, $user) {
                if (!self::mayTemplates($user)) {
                    self::fail(I18n::rawMsg('fluid_api_templates_save_perm'), 403);
                }

                return self::templateSave($article);
            })(),
            'templates' => ['templates' => PageTemplates::all($article->languageId), 'canManage' => self::mayTemplates($user)],
            'template_rename', 'template_delete' => (static function () use ($article, $user): array {
                if (!self::mayTemplates($user)) {
                    self::fail(I18n::rawMsg('fluid_api_templates_manage_perm'), 403);
                }
                $id = Request::post('id', 'int', 0);
                if ('template_rename' === Request::get(self::PARAM, 'string')) {
                    PageTemplates::rename($id, Request::post('name', 'string', ''), $article->languageId);
                    $msg = I18n::rawMsg('fluid_api_template_renamed');
                } else {
                    $msg = I18n::rawMsg('fluid_api_template_deleted', PageTemplates::delete($id, $article->languageId));
                }

                return ['templates' => PageTemplates::all($article->languageId), 'canManage' => true, 'message' => $msg];
            })(),
            'design' => self::design($article, $user, false),
            'design_save' => self::design($article, $user, true),
            'fonts_search' => self::fontsSearch($user),
            'fonts_install' => self::fontsInstall($article, $user),
            'record_field' => Data\RecordInline::save($user, $article),   // Text field of a record in the detail view
            // ordinary REDAXO modules (no fluid blocks) in the sidebar; html null = core form in a frame
            'module_form' => ['html' => ModuleForm::form(self::plainSlice($article, $user))],
            'module_new' => self::moduleAdd($article, $user, false),
            'module_add' => self::moduleAdd($article, $user, true),
            'module_save' => (static function () use ($article, $user): array {
                ModuleForm::save(self::plainSlice($article, $user), (array) Request::post('m', 'array', []));
                return [];
            })(),
            default => self::fail(I18n::rawMsg('fluid_api_unknown_action'), 400),
        });
        Undo::commit($article, $action);
        // Activity log (save, publish, discard and restore log their actions themselves)
        $log = ['add' => 'block_add', 'module_add' => 'block_add', 'delete' => 'block_delete', 'paste' => 'block_add', 'duplicate' => 'block_add', 'page_add' => 'page_add', 'page_save' => 'page_settings',
            'design_save' => 'design', 'site_save' => 'site', 'tree_move' => 'tree', 'tree_status' => 'tree',
            'tree_menu' => 'tree', 'tree_delete' => 'tree', 'template_save' => 'page_add', 'template_rename' => 'tree', 'template_delete' => 'tree'][Request::get(self::PARAM, 'string')] ?? null;
        if ($log) {
            Activity::log($log, $article->id, (string) ($result['message'] ?? ''));
        }

        return $result;
    }

    /** State of the article: does the working version differ from the published one? */
    public static function state(Article $article): array
    {
        if (ArticleRevision::LIVE === FluidAddon::revision()) {
            return ['draft' => false, 'workVersion' => false, 'history' => Undo::state($article)];
        }
        return ['draft' => ArticleRevision::hasChanges($article->id, $article->languageId), 'workVersion' => true, 'history' => Undo::state($article)];
    }

    /** @return array{html: string, label: string} */
    private static function form(Article $article): array
    {
        [$slice, $module] = self::slice($article);
        if (null !== ($u = Editing::user())) {
            Lock::assert($u, $slice);
        }

        return [
            'html' => Form\FieldForm::render($module::class, $module->values(), $module->tunes, 'f', false),
            'label' => $module::label(),
        ];
    }

    /** @return array{html: string} */
    private static function preview(Article $article): array
    {
        [$slice, $module] = self::slice($article);
        [$data, $tunes] = self::input($module);
        $parent = Layout::parentOf($slice);
        if ($parent && Layout::col($slice) === (int) ($tunes['col'] ?? 0)) {
            return ['html' => $module->renderChild(self::parentBackground($parent), $data, $tunes), 'target' => $slice->id];
        }

        return ['html' => $module->renderBlock($data, $tunes), 'target' => $slice->id];
    }

    /** Save: whole form (`f[1]`, `f[2]`) or single fields directly on the page (`patch[path] = value`) */
    private static function save(Article $article, User $user): array
    {
        // ordinary module: texts directly on the page (ModuleInline)
        if (null === BlockModule::classFor(self::anySlice($article)->moduleKey)) {
            $slice = self::plainSlice($article, $user);
            Lock::assert($user, $slice);
            ModuleInline::save($slice, (array) Request::post('patch', 'array', []));
            Versions::snapshot($article->id, $article->languageId, FluidAddon::revision(), 'fluid_save');
            $class = Module::getClass($slice->moduleKey);
            Activity::log('save', $article->id, null !== $class ? (string) $class::name() : $slice->moduleKey);

            return ['plain' => true];
        }

        [$slice, $module] = self::slice($article);
        // Module permission and lock; section options only with the design permission (Perm::DESIGN …)
        Lock::assert($user, $slice);
        [$data, $tunes] = self::input($module);
        $tunes = Lock::tunes($user, $module->tunes, $tunes);

        ContentHandler::editSlice($slice->id, BlockModule::store($data, $tunes));
        Versions::snapshot($article->id, $article->languageId, FluidAddon::revision(), 'fluid_save');
        Activity::log('save', $article->id, $module::name());

        return self::render($article, $slice->id, true);
    }

    private static function add(Article $article, User $user): array
    {
        $key = Request::post('module', 'string');
        $module = BlockModule::classFor($key);
        if (null === $module) {
            self::fail(I18n::rawMsg('fluid_api_unknown_type'));
        }
        self::requireModulePerm($user, $key);
        if (!Template::checkModuleAllowed((string) $article->templateKey, 1, $key)) {
            self::fail(I18n::rawMsg('fluid_api_block_not_allowed'), 403);
        }
        $col = max(0, min(4, Request::post('col', 'int', 0)));
        if ($col > 0 && !$module::nestable()) {
            self::fail(I18n::rawMsg('fluid_api_block_no_column'));
        }
        $priority = self::position($article, $col);
        // Save the fields' default values (variant, select fields …) as well
        $data = Form\FieldForm::withDefaults($module::fields(), [], $module::variants());
        $tunes = isset($module::definition()['background']) && 0 === $col ? ['background' => $module::definition()['background']] : [];
        if ($col > 0) {
            $tunes['col'] = $col;
        }
        $new = ContentHandler::addSlice($article->id, $article->languageId, 1, $key, BlockModule::store($data, $tunes), $priority, FluidAddon::revision());
        BlockOps::place($new, $priority);
        $id = $new->id;

        return ['slice' => $id] + self::render($article, $id, false);
    }

    /**
     * Move: top-level blocks together with their column blocks (layout = group), column blocks within their column.
     * Priorities are renumbered afterwards.
     */
    private static function move(Article $article): array
    {
        $slice = self::anySlice($article);
        $up = 'up' === Request::post('dir', 'string');
        $rows = Sql::factory()->getArray(
            'SELECT id, data FROM rex_article_slice WHERE article_id = ? AND language_id = ? AND content_section_id = ? AND revision = ? ORDER BY priority',
            [$article->id, $article->languageId, $slice->contentSectionId, FluidAddon::revision()],
        );
        $ids = array_map(static fn (array $r) => (int) $r['id'], $rows);
        $cols = array_map(static fn (array $r) => max(0, (int) (BlockModule::stored($r['data'])['tunes']['col'] ?? 0)), $rows);
        $layouts = array_map(static fn (int $id) => Layout::isLayout(ArticleSlice::getArticleSliceById($id, $article->languageId, FluidAddon::revision())), $ids);

        // Units: top-level slice + following column blocks if it is a layout
        $units = [];
        $owner = [];   // index → [unit, column] for column blocks
        for ($i = 0, $n = count($ids); $i < $n; ++$i) {
            $unit = [$ids[$i]];
            if ($layouts[$i]) {
                while ($i + 1 < $n && $cols[$i + 1] > 0) {
                    $unit[] = $ids[++$i];
                }
            }
            $units[] = $unit;
        }

        $pos = array_search($slice->id, $ids, true);
        $inLayout = null !== Layout::parentOf($slice);
        if (!$inLayout) {
            $u = array_find_key($units, static fn (array $unit) => $unit[0] === $slice->id);
            $v = $up ? $u - 1 : $u + 1;
            if (null === $u || !isset($units[$v])) {
                self::fail($up ? I18n::rawMsg('fluid_api_move_top') : I18n::rawMsg('fluid_api_move_bottom'));
            }
            [$units[$u], $units[$v]] = [$units[$v], $units[$u]];
        } else {
            // Swap neighbor in the same column of the same group
            $u = array_find_key($units, static fn (array $unit) => in_array($slice->id, $unit, true));
            $unit = $units[$u];
            $col = Layout::col($slice);
            $same = array_values(array_filter($unit, static fn (int $id) => $id !== $unit[0] && $cols[array_search($id, $ids, true)] === $col));
            $k = array_search($slice->id, $same, true);
            $other = $same[$up ? $k - 1 : $k + 1] ?? null;
            if (null === $other) {
                self::fail($up ? I18n::rawMsg('fluid_api_move_col_top') : I18n::rawMsg('fluid_api_move_col_bottom'));
            }
            $a = array_search($slice->id, $unit, true);
            $b = array_search($other, $unit, true);
            [$unit[$a], $unit[$b]] = [$unit[$b], $unit[$a]];
            $units[$u] = $unit;
        }
        unset($pos);

        $prio = 0;
        $upd = Sql::factory();
        foreach (array_merge(...$units) as $id) {
            $upd->setQuery('UPDATE rex_article_slice SET priority = ? WHERE id = ?', [++$prio, $id]);
        }
        ArticleCache::delete($article->id, $article->languageId);
        FluidAddon::contentChanged($article->id, $article->languageId, 'fluid_order');

        return [];
    }

    private static function status(Article $article, User $user): array
    {
        $slice = self::anySlice($article);
        Lock::assert($user, $slice);
        ContentHandler::changeSliceStatus($slice->id, 1 === $slice->status ? 0 : 1);
        // ordinary module: the editor only switches the marking, its output stays
        if (null === BlockModule::classFor($slice->moduleKey)) {
            return ['online' => 1 !== $slice->status, 'plain' => true];
        }

        return ['online' => 1 !== $slice->status] + self::render($article, $slice->id, false);
    }

    private static function delete(Article $article, User $user): array
    {
        $slice = self::anySlice($article);
        Lock::assert($user, $slice);   // module permission and lock
        $layout = Layout::isLayout($slice);
        ContentHandler::deleteSlice($slice->id);   // column blocks of a layout: FluidAddon (SliceDeleting)

        return $layout ? ['reload' => true] : [];
    }

    /** @internal also for the MCP server */
    public static function publish(Article $article): array
    {
        if (ArticleRevision::LIVE === FluidAddon::revision()) {
            return [];
        }
        // the core publishes the working version as a whole; the archive keeps the states (Versions::publish)
        Versions::publish($article->id, $article->languageId);
        ArticleCache::delete($article->id, $article->languageId);
        Live::touch('page:' . $article->id);   // live channel of the page (e.g. custom JavaScript of kits)
        Activity::log('publish', $article->id);   // FLUID_CONTENT_CHANGED (e.g. search index)

        return ['message' => I18n::rawMsg('fluid_api_published')];
    }

    private static function discard(Article $article): array
    {
        if (ArticleRevision::LIVE === FluidAddon::revision()) {
            return [];
        }
        // with the history of the core, discarding saves the changes itself (work_discard)
        if (true !== Core::getConfig('article_history', false)) {
            Versions::snapshot($article->id, $article->languageId, ArticleRevision::WORK, 'fluid_discard');
        }
        ArticleRevision::discard($article->id, $article->languageId);
        Activity::log('discard', $article->id);

        return ['reload' => true];
    }

    /** Page settings: form (HTML, fields like FieldForm – image field with media pool/image editor) */
    private static function page(Article $article): array
    {
        $s = PageSettings::get($article->id, $article->languageId);
        $f = static fn (string $label, string $control, string $help = '') => '<div class="blocks-form__field"><label class="control-label">' . escape($label) . '</label>' . $control
            . ('' !== $help ? '<p class="help-block">' . escape($help) . '</p>' : '') . '</div>';
        $html = '<div class="blocks-form" data-blocks-form><div class="blocks-form__grid">'
            . $f(I18n::rawMsg('fluid_page_title'), '<input class="form-control" type="text" name="name" value="' . escape($article->name) . '" required maxlength="191">', $article->isStartArticle() && $article->categoryId ? I18n::rawMsg('fluid_page_title_help') : '')
            . '<div class="blocks-form__field"><label class="blocks-form__check"><input type="checkbox" name="online" value="1"' . ($article->isOnline() ? ' checked' : '') . '> ' . I18n::msg('fluid_page_online') . '</label></div>'
            . self::seoGroups($article, $s, $f)
            // meta schemas of the core for articles and categories (other addons, project) – Extension\Panels
            . Panels::render($article, Editing::user())
            // further parts of other addons (HTML), e.g. shortlinks of klxm/routes
            . (string) Extension::dispatch(new ExtensionPoint('FLUID_PAGE_SETTINGS', '', ['article' => $article, 'user' => Editing::user()]))
            . '</div></div>';

        return ['html' => $html, 'label' => I18n::rawMsg('fluid_page_settings')];
    }

    /**
     * Page settings: yrewrite's fields in accordions – search engines (address, title, description), social networks
     * (image), visibility and canonical. Rights as in the backend: yrewrite[url] and yrewrite[seo].
     *
     * @param array{title: string, description: string, image: string, noindex: bool, canonical: string, url: string, urlType: string} $s
     */
    private static function seoGroups(Article $article, array $s, callable $f): string
    {
        if (!Address::yrewrite()) {
            return '';   // SEO and address fields belong to yrewrite
        }
        $user = Editing::user();
        // data-panel: opened by templates with data-fluid-page="search,social,…" (editor.js openPage())
        $group = static fn (string $title, string $body, bool $open, string $key = ''): string => '<details class="blocks-form__sec"' . ('' !== $key ? ' data-panel="' . $key . '"' : '') . ($open ? ' open' : '') . '><summary>' . $title . '</summary>'
            . '<div class="blocks-form__sec-body">' . $body . '</div></details>';
        $address = match (true) {
            Article::getSiteStartArticleId() === $article->id => $f(I18n::rawMsg('fluid_address'), '<p class="blocks-form__static"><code>/</code> – ' . I18n::msg('fluid_page_home') . '</p>'),
            !self::may($user, 'yrewrite[url]') || !in_array($s['urlType'], ['AUTO', 'CUSTOM'], true) => '',
            default => $f(I18n::rawMsg('fluid_address'), '<input class="form-control" type="text" name="slug" value="' . escape('CUSTOM' === $s['urlType'] ? $s['url'] : '') . '" maxlength="250" pattern="[%#_.+\\-\\/a-zA-Z0-9]*" spellcheck="false" placeholder="'
                . escape((string) parse_url(Address::canonical($article->id, $article->languageId), PHP_URL_PATH)) . '">', I18n::rawMsg('fluid_address_yrewrite_help')),
        };
        if (!self::may($user, 'yrewrite[seo]')) {
            return '' !== $address ? $group(I18n::msg('fluid_page_group_search'), $address, true, 'search') : '';
        }
        $languages = count(Language::getAll()) > 1 ? '<p class="help-block">' . I18n::msg('fluid_seo_all_languages') . '</p>' : '';
        $search = $languages . $address
            . $f(I18n::rawMsg('fluid_page_seo_title'), '<input class="form-control" type="text" name="seo_title" value="' . escape($s['title']) . '" maxlength="191" data-count="60" placeholder="' . escape(PageSettings::title($article)) . '">',
                I18n::rawMsg('fluid_page_seo_title_help'))
            . $f(I18n::rawMsg('fluid_page_description'), '<textarea class="form-control" name="description" rows="3" maxlength="300" data-count="160">' . escape($s['description']) . '</textarea>', I18n::rawMsg('fluid_page_description_help'));
        $social = $f(I18n::rawMsg('fluid_page_image'), Form\Picker::media('page_image', 'image', $s['image'], true, false), I18n::rawMsg('fluid_page_image_help'));
        $visibility = '<div class="blocks-form__field"><label class="blocks-form__check"><input type="checkbox" name="noindex" value="1"' . ($s['noindex'] ? ' checked' : '') . '> ' . I18n::msg('fluid_page_noindex') . '</label></div>';

        return $group(I18n::msg('fluid_page_group_search'), $search, true, 'search')
            . $group(I18n::msg('fluid_page_group_social'), $social, '' !== $s['image'], 'social')
            . $group(I18n::msg('fluid_page_group_visibility'), $visibility, $s['noindex'], 'visibility')
            . $group(I18n::msg('fluid_page_group_links'), $f(I18n::rawMsg('fluid_page_canonical'), '<input class="form-control" type="url" name="canonical" value="' . escape($s['canonical']) . '" maxlength="500">', I18n::rawMsg('fluid_page_canonical_help')), '' !== $s['canonical'], 'links');
    }

    private static function may(?User $user, string $permission): bool
    {
        return null !== $user && ($user->admin || $user->hasPerm($permission));
    }

    private static function pageSave(Article $article, User $user): array
    {
        $now = PageSettings::get($article->id, $article->languageId);
        $seo = Address::yrewrite() && self::may($user, 'yrewrite[seo]');
        // without the right the fields are not in the form: keep them
        PageSettings::save($article, Request::post('name', 'string', ''), Request::post('online', 'bool', false),
            $seo ? Request::post('description', 'string', '') : $now['description'], $seo ? Request::post('image', 'string', '') : $now['image'],
            $seo ? Request::post('noindex', 'bool', false) : $now['noindex'], $seo ? Request::post('seo_title', 'string', '') : $now['title'],
            self::may($user, 'yrewrite[url]') ? Request::post('slug', 'string', null) : null, $seo ? Request::post('canonical', 'string', null) : null);
        Panels::save(Article::require($article->id, $article->languageId), $user, Request::post(Panels::PARAM, 'array', []));

        return ['message' => I18n::rawMsg('fluid_page_saved'), 'reload' => true, 'url' => Url::article($article->id, $article->languageId)];
    }

    /** New page: menu item (category) or page without menu (article) – here or on the top level, offline at first */
    private static function pageAdd(Article $article, User $user): array
    {
        $name = trim(Request::post('name', 'string', ''));
        if ('' === $name) {
            self::fail(I18n::rawMsg('fluid_error_title_required'));
        }
        // Position: from the page tree (parent = ID of a menu item, 0 = top level) or „hier“ / „oberste Ebene“
        $parent = '' !== Request::post('parent', 'string', '')
            ? (Request::post('parent', 'int', 0) ?: null)
            : ('root' === Request::post('where', 'string', 'here') ? null : $article->categoryId);
        // top level of a website below a mount point (yrewrite: several domains)
        if (null === $parent && Address::yrewrite()) {
            $parent = YRewrite::getDomainByArticleId($article->id, $article->languageId)?->getMountId() ?: null;
        }
        $perm = $user->getComplexPerm('structure');
        if (!$perm instanceof StructurePermission || !$perm->hasCategoryPerm($parent)) {
            self::fail(I18n::rawMsg('fluid_api_page_add_perm'), 403);
        }
        $template = (string) $article->templateKey;
        if ('menu' === Request::post('kind', 'string', 'menu')) {
            $id = CategoryHandler::add(['parent_id' => $parent, 'priority' => 999, 'name' => $name, 'status' => 0])->id;
        } else {
            $id = ArticleHandler::add(['category_id' => $parent, 'priority' => 999, 'name' => $name, 'template' => $template])->id;
        }
        // Adopt the kit's template (new top-level categories inherit none)
        ArticleHandler::edit($id, $article->languageId, ['name' => $name, 'template' => $template]);
        // Content: template (ID), copy of this page („copy“) or empty
        $from = Request::post('from', 'string', '');
        $source = 'copy' === $from ? $article->id : (int) $from;
        if ($source > 0 && ('copy' === $from || PageTemplates::isTemplate($source))) {
            PageTemplates::copy($source, $id, $article->languageId);
        }

        return ['url' => Url::article($id, $article->languageId, [Editing::PARAM => 1]), 'message' => I18n::rawMsg('fluid_api_page_added')];
    }

    /** Saving and managing templates: admins or permission on the category „Seitenvorlagen“ */
    private static function mayTemplates(User $user): bool
    {
        $perm = $user->getComplexPerm('structure');

        return $user->admin || ($perm instanceof StructurePermission && $perm->hasCategoryPerm(PageTemplates::categoryId()));
    }

    /** Saves the current page as a template (Seitenvorlagen) */
    private static function templateSave(Article $article): array
    {
        $id = PageTemplates::saveFrom($article, Request::post('name', 'string', ''));

        return ['message' => I18n::rawMsg('fluid_api_template_saved'), 'templates' => PageTemplates::all($article->languageId), 'id' => $id];
    }

    /** Kit whose style editor applies to the article (first fluid module the template allows) */
    private static function designKit(Article $article): Kit
    {
        $template = $article->templateKey ? Template::get($article->templateKey) : null;
        foreach (BlockModule::all() as $key => $m) {
            if ($template && Template::checkModuleAllowed($template->key, 1, $key)) {
                return $m::kit();
            }
        }
        self::fail(I18n::rawMsg('fluid_api_design_no_kit'));
    }

    /**
     * Style editor: search the Google Fonts catalog (klxm/fonts) – admins only, the server asks the catalog.
     *
     * @return array{hits: list<array{id: string, family: string, category: string, italic: bool, variable: bool, installed: bool, preview: string}>}
     */
    private static function fontsSearch(User $user): array
    {
        if (!$user->admin || Editing::isGuest()) {
            self::fail(I18n::rawMsg('fluid_api_design_perm'), 403);
        }
        $category = Request::post('category', 'string', '');
        $hits = Fonts::search(mb_substr(Request::post('q', 'string', ''), 0, 60), in_array($category, Fonts::CATEGORIES, true) ? $category : '', 24,
            ['variable' => Request::post('variable', 'bool', false), 'italic' => Request::post('italic', 'bool', false)]);

        return ['hits' => array_map(static fn (array $f): array => ['id' => $f['id'], 'family' => $f['family'], 'category' => $f['category'],
            'italic' => in_array('italic', $f['styles'], true), 'variable' => $f['variable'], 'installed' => null !== Fonts::get($f['id']),
            // live preview: one sample file from the own server (klxm/fonts, admins only)
            'preview' => Fonts::previewUrl($f['id'], false)], $hits)];
    }

    /**
     * Style editor: install a font of the catalog (variable if available, with italic on request) and return it as an
     * option of the font tokens – the kit's own entry if the kit declares this font, otherwise "installed:{id}".
     *
     * @return array{message: string, key: string, font: array{label: string, stack: string}}
     */
    private static function fontsInstall(Article $article, User $user): array
    {
        if (!$user->admin || Editing::isGuest()) {
            self::fail(I18n::rawMsg('fluid_api_design_perm'), 403);
        }
        $id = Request::post('id', 'string', '');
        $hit = Fonts::catalog()[$id] ?? null;
        if (null === $hit) {
            self::fail(I18n::rawMsg('fluid_api_font_unknown'));
        }
        session_write_close();
        $r = Fonts::install($id, ['variable' => $hit['variable'], 'styles' => Request::post('italic', 'bool', false) ? ['normal', 'italic'] : ['normal']], $user->login);
        if (!$r['ok']) {
            self::fail($r['message']);
        }
        $fonts = self::designKit($article)->design()->fonts();
        $key = Fonts::PREFIX . $id;
        foreach ($fonts as $k => $f) {
            if ($id === ($f['fontsource'] ?? null)) {
                $key = (string) $k;
                break;
            }
        }

        return ['message' => $r['message'], 'key' => $key, 'font' => ['label' => (string) ($fonts[$key]['label'] ?? $hit['family']), 'stack' => (string) ($fonts[$key]['stack'] ?? '')]];
    }

    /**
     * Style editor: preview (CSS, classes, fonts, option stylesheets for the given values) or save.
     * Administration only – for the whole website or as own style of this page or its main category ({@see Area}).
     */
    private static function design(Article $article, User $user, bool $save): array
    {
        // Preview (without saving) also for guests (guest access, e.g. demo) – only admins save
        if (!$user->admin && ($save || !Editing::isGuest())) {
            self::fail(I18n::rawMsg('fluid_api_design_perm'), 403);
        }
        $kit = self::designKit($article);
        Area::use($article);
        $design = $kit->design();
        $raw = json_decode(Request::post('values', 'string', ''), true);
        $values = $design->normalize(is_array($raw) ? $raw : $design->values());
        // fonts of the kit are installed on first use (admins only, not for guests of a demo) – the preview shows them
        if ($user->admin) {
            KitFonts::ensureFor($design, $values);
        }
        $message = '';
        if ($save) {
            // scope: site (whole website) · page (this page alone) · area (main category with all its pages) · remove: own style off
            $scope = Request::post('scope', 'string', 'site');
            $scopes = Area::scopes($article);
            if ('site' === $scope) {
                $design->save($values);
                $message = I18n::rawMsg('fluid_api_design_saved');
            } elseif (isset($scopes[$scope])) {
                $id = $scopes[$scope]['id'];
                $sub = 'area' === $scope;
                if (Request::post('remove', 'bool', false)) {
                    Area::remove($id);
                    $message = I18n::rawMsg('fluid_api_design_area_removed', $scopes[$scope]['label']);
                } else {
                    $design->saveArea($id, Request::post('own', 'bool', true) ? $values : [], $sub, Request::post('logo', 'string', ''), Request::post('logo_dark', 'string', ''));
                    $message = I18n::rawMsg($sub ? 'fluid_api_design_area_saved' : 'fluid_api_design_page_saved', $scopes[$scope]['label']);
                }
            } else {
                self::fail(I18n::rawMsg('fluid_api_design_scope'));
            }
            // what this page shows now (its own style beats the website's)
            $values = $design->values();
        }

        return [
            'css' => $design->css($values),
            'classes' => $design->classes($values),
            'fonts' => $design->fontLinks($values),
            'opt' => $kit->designCss($values),
            'checks' => array_values(array_filter($design->checks($values), static fn (array $c) => !$c['ok'])),
            'message' => $message,
            'values' => $save ? $values : null,
            'scopes' => $save ? $design->scopes($article) : null,
            'scope' => $save ? $design->schema($article)['scope'] : null,
        ];
    }

    // ------------------------------------------------------------------ Helpers

    /**
     * HTML of a block after a change: section or column block. With $wholeLayout the whole layout
     * (e.g. when a block changed its column). `target` = data-block that gets replaced.
     *
     * @return array{html: string, target: int}
     */
    /** Priority of a new slice after the slice in "after" (0 = top); in a column (col > 0) or behind a whole layout */
    private static function position(Article $article, int $col): int
    {
        $after = Request::post('after', 'int', 0);
        if ($after <= 0) {
            return 1;
        }
        $prev = ArticleSlice::getArticleSliceById($after, $article->languageId, FluidAddon::revision());
        // After a top-level layout or „in diese Spalte“ of the layout: at the end of its group
        if ($prev && ((0 === $col && (Layout::isLayout($prev) || null !== Layout::parentOf($prev))) || ($col > 0 && Layout::isLayout($prev)))) {
            $group = Layout::isLayout($prev) ? $prev : Layout::parentOf($prev);
            $kids = Layout::children($group);
            $prev = $kids ? end($kids) : $group;
        }

        return $prev ? $prev->priority + 1 : 1;
    }

    /**
     * Ordinary REDAXO module from the block library: "module_new" returns its form, "module_add" adds the slice only once
     * the input is valid. Never in a column (no section options).
     *
     * @return array<string, mixed>
     */
    private static function moduleAdd(Article $article, User $user, bool $create): array
    {
        $key = Request::post('module', 'string', '');
        self::requireModulePerm($user, $key);
        if (!ModuleForm::addable($key, $article)) {
            self::fail(I18n::rawMsg('fluid_api_module_add_denied'), 403);
        }
        if (!$create) {
            return ['html' => ModuleForm::newForm($key, $article)];
        }
        $slice = ModuleForm::create($key, $article, (array) Request::post('m', 'array', []), self::position($article, 0));
        BlockOps::place($slice, $slice->priority);

        return ['slice' => $slice->id];
    }

    private static function render(Article $article, int $id, bool $wholeLayout): array
    {
        $slice = self::reload($article, $id);
        if (null === BlockModule::classFor($slice->moduleKey)) {
            return ['html' => '', 'target' => $id];
        }
        $module = BlockModule::of($slice);
        $parent = Layout::parentOf($slice);
        if ($parent && !$wholeLayout) {
            return ['html' => $module->renderChild(self::parentBackground($parent)), 'target' => $id];
        }
        if ($parent) {
            return ['html' => null !== BlockModule::classFor($parent->moduleKey) ? BlockModule::of($parent)->renderBlock() : '', 'target' => $parent->id];
        }

        return ['html' => $module->renderBlock(), 'target' => $id];
    }

    /** Background of the layout above a column block */
    private static function parentBackground(ArticleSlice $parent): string
    {
        return null !== BlockModule::classFor($parent->moduleKey) ? (string) BlockModule::of($parent)->block()->tunes['background'] : '';
    }

    /** Slice of an ordinary module (no fluid block) – with module permission, not for guests */
    private static function plainSlice(Article $article, User $user): ArticleSlice
    {
        $slice = self::reload($article, Request::post('slice', 'int', 0));
        if (null !== BlockModule::classFor($slice->moduleKey) || Editing::isGuest()) {
            self::fail(I18n::rawMsg('fluid_api_module_edit_denied'));
        }
        $perm = $user->getComplexPerm('modules');
        if (!$user->admin && (!$perm instanceof ModulePermission || !$perm->hasPerm($slice->moduleKey))) {
            self::fail(I18n::rawMsg('fluid_api_module_perm'));
        }

        return $slice;
    }

    /** @return array{ArticleSlice, BlockModule} */
    private static function slice(Article $article): array
    {
        $slice = self::reload($article, Request::post('slice', 'int', 0));
        if (null === BlockModule::classFor($slice->moduleKey)) {
            self::fail(I18n::rawMsg('fluid_api_block_no_schema'));
        }

        return [$slice, BlockModule::of($slice)];
    }

    /** Slice of a fluid block or of an ordinary module (move, delete) */
    private static function anySlice(Article $article): ArticleSlice
    {
        return self::reload($article, Request::post('slice', 'int', 0));
    }

    private static function reload(Article $article, int $id): ArticleSlice
    {
        $slice = ArticleSlice::getArticleSliceById($id, $article->languageId, FluidAddon::revision());
        if (!$slice || $slice->articleId !== $article->id) {
            self::fail(I18n::rawMsg('fluid_error_block_not_found'), 404);
        }

        return $slice;
    }

    /**
     * Input: complete form (`f[1]`/`f[2]`) or partial changes (`patch`) based on the saved data.
     *
     * @return array{array<string, mixed>, array<string, mixed>}
     */
    private static function input(BlockModule $module): array
    {
        [$data, $tunes] = self::applyInput($module->values(), $module->tunes);

        return [Form\FieldForm::normalize($module::fields(), $data), $tunes];
    }

    /**
     * Applies the request input to block data: sidebar form (`f[1]`, `f[2]`) and fields directly on the
     * page (`patch[path] = value`). For page blocks (slices) and record blocks (Data\RecordBlocks).
     *
     * @internal
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function applyInput(array $data, array $tunes): array
    {
        $f = Request::post('f', 'array', []);
        if (isset($f[1]) && is_array($f[1])) {
            // dragged column widths are not in the form: keep them (a different grid discards them on rendering)
            // Settings of the images in place (_img) stay as long as the image is at its path
            $data = ImagePlaces::keep(Form\Stored::clean($f[1]) + (isset($data['widths']) ? ['widths' => $data['widths']] : []), $data);
        }
        if (isset($f[2]) && is_array($f[2])) {
            $tunes = Form\Stored::clean($f[2]);
        }
        foreach (Request::post('patch', 'array', []) as $path => $value) {
            $path = (string) $path;
            $value = (string) $value;
            // Handles on the website: spacing top/bottom (section options) and column widths of the layout
            if (in_array($path, ['@spaceTop', '@spaceBottom'], true)) {
                if (in_array($value, ['none', 'small', 'normal', 'large'], true)) {
                    $tunes[substr($path, 1)] = $value;
                }
                continue;
            }
            // Image in this place: effect, display, crop (JSON, empty = reset)
            if (str_starts_with($path, '@img:')) {
                $data = ImagePlaces::apply($data, substr($path, 5), '' !== $value ? json_decode($value, true) : null);
                continue;
            }
            if ('widths' === $path) {
                $w = Layout::cleanWidths(['preset' => Layout::preset($data), 'w' => array_map('intval', explode(',', $value))], Layout::preset($data));
                if (null === $w) {
                    unset($data['widths']);
                } else {
                    $data['widths'] = $w;
                }
                continue;
            }
            $data = self::setPath($data, $path, $value);
        }

        return [$data, $tunes];
    }

    /** `items.0.title` → $data['items'][0]['title'] */
    private static function setPath(array $data, string $path, string $value): array
    {
        $keys = explode('.', $path);
        $ref = &$data;
        foreach ($keys as $i => $k) {
            $k = ctype_digit($k) ? (int) $k : $k;
            if ($i === count($keys) - 1) {
                $ref[$k] = $value;
                break;
            }
            if (!isset($ref[$k]) || !is_array($ref[$k])) {
                $ref[$k] = [];
            }
            $ref = &$ref[$k];
        }

        return $data;
    }

    private static function requireModulePerm(User $user, string $moduleKey): void
    {
        $perm = $user->getComplexPerm('modules');
        if (!$perm instanceof ModulePermission || !$perm->hasPerm($moduleKey)) {
            self::fail(I18n::rawMsg('fluid_error_block_type_perm'), 403);
        }
    }

    private static function fail(string $message, int $code = 400): never
    {
        throw new ApiError($message, $code);
    }

    /**
     * Ends the backend login, the page stays open (as a visitor afterwards).
     *
     * The backend link rex_logout doesn't work here: the core separates CSRF tokens by environment, a token created in
     * the frontend is not valid in the backend. Logout works like there via BackendLogin (session, cookie
     * „angemeldet bleiben“, session list).
     */
    private static function logout(): never
    {
        $login = new BackendLogin();
        $login->setLogout(true);
        $login->checkLogin();
        CsrfToken::removeAll();
        Session::close();
        self::send(['ok' => true]);
    }

    private static function send(array $data, int $status = 200): never
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        // Classes from InlineStyle (focus point, image in this place …) of re-rendered blocks: include their rules
        $css = InlineStyle::css();
        if ('' !== $css) {
            $data['css'] = $css;
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
