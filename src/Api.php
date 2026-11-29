<?php

namespace Klxm\Fluid;

use Klxm\Fluid\Extension\ApiActions;
use Klxm\Fluid\Extension\Panels;
use DateTimeImmutable;
use InvalidArgumentException;
use Klxm\Fluid\Media\ImagePlaces;
use Klxm\Routes\AddressOptions;
use Klxm\Routes\Pages;
use Klxm\Routes\RouteEntry;
use Klxm\Routes\Router;
use Klxm\Routes\Routes;
use Klxm\Routes\RouteSource;
use Klxm\Routes\Shortlinks;
use Klxm\Routes\Sources;
use Klxm\Routes\TableSource;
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
use Yakamara\YForm\Table\Table;
use Yakamara\YForm\Validation\ValidationException;

use function array_key_exists;
use function count;
use function in_array;
use function is_array;
use function Redaxo\Core\View\escape;
use function strlen;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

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
    public const string PARAM = 'fluid_api';
    public const string CSRF = 'fluid_editor';

    /** Actions that change the page – locked while someone else is editing it (EditLock) */
    private const array LOCKED = ['save', 'module_save', 'module_add', 'add', 'move', 'reorder', 'col_move', 'paste', 'duplicate', 'status', 'delete',
        'publish', 'discard', 'page_save', 'lang_copy', 'version_restore'];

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
            'page_save', 'shortlink_add', 'shortlink_delete' => $isCat ? 'editCategory[]' : 'editArticle[]',
            'page_add' => 'menu' === Request::post('kind', 'string', 'page') ? 'addCategory[]' : 'addArticle[]',
            'template_save' => 'addArticle[]',
            default => null,
        };
        if (null !== $need && !Perm::can($user, $need)) {
            Perm::require($user, $need);
        }
        // Detail view of a record (Data\Detail): blocks like the data list are re-rendered with the entry
        if (($entry = Request::post(Data\Detail::PARAM, 'int', 0)) > 0) {
            Core::getRequest()->query->set(Data\Detail::PARAM, (string) $entry);
            $_GET[Data\Detail::PARAM] = (string) $entry;
        }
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
            'status' => self::status($article, $user),
            'delete' => self::delete($article, $user),
            'publish' => self::publish($article),
            'discard' => self::discard($article),
            'site', 'site_save', 'site_delete', 'language_save', 'domain_save', 'domain_delete', 'redirect_save', 'redirect_delete', 'redirect_test', 'geocode' => SiteAdmin::handle(Request::get(self::PARAM, 'string'), $user),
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
            'shortlink_add', 'shortlink_delete' => self::shortlinkAction($article, $action),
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
        // Activity log (save, publish, discard and restore log their actions themselves)
        $log = ['add' => 'block_add', 'module_add' => 'block_add', 'delete' => 'block_delete', 'paste' => 'block_add', 'duplicate' => 'block_add', 'page_add' => 'page_add', 'page_save' => 'page_settings',
            'design_save' => 'design', 'site_save' => 'site', 'domain_save' => 'site', 'redirect_save' => 'site', 'tree_move' => 'tree', 'tree_status' => 'tree',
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
            return ['draft' => false, 'workVersion' => false];
        }
        $hash = static function (int $rev) use ($article): string {
            $rows = Sql::factory()->getArray(
                'SELECT module, content_section_id, status, data FROM rex_article_slice WHERE article_id = ? AND language_id = ? AND revision = ? ORDER BY content_section_id, priority',
                [$article->id, $article->languageId, $rev],
            );

            return md5(json_encode($rows));
        };

        return ['draft' => $hash(ArticleRevision::LIVE) !== $hash(FluidAddon::revision()), 'workVersion' => true];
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
        // Going live = state in the archive; intermediate states of the working version are cleared (Versions::publish)
        Versions::publish($article->id, $article->languageId,
            static fn () => ArticleRevision::copyContent($article->id, $article->languageId, ArticleRevision::WORK, ArticleRevision::LIVE));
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
        Versions::snapshot($article->id, $article->languageId, ArticleRevision::WORK, 'fluid_discard');
        ArticleRevision::copyContent($article->id, $article->languageId, ArticleRevision::LIVE, ArticleRevision::WORK);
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
            . self::routeFields($article, $f)
            . $f(I18n::rawMsg('fluid_page_title'), '<input class="form-control" type="text" name="name" value="' . escape($article->name) . '" required maxlength="191">', $article->isStartArticle() && $article->categoryId ? I18n::rawMsg('fluid_page_title_help') : '')
            . '<div class="blocks-form__field"><label class="blocks-form__check"><input type="checkbox" name="online" value="1"' . ($article->isOnline() ? ' checked' : '') . '> ' . I18n::msg('fluid_page_online') . '</label></div>'
            . self::seoGroups($article, $s, $f)
            // meta schemas of the core for articles and categories (other addons, project) – Extension\Panels
            . Panels::render($article, Editing::user())
            . self::shortlinkField($article)
            . '</div></div>';

        return ['html' => $html, 'label' => I18n::rawMsg('fluid_page_settings')];
    }

    /**
     * Page settings: SEO in accordions like the backend sidebar of klxm/routes – search engines (address, title,
     * description, page type), social networks (image), visibility, canonical & redirect. A group is open when it holds
     * a value; the advanced settings need the right routes[seo].
     *
     * @param array{title: string, description: string, image: string, noindex: bool} $s
     */
    private static function seoGroups(Article $article, array $s, callable $f): string
    {
        $advanced = \Klxm\Routes\Perm::has(Core::getUser() ?? BackendLogin::createUser(), \Klxm\Routes\Perm::SEO);
        $r = Pages::get($article->id, $article->languageId);
        $group = static fn (string $title, string $body, bool $open): string => '<details class="blocks-form__sec"' . ($open ? ' open' : '') . '><summary>' . $title . '</summary>'
            . '<div class="blocks-form__sec-body">' . $body . '</div></details>';
        $check = static fn (string $name, bool $on, string $label): string => '<div class="blocks-form__field"><label class="blocks-form__check"><input type="checkbox" name="' . $name . '" value="1"' . ($on ? ' checked' : '') . '> ' . $label . '</label></div>';

        $types = $codes = '';
        foreach ([301 => '301 – ' . I18n::msg('fluid_redirect_permanent'), 308 => '308 – ' . I18n::msg('fluid_redirect_permanent'), 302 => '302 – ' . I18n::msg('fluid_redirect_temporary'), 307 => '307 – ' . I18n::msg('fluid_redirect_temporary')] as $c => $l) {
            $codes .= '<option value="' . $c . '"' . ($r->redirectCode === $c ? ' selected' : '') . '>' . $l . '</option>';
        }
        foreach (['WebPage' => 'webpage', 'AboutPage' => 'aboutpage', 'ContactPage' => 'contactpage', 'FAQPage' => 'faqpage', 'CollectionPage' => 'collectionpage', 'ProfilePage' => 'profilepage', 'ItemPage' => 'itempage'] as $t => $l) {
            $types .= '<option value="' . $t . '"' . ($r->type === $t ? ' selected' : '') . '>' . I18n::msg('fluid_page_type_' . $l) . '</option>';
        }

        $search = (Article::getSiteStartArticleId() === $article->id
                ? $f(I18n::rawMsg('fluid_address'), '<p class="blocks-form__static"><code>/</code> – ' . I18n::msg('fluid_page_home') . '</p>')
                : self::addressField($article, $f))
            . $f(I18n::rawMsg('fluid_page_seo_title'), '<input class="form-control" type="text" name="seo_title" value="' . escape($s['title']) . '" maxlength="191" data-count="60" placeholder="' . escape(PageSettings::title($article, Core::getProject()->instanceName)) . '">',
                I18n::rawMsg('fluid_page_seo_title_help'))
            . $f(I18n::rawMsg('fluid_page_description'), '<textarea class="form-control" name="description" rows="3" maxlength="300" data-count="160">' . escape($s['description']) . '</textarea>', I18n::rawMsg('fluid_page_description_help'))
            . ($advanced ? $f(I18n::rawMsg('fluid_page_type'), '<select class="form-control" name="seo[type]">' . $types . '</select>', I18n::rawMsg('fluid_page_type_help')) : '');
        $social = $f(I18n::rawMsg('fluid_page_image'), Form\Picker::media('page_image', 'image', $s['image'], true, false), I18n::rawMsg('fluid_page_image_help'));
        $visibility = $check('noindex', $s['noindex'], I18n::msg('fluid_page_noindex'))
            . ($advanced ? $check('seo[nofollow]', $r->nofollow, I18n::msg('fluid_page_nofollow')) . $check('seo[no_sitemap]', !$r->sitemap, I18n::msg('fluid_page_no_sitemap')) : '');

        return $group(I18n::msg('fluid_page_group_search'), $search, true)
            . $group(I18n::msg('fluid_page_group_social'), $social, '' !== $s['image'])
            . $group(I18n::msg('fluid_page_group_visibility'), $visibility, $s['noindex'] || $advanced && ($r->nofollow || !$r->sitemap))
            . ($advanced ? $group(I18n::msg('fluid_page_group_links'),
                $f(I18n::rawMsg('fluid_page_canonical'), Form\Picker::link('seo_canonical', 'seo[canonical]', $r->canonical, false), I18n::rawMsg('fluid_page_canonical_help'))
                . $f(I18n::rawMsg('fluid_page_redirect'), Form\Picker::link('seo_redirect', 'seo[redirect]', $r->redirect, false), I18n::rawMsg('fluid_page_redirect_help'))
                . $f(I18n::rawMsg('fluid_page_redirect_code'), '<select class="form-control" name="seo[redirectCode]">' . $codes . '</select>'),
                '' !== $r->canonical || '' !== $r->redirect) : '');
    }

    /**
     * Entry of a routing source the page currently shows (from the editor: cfg.route = „source:id“) –
     * [source, entry] or null.
     *
     * @return array{0: RouteSource, 1: RouteEntry}|null
     */
    private static function routeEntry(Article $article): ?array
    {
        $key = Request::post('route', 'string', '');
        if (!str_contains($key, ':')) {
            return null;
        }
        [$src, $id] = explode(':', $key, 2);
        $source = Sources::get($src);
        $path = Routes::entryPath($src, $id, $article->languageId);
        if (null === $source || null === $path || Routes::entryArticle($src, $id, $article->languageId) !== $article->id) {
            return null;
        }
        $entry = Routes::findEntry($path, $article->languageId);

        return null !== $entry ? [$source, $entry] : null;
    }

    /** Page settings on the address of an entry: its editable fields (title, description, image, address) first */
    private static function routeFields(Article $article, callable $f): string
    {
        [$source, $entry] = self::routeEntry($article) ?? [null, null];
        $fields = null !== $source ? $source->editable($entry) : [];
        if (!$fields) {
            return '';
        }
        $html = '<h3 class="blocks-form__h">' . escape($source->label()) . '</h3>';
        foreach ($fields as $fd) {
            $name = 'route_field[' . $fd->name . ']';
            $html .= $f($fd->label, match ($fd->kind) {
                'textarea' => '<textarea class="form-control" name="' . escape($name) . '" rows="3" maxlength="1000" data-count="160">' . escape($fd->value) . '</textarea>',
                'media' => Form\Picker::media('route_' . $fd->name, $name, $fd->value, true, false),
                default => '<input class="form-control" type="text" name="' . escape($name) . '" value="' . escape($fd->value) . '" maxlength="191"' . ('title' === $fd->role ? ' data-count="60"' : '') . '>',
            }, 'slug' === $fd->role ? I18n::rawMsg('fluid_page_slug_help') : '');
        }

        return $html . '<h3 class="blocks-form__h">' . I18n::msg('fluid_page_type_webpage') . '</h3>';
    }

    /** Saves the fields of an entry: YForm tables via the record API (validation, timestamps), otherwise the source */
    private static function routeSave(Article $article, User $user): ?string
    {
        $re = self::routeEntry($article);
        $values = Request::post('route_field', 'array', []);
        if (null === $re || !$values) {
            return null;
        }
        [$source, $entry] = $re;
        $values = array_map(static fn ($v) => trim((string) $v), $values);
        $table = $source instanceof TableSource && class_exists(Table::class) ? Data\YFormBridge::table($source->config()->table) : null;
        if (null !== $table) {
            if (Editing::isGuest() || !Data\RecordBlocks::canEdit($user, $table)) {
                self::fail(I18n::rawMsg('fluid_error_yform_table_perm'), 403);
            }
            $record = $table::query()->where('id', (int) $entry->id)->first() ?? self::fail(I18n::rawMsg('fluid_error_entry_not_found'));
            foreach ($source->editable($entry) as $fd) {
                if (array_key_exists($fd->name, $values) && null !== ($field = $table->getField($fd->name))) {
                    $record->set($fd->name, $field->fromInput($values[$fd->name]));
                }
            }
            try {
                $record->save();
            } catch (ValidationException $e) {
                self::fail(implode(' ', $e->errors->all()) ?: I18n::rawMsg('fluid_api_value_invalid'));
            }
            Routes::rebuildSource($source->key());
        } else {
            if (Editing::isGuest()) {
                self::fail(I18n::rawMsg('fluid_api_guest_entries'), 403);
            }
            $source->save($entry, $values);
        }
        Activity::log('page_settings', $article->id, $source->label() . ' ' . $entry->id);

        return Router::urlFor($source->key(), $entry->id, $article->languageId) ?: null;
    }

    /** @return array<string, mixed> advanced SEO settings from the request – only with the right routes[seo] */
    private static function seoValues(User $user): array
    {
        if (!\Klxm\Routes\Perm::has($user, \Klxm\Routes\Perm::SEO) || !Request::post('seo_form', 'bool', false) && [] === (array) Request::post('seo', 'array', [])) {
            return [];
        }
        $v = (array) Request::post('seo', 'array', []);
        $link = static fn (string $t): string => preg_match('~^\d+$~', trim($t)) ? 'redaxo://' . trim($t) : trim($t);

        return ['nofollow' => !empty($v['nofollow']), 'sitemap' => empty($v['no_sitemap']), 'canonical' => $link((string) ($v['canonical'] ?? '')),
            'redirect' => $link((string) ($v['redirect'] ?? '')), 'redirectCode' => (int) ($v['redirectCode'] ?? 301), 'type' => (string) ($v['type'] ?? 'WebPage')];
    }

    private static function pageSave(Article $article, User $user): array
    {
        $entryUrl = self::routeSave($article, $user);
        PageSettings::save($article, Request::post('name', 'string', ''), Request::post('online', 'bool', false),
            Request::post('description', 'string', ''), Request::post('image', 'string', ''), Request::post('noindex', 'bool', false),
            Request::post('seo_title', 'string', ''), Request::post('slug', 'string', null),
            new AddressOptions(ownPath: Request::post('own_path', 'bool', false), hidden: Request::post('hide_in_children', 'bool', false)),
            self::seoValues($user));
        Panels::save(Article::require($article->id, $article->languageId), $user, Request::post(Panels::PARAM, 'array', []));
        Routes::rebuild();

        // New address: switch to it (offline there is no redirect for the old one)
        return ['message' => I18n::rawMsg('fluid_page_saved'), 'reload' => true, 'url' => $entryUrl ?? Url::article($article->id, $article->languageId)];
    }

    /**
     * Address of the page: slug below the parent pages or a complete address of its own; menu items can leave themselves
     * out of the addresses of their subpages.
     *
     * @param callable(string, string, string=): string $f
     */
    private static function addressField(Article $article, callable $f): string
    {
        $options = Routes::options($article->id, $article->languageId);
        $own = Router::prefix($article->languageId) . '/';
        $tree = self::parentPath($article);
        $html = $f(I18n::rawMsg('fluid_address'), '<div class="blocks-slug"><span class="blocks-slug__base" data-slug-base data-tree="' . escape($tree) . '" data-own="' . escape($own) . '">'
            . escape($options->ownPath ? $own : $tree) . '</span><input class="form-control" type="text" name="slug" value="'
            . escape((string) Routes::slug($article->id, $article->languageId)) . '" maxlength="120" pattern="' . ($options->ownPath ? '[a-z0-9\\-\\/]*' : '[a-z0-9\\-]*') . '" spellcheck="false" data-slug></div>',
            I18n::rawMsg('fluid_address_help'))
            . '<div class="blocks-form__field"><label class="blocks-form__check"><input type="checkbox" name="own_path" value="1" data-own-path' . ($options->ownPath ? ' checked' : '') . '> '
            . I18n::msg('fluid_address_own') . '</label></div>';
        if ($article->isStartArticle() && $article->categoryId) {
            $prefix = Router::prefix($article->languageId) . '/';
            $path = (string) Routes::path($article->id, $article->languageId);
            $parent = false !== ($pos = strrpos($path, '/')) ? substr($path, 0, $pos + 1) : '';
            $html .= '<div class="blocks-form__field"><label class="blocks-form__check"><input type="checkbox" name="hide_in_children" value="1"' . ($options->hidden ? ' checked' : '') . '> '
                . I18n::msg('fluid_address_hide') . '</label><p class="help-block">'
                . I18n::msg('fluid_address_hide_help', $prefix . $path . '/…', $prefix . $parent . '…') . '</p></div>';
        }

        return $html;
    }

    /** Shortlinks of the page in this language: list with clicks, copy and delete, plus a row to add one */
    private static function shortlinkField(Article $article): string
    {
        $items = '';
        foreach (Shortlinks::forTarget(self::shortlinkTarget($article)) as $link) {
            $url = Router::absolute(Router::base() . $link->path);
            $meta = I18n::msg('fluid_shortlink_hits', $link->hits)
                . (null !== $link->expires ? ' · ' . I18n::msg($link->isExpired() ? 'fluid_shortlink_expired' : 'fluid_shortlink_until', $link->expires->format('d.m.Y')) : '');
            $items .= '<li class="shortlinks__item' . ($link->isExpired() ? ' is-expired' : '') . '"><span><code>' . escape($url) . '</code><small>' . $meta . '</small></span>'
                . '<button type="button" class="btn btn--icon" data-copy="' . escape($url) . '" aria-label="' . I18n::msg('fluid_shortlink_copy') . '" title="' . I18n::msg('fluid_shortlink_copy') . '">⧉</button>'
                . '<button type="button" class="btn btn--icon" data-shortlink-delete="' . $link->id . '" data-shortlink-source="' . escape($link->path) . '" aria-label="' . I18n::msg('fluid_shortlink_delete') . '" title="' . I18n::msg('fluid_shortlink_delete') . '">✕</button></li>';
        }

        return '<div class="blocks-form__field shortlinks" data-shortlinks><span class="control-label">' . I18n::msg('fluid_shortlinks') . '</span>'
            . ('' !== $items ? '<ul class="shortlinks__list" role="list">' . $items . '</ul>' : '')
            . '<div class="shortlinks__add"><span class="blocks-slug__base">' . escape(Router::prefix($article->languageId) . '/') . '</span>'
            . '<input class="form-control" type="text" data-shortlink-path maxlength="60" spellcheck="false" placeholder="' . I18n::msg('fluid_shortlink_placeholder') . '" aria-label="' . I18n::msg('fluid_shortlink_path') . '">'
            . '<input class="form-control" type="date" data-shortlink-expires aria-label="' . I18n::msg('fluid_shortlink_expires') . '" title="' . I18n::msg('fluid_shortlink_expires') . '">'
            . '<button type="button" class="btn" data-shortlink-add>' . I18n::msg('fluid_shortlink_add') . '</button></div>'
            . '<p class="help-block">' . I18n::msg('fluid_shortlink_help') . '</p></div>';
    }

    /** @return array{html: string, message: string, copy?: string, wish?: string} */
    private static function shortlinkAction(Article $article, string $action): array
    {
        $target = self::shortlinkTarget($article);
        if ('shortlink_delete' === $action) {
            $path = Request::post('path', 'string', '');
            $id = '' !== $path ? Shortlinks::find($path, $target)?->id ?? 0 : Request::post('id', 'int', 0);
            Shortlinks::delete($id, $target);

            return ['html' => self::shortlinkField($article), 'message' => I18n::rawMsg('fluid_shortlink_deleted')];
        }
        $expires = Request::post('expires', 'string', '');
        $date = 1 === preg_match('~^\d{4}-\d{2}-\d{2}$~', $expires) ? new DateTimeImmutable($expires) : null;
        if (null !== $date && $date < new DateTimeImmutable('today')) {
            self::fail(I18n::rawMsg('fluid_shortlink_past'));
        }
        $wish = trim(Request::post('path', 'string', ''), "/ \t");
        try {
            $link = Shortlinks::create('' === $wish ? '' : Router::prefix($article->languageId) . '/' . $wish, $target, $date);
        } catch (InvalidArgumentException $e) {
            self::fail(I18n::rawMsg('fluid_shortlink_taken', $e->getMessage()));
        }

        $url = Router::absolute(Router::base() . $link->path);

        // wish: the address without language prefix – repeating the action gives the same shortlink (fluid_demo)
        $wish = ltrim((string) substr($link->path, strlen(Router::prefix($article->languageId))), '/');

        return ['html' => self::shortlinkField($article), 'message' => I18n::rawMsg('fluid_shortlink_created', $url), 'copy' => $url, 'wish' => $wish];
    }

    private static function shortlinkTarget(Article $article): string
    {
        return 'redaxo://' . $article->id . '@' . $article->languageId;
    }

    /** Address of the parent pages (shown before the slug), e.g. „/leistungen/“ */
    private static function parentPath(Article $article): string
    {
        $path = (string) Routes::path($article->id, $article->languageId);
        $pos = strrpos($path, '/');

        return Router::prefix($article->languageId) . '/' . (false === $pos ? '' : substr($path, 0, $pos + 1));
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
        $template = $article->templateKey ? Template::get($article->templateKey) : null;
        $kit = null;
        foreach (BlockModule::all() as $key => $m) {
            if ($template && Template::checkModuleAllowed($template->key, 1, $key)) {
                $kit = $m::kit();
                break;
            }
        }
        if (!$kit) {
            self::fail(I18n::rawMsg('fluid_api_design_no_kit'));
        }
        Area::use($article);
        $design = $kit->design();
        $raw = json_decode(Request::post('values', 'string', ''), true);
        $values = $design->normalize(is_array($raw) ? $raw : $design->values());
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
