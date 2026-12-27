<?php

namespace Klxm\Fluid;

use Klxm\Fluid\Data\NavEntries;
use Klxm\Fluid\Http\AsFluidEndpoint;
use Klxm\Fonts\Fonts;
use Klxm\Nav\ExtensionPoint\NavItemGenerated;
use Override;
use Redaxo\Core\Addon\Addon;
use Redaxo\Core\Addon\OwnedSchema;
use Redaxo\Core\Backend\Controller;
use Redaxo\Core\Backend\ExtensionPoint\BackendPageChecked;
use Redaxo\Core\Backend\MainPage;
use Redaxo\Core\Backend\Page;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleRevision;
use Redaxo\Core\Content\ArticleSliceHistory;
use Redaxo\Core\Content\ExtensionPoint\ArticleContentRendering;
use Redaxo\Core\Content\ExtensionPoint\ArticleContentUpdated;
use Redaxo\Core\Content\ExtensionPoint\ArticleSlicesQuery;
use Redaxo\Core\Content\ExtensionPoint\ContentPageBeforeSlices;
use Redaxo\Core\Content\ExtensionPoint\ContentPageHeader;
use Redaxo\Core\Content\ExtensionPoint\FrontendOutput;
use Redaxo\Core\Content\ExtensionPoint\SliceDeleting;
use Redaxo\Core\Content\ExtensionPoint\SliceOutput;
use Redaxo\Core\Content\Module;
use Redaxo\Core\Content\Template;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Column;
use Redaxo\Core\Database\Index;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Database\Table;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\ExtensionPoint\ResponseOutputFilter;
use Redaxo\Core\Http\Request;
use Redaxo\Core\MediaPool\MediaPool;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Asset;

final class FluidAddon extends Addon
{
    /** Tables of fluid's former routing (until 1.0.0-beta.16) – moved to klxm/routes, removed in a later release */
    public const array LEGACY_ROUTING_TABLES = ['rex_fluid_route', 'rex_fluid_route_entry', 'rex_fluid_domain', 'rex_fluid_redirect', 'rex_fluid_404'];

    #[Override]
    public function install(): void
    {
        // Page settings on the website (PageSettings)
        Table::get(PageSettings::TABLE)
            ->ensureColumn(new Column('article_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('language_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('description', 'text', true))
            ->ensureColumn(new Column('image', 'varchar(255)', true))
            ->ensureColumn(new Column('noindex', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('title', 'varchar(191)', true))
            // former blog (≤ beta.32): fluid_plus takes these over into its news meta fields; kept until 1.0
            ->ensureColumn(new Column('blog', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('post_date', 'date', true))
            ->ensureColumn(new Column('author', 'varchar(120)', true))
            ->ensureColumn(new Column('tags', 'varchar(255)', true))
            ->setPrimaryKey(['article_id', 'language_id'])
            ->ensure();

        Table::get(Activity::TABLE)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('created', 'datetime', true))
            ->ensureColumn(new Column('user', 'varchar(191)', true))
            ->ensureColumn(new Column('action', 'varchar(40)'))
            ->ensureColumn(new Column('article_id', 'int(10) unsigned', true))
            ->ensureColumn(new Column('detail', 'varchar(191)', true))
            ->ensure();
        Table::get(Data\Inbox::TABLE)
            ->ensureColumn(new Column('table_name', 'varchar(191)'))
            ->ensureColumn(new Column('dataset_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('state', 'varchar(10)', false, 'new'))
            ->ensureColumn(new Column('updated', 'datetime', true))
            ->ensureColumn(new Column('user', 'varchar(191)', true))
            ->setPrimaryKey(['table_name', 'dataset_id'])
            ->ensure();
        // List templates of the data list (Data\ListTemplates)
        Data\ListTemplates::install();
        // Versions of records (Data\RecordVersions) – also without YForm, so the schema stays the same
        Table::get('rex_fluid_record_version')
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('table_name', 'varchar(191)'))
            ->ensureColumn(new Column('record_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('data', 'longtext'))
            ->ensureColumn(new Column('user', 'varchar(191)', true))
            ->ensureColumn(new Column('created', 'datetime', true))
            ->ensureIndex(new Index('record', ['table_name', 'record_id']))
            ->ensure();
        ArticleSliceHistory::checkTables();
        // Kit assets from the project and Composer packages to assets/fluid-kits/ (the core ships the kit fluid)
        Kit::publishAll();
        // Changed defaults of block fields: existing blocks keep their look (once per change)
        DefaultChanges::run();
        // Design permissions (1.0.0-beta.10): existing roles keep everything (once)
        Perm::migrateRoles();
        // Fonts the website uses (kits declare them, nothing is bundled) – installed by klxm/fonts
        Fonts::syncQuietly();
    }

    /**
     * fluid's tables: the core removes them with `console migrate:cleanup` once fluid is removed via Composer –
     * including settings, data and cache. Content (the blocks' slices) and articles remain, they belong to the core;
     * without fluid only the modules rendering them are missing.
     */
    #[Override]
    public function getOwnedSchema(): OwnedSchema
    {
        return new OwnedSchema(tables: [PageSettings::TABLE, ...self::LEGACY_ROUTING_TABLES, Activity::TABLE, Data\Inbox::TABLE, Data\ListTemplates::TABLE, 'rex_fluid_record_version']);
    }

    /** Backend: AddOns → fluid (status, help) – admins only */
    #[Override]
    public function getPages(): iterable
    {
        $main = new MainPage('addons', 'fluid', 'fluid');
        $main->setIcon('rex-icon fluid-icon-drop');   // assets/backend-nav.css
        $main->setRequiredPermissions('admin');
        $main->addSubpage(new Page('status', I18n::msg('fluid_backend_page_status')));
        $main->addSubpage(new Page('addresses', I18n::msg('fluid_backend_page_addresses')));
        $main->addSubpage(new Page('help', I18n::msg('fluid_backend_page_help')));
        $main->addSubpage(new Page('developer', I18n::msg('fluid_backend_page_developer'))->setSubPath($this->getPath('pages/help.php')));
        if (!Core::getUser()?->admin) {
            $main->setHidden();
        }

        yield $main;
    }

    #[Override]
    public function boot(): void
    {
        if (Core::isFrontend() && Core::hasRequest()) {
            Url::init(new Http\RootPathProvider(Core::getProject(), Core::getRequest()->getBasePath()));
        }
        // Category „Seitenvorlagen“: cannot be deleted while fluid is installed
        PageTemplatesGuard::boot();
        // Language of the interface on the website: the editor's (profile), guests the page's
        Locale::boot();
        // Design permissions (role → options) and locked blocks in the backend
        Perm::register();
        Lock::boot();
        // klxm/nav: entries of a data list with detail page as items below their overview page (start and other
        // domains come from yrewrite)
        if (class_exists(NavItemGenerated::class)) {   // optional
            Extension::register(NavItemGenerated::class, NavEntries::item(...));
        }
        // main navigation on every backend page: the fluid drop as icon
        if (Core::isBackend()) {
            Asset::addCssFile($this->getAssetsUrl('backend-nav.css'));
        }
        // Seiten des AddOns (Status, MCP …)
        if (Core::isBackend() && str_starts_with(Request::get('page', 'string'), 'fluid')) {
            Asset::addCssFile($this->getAssetsUrl('backend.css'));
        }
        // YForm form: field „Fluid-Blöcke“ (Data\FluidBlocks) needs the same form scripts as the slices
        // Inside the website frame (editor.js, iframe with fluid_frame=1): page without navigation like a core popup –
        // YForm form in the overlay and form of an ordinary module in the sidebar. After saving, YForm and the core
        // redirect without the parameter – but the browser still reports the frame (Sec-Fetch-Dest).
        $page = Request::get('page', 'string');
        if (Core::isBackend() && (str_starts_with($page, 'yform') || 'content/edit' === $page)
            && (Request::get('fluid_frame', 'bool') || 'iframe' === Core::getRequest()->headers->get('Sec-Fetch-Dest'))) {
            Extension::register(BackendPageChecked::class, static function (): void {
                Controller::getCurrentPageObject()?->setPopup(true);
            });
            Asset::addCssFile($this->getAssetsUrl('frame.css'));
        }
        if (Core::isBackend() && str_starts_with(Request::get('page', 'string'), 'yform')) {
            Asset::addCssFile($this->getAssetsUrl('form.css'));
            Asset::addCssFile($this->getAssetsUrl('blocks-field.css'));
            Asset::addJsFile($this->getAssetsUrl('form.js'));
            Asset::addJsFile($this->getAssetsUrl('blocks-field.js'));
        }
        if (Core::isBackend() && str_starts_with(Request::get('page', 'string'), 'content')) {
            Backend\SliceGrid::boot();   // Blocks of a layout side by side in their columns
            Asset::addCssFile($this->getAssetsUrl('form.css'));
            Asset::addJsFile($this->getAssetsUrl('form.js'));
            // Articles with a block template: tab „Auf der Website bearbeiten“ next to „Artikel anzeigen“,
            // link data for the pickers above the slices
            $hasBlocks = static function (Article $article): bool {
                $template = $article->templateKey ? Template::get($article->templateKey) : null;

                return null !== $template && array_any(array_keys(BlockModule::all()), static fn (string $key) => Template::checkModuleAllowed($template->key, 1, $key));
            };
            Extension::register(ContentPageHeader::class, static function (ContentPageHeader $ep) use ($hasBlocks): string {
                $article = $ep->article;
                $content = Controller::getPageObject('content');
                if ($content && $hasBlocks($article)) {
                    $content->addSubpage(new Page('fluid_edit_on_website', I18n::msg('fluid_backend_edit_on_website') . ' <i class="rex-icon rex-icon-external-link" aria-hidden="true"></i>')
                        ->setHref(Url::article($article->id, $article->languageId, [Editing::PARAM => 1]))
                        ->setIcon('rex-icon fa-solid fa-pen-to-square')
                        ->setLinkAttr('target', '_blank')
                        ->setLinkAttr('rel', 'noopener'));
                }

                return (string) $ep->subject;
            });
            Extension::register(ContentPageBeforeSlices::class, static function (ContentPageBeforeSlices $ep) use ($hasBlocks): string {
                return (string) $ep->subject . ($hasBlocks($ep->article) ? Links::json($ep->article->languageId) : '');
            });
        }

        // Subtitles: PHP detects .srt as application/x-subrip, the core's list only expects text/plain
        $mime = &MediaPool::$allowedMimeTypes;
        if ($mime) {
            $mime['srt'] = array_values(array_unique([...($mime['srt'] ?? []), 'text/plain', 'application/x-subrip', 'application/x-srt']));
            $mime['vtt'] = array_values(array_unique([...($mime['vtt'] ?? []), 'text/vtt', 'text/plain']));
        }
        unset($mime);

        // Endpoints (live, presence, calendar files, legal texts): Http\Endpoints (#[AsFluidEndpoint]).
        // Addresses, domains, SEO fields, sitemap.xml and robots.txt: yrewrite.
        Geo::boot();                // location of the website in schema.org (maps: klxm/maps)
        Data\Knowledge::boot();      // Wissensbereich: schema.org
        if (class_exists(\Yakamara\YForm\Table\Table::class)) {
            Data\RecordVersions::boot();   // versions of records with blocks or status
        }
        Welcome::boot();
        Tiptap\FluidTiptap::boot();   // text editor: plugin of fluid for klxm/tiptap (profile as class: Tiptap\FluidProfile)

        // Content changes in the core (adding, deleting, moving blocks, online/offline, copying – backend and website):
        // FLUID_CONTENT_CHANGED for other addons, e.g. the search index of fluid_plus. Guests never change anything permanently.
        Extension::register(ArticleContentUpdated::NAME, static fn (ExtensionPoint $ep) => Editing::isGuest() ? null
            : Extension::dispatch(new ExtensionPoint('FLUID_CONTENT_CHANGED', null, ['action' => 'content', 'article_id' => null])));

        // Layout deleted (backend or website): its column blocks become normal sections again
        Extension::register(SliceDeleting::class, static function (SliceDeleting $ep): void {
            $slice = $ep->slice;
            if (!Layout::isLayout($slice)) {
                return;
            }
            $sql = Sql::factory();
            foreach (Layout::children($slice) as $child) {
                $tunes = BlockModule::tunesOf($child);
                unset($tunes['col']);
                $sql->setQuery('UPDATE rex_article_slice SET data = ? WHERE id = ?', [BlockModule::encodeStore(BlockModule::valuesOf($child), $tunes), $child->id]);
            }
        });

        if (!Core::isFrontend()) {
            return;
        }

        // Video links in the lightbox: extra field „Video ohne Lightbox öffnen“ after each link field (website editor only –
        // it is saved with the sidebar's form; the core's form in the backend only knows the properties)
        if (VideoLinks::on()) {
            Extension::register('FLUID_BLOCK_DEFINITION', static function (ExtensionPoint $ep): array {
                $def = (array) $ep->subject;
                $def['fields'] = VideoLinks::blockFields((array) ($def['fields'] ?? []));

                return $def;
            });
        }

        // Editor endpoints: API function of the core (ApiFunction\EditorApi, ?rex-api-call=fluid&fluid_api=…)

        // Reload on action (?fluid_block=…): render only the block of the published page (Live::block)
        if (Request::get(Live::BLOCK, 'int', 0) > 0 && '' === Request::get(Api::PARAM, 'string') && 1 !== Request::get(Editing::PARAM, 'int', 0)) {
            Extension::register(FrontendOutput::class, static fn () => Live::block());
        }

        // Edit mode: articles live from the database (working version, if enabled) instead of from the cache
        Extension::register(ArticleContentRendering::class, static function (ArticleContentRendering $ep): void {
            if (!Editing::requested()) {
                return;
            }
            Editing::start();
            $article = $ep->content;
            $article->eval = true;
            $article->sliceRevision = self::revision();
            self::prepare($article->articleId, $article->languageId);
        });

        // Versions: preview of a revision (?fluid_version=…) – only with permission for the page, without toolbar, never cached
        Extension::register(ArticleContentRendering::class, static function (ArticleContentRendering $ep): void {
            $key = Request::get(Versions::PARAM, 'string', '');
            if ('' === $key || null === Editing::user() || Editing::isGuest() || null === $state = Versions::parseKey($key)) {
                return;
            }
            $article = $ep->content;
            $article->eval = true;
            $article->sliceRevision = $state['revision'];
            Versions::$preview = $state;
            if (1 === Request::get('fluid_mark', 'int', 0)) {
                Versions::prepareMarks($article->articleId, $article->languageId, $key);
            }
            header('Cache-Control: no-store');
        });
        Extension::register(ArticleSlicesQuery::class, static fn (ArticleSlicesQuery $ep): string => Versions::sliceQuery((string) $ep->subject));
        Extension::register(SliceOutput::class, static fn (SliceOutput $ep): string => Versions::markSlice((string) $ep->subject, $ep->slice->id));
        // Mark ordinary REDAXO modules (not fluid blocks) in edit mode: editor.js offers „Modul bearbeiten“
        // and opens the core's form in the sidebar
        Extension::register(SliceOutput::class, static function (SliceOutput $ep): string {
            $html = (string) $ep->subject;
            if (!Editing::active() || Editing::isGuest() || null !== BlockModule::classFor($ep->slice->moduleKey)) {
                return $html;
            }
            $class = Module::getClass($ep->slice->moduleKey);
            $label = null !== $class ? (string) $class::name() : $ep->slice->moduleKey;
            // texts directly on the page (ModuleInline), only with permission for the module and without lock
            if ('' === Lock::reason(Editing::user(), $ep->slice)) {
                $html = ModuleInline::render($ep->slice, $html) ?? $html;
            }

            // data-block + data-plain: the bar of the editor (edit, move, insert after, delete) also for ordinary modules
            return '<div class="fluid-mod" data-block="' . $ep->slice->id . '" data-plain data-fluid-slice="' . $ep->slice->id . '" data-section="' . $ep->slice->contentSectionId . '" data-label="' . \Redaxo\Core\View\escape($label) . '"'
                . (1 !== $ep->slice->status ? ' data-offline' : '') . '>' . $html . '</div>';
        });

        // In edit mode also show offline blocks (marked) so they can be switched on again
        Extension::register(ArticleSlicesQuery::class, static function (ArticleSlicesQuery $ep): ?string {
            if (!Editing::active()) {
                return null;
            }

            return str_replace(' AND rex_article_slice.status = 1', '', (string) $ep->subject);
        }, ExtensionLevel::Late);

        // KitHead::render() in a template: write the head once the page is rendered (elements and SEO values are known)
        Extension::register(ResponseOutputFilter::class, static fn (ExtensionPoint $ep): string => KitHead::replace((string) $ep->subject), ExtensionLevel::Early);

        // Toolbar and editor only for logged-in editors – visitors get no extra markup
        Extension::register(ResponseOutputFilter::class, static function (ExtensionPoint $ep): string {
            $html = (string) $ep->subject;
            // Editorial comments [# … #] (like KLXM Studio): invisible to visitors and in view mode, marked in edit mode (editor.js)
            if (!Editing::active() && str_contains($html, '[#')) {
                $html = (string) preg_replace_callback('~<main\b.*?</main>~s', static fn (array $m) => (string) preg_replace('~\s?\[#.*?#\]~s', '', $m[0]), $html);
            }
            if (null === Editing::user() || null !== Versions::$preview) {
                return $html;
            }

            return Toolbar::inject($html);
        }, ExtensionLevel::Late);
    }

    /**
     * Starts the working version with the live content before it is edited on the website, like the content page of
     * the backend does (only when the working version is edited).
     */
    public static function prepare(int $articleId, int $languageId): void
    {
        if (ArticleRevision::WORK === self::revision()) {
            ArticleRevision::prepare($articleId, $languageId);
        }
    }

    /**
     * Slices changed without the ContentHandler (order, restored states): tell the core, which keeps its state of
     * the working version up to date (unpublished changes), and other addons.
     */
    public static function contentChanged(int $articleId, int $languageId, string $action): void
    {
        if (null !== $article = Article::get($articleId, $languageId)) {
            Extension::dispatch(new ArticleContentUpdated($article, $action));
        }
    }

    /** Revision edited on the website: working version if enabled – otherwise live */
    public static function revision(): int
    {
        if (null !== ($guest = Editing::revisionForGuest())) {
            return $guest;   // Gastzugang (z. B. AddOn fluid_demo)
        }
        return Core::getConfig('article_work_version', false) ? ArticleRevision::WORK : ArticleRevision::LIVE;
    }
}
