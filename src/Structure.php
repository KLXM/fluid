<?php

namespace Klxm\Fluid;

use Klxm\Nav\NavMeta;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleHandler;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Content\CategoryHandler;
use Redaxo\Core\Content\ExtensionPoint\ArticleListOrder;
use Redaxo\Core\Content\StructurePermission;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;

use function in_array;

/**
 * Sidebar „Seiten“ on the website (model from KLXM Studio – page tree): all pages as a tree, sort and move by
 * dragging, online/offline, „im Menü“ (REDAXO: category ↔ article), delete, new page at a position.
 *
 * Menu items (categories) come before pages without menu entry (articles) on each level – both groups have their own
 * order in REDAXO. Permissions: structure permission of the respective category (admins may do everything).
 *
 * @internal
 */
final class Structure
{
    /**
     * Menu item „nicht im Menü“: meta field „Nicht in der Navigation zeigen“ of klxm/nav (column
     * meta_nav_hidden of the category, for all languages) – position, subpages and status remain, the navigation omits
     * the category. In the backend under category → metadata.
     */
    public static function isHidden(int $categoryId): bool
    {
        $cat = Category::get($categoryId);

        return null !== $cat && self::canHide() && NavMeta::of($cat)->navHidden;
    }

    /** „Nicht im Menü“ is a meta field of klxm/nav (optional) */
    public static function canHide(): bool
    {
        return class_exists(NavMeta::class);
    }

    private static function setHidden(int $categoryId, int $languageId, bool $hidden): void
    {
        CategoryHandler::edit($categoryId, $languageId, [], ['nav_hidden' => $hidden]);
    }

    /** @return list<array<string, mixed>> */
    public static function tree(int $languageId): array
    {
        $home = Article::getSiteStartArticleId();
        $types = ArticleHandler::statusTypes();   // 0 offline, 1 online, weitere von AddOns (z. B. gesperrt)
        $node = static function (Article $a, bool $menu, array $children = []) use ($home, $types): array {
            $status = (int) $a->getValue('status');

            return ['id' => $a->id, 'name' => $a->name, 'url' => $a->getUrl(), 'online' => $a->isOnline(), 'menu' => $menu,
                'status' => $status, 'statusLabel' => (string) ($types[$status][0] ?? ''),
                'hidden' => $menu && self::isHidden($a->id),
                'home' => $a->id === $home, 'entries' => $menu && (bool) Extension::dispatch(new ExtensionPoint('FLUID_TREE_ENTRIES', false, ['category' => $a->id])), 'parent' => $a->categoryId && !$menu ? $a->categoryId : ($menu ? (Category::get($a->id)->parentId ?? 0) : 0),
                'children' => $children];
        };
        $walk = static function (?Category $cat) use (&$walk, $node, $languageId): array {
            $out = [];
            $cats = $cat ? $cat->getChildren(false) : Category::getRootCategories(false, $languageId);
            foreach ($cats as $c) {
                if (PageTemplates::categoryId() === $c->id) {
                    continue;   // Seitenvorlagen: eigene Liste im Dialog „Neue Seite“
                }
                $start = Article::get($c->id, $languageId);
                if ($start) {
                    $out[] = $node($start, true, $walk($c));
                }
            }
            $arts = $cat ? $cat->getArticles(false) : Article::getRootArticles(false, $languageId);
            $arts = self::ordered($cat, $arts, $languageId);
            foreach ($arts as $a) {
                if (!$a->isStartArticle()) {
                    $out[] = $node($a, false);
                }
            }

            return $out;
        };

        return $walk(null);
    }

    /**
     * Pages of a category in the order of the backend structure: the core's ArticleListOrder (e.g. news by date,
     * fluid_plus), otherwise as given (priority).
     *
     * @param list<Article> $arts
     * @return list<Article>
     */
    private static function ordered(?Category $cat, array $arts, int $languageId): array
    {
        $order = (string) Extension::dispatch(new ArticleListOrder($cat, $languageId));
        if ('priority, name' === $order || count($arts) < 2) {
            return $arts;
        }
        $rows = Sql::factory()->getArray('SELECT a.id, c.id IS NOT NULL AS startarticle FROM rex_article a JOIN rex_article_translation t ON t.article_id = a.id AND t.language_id = ?'
            . ' LEFT JOIN rex_category c ON c.id = a.id WHERE a.parent_id <=> ? ORDER BY ' . $order, [$languageId, $cat?->id]);
        $pos = array_flip(array_map(static fn (array $r) => (int) $r['id'], $rows));
        usort($arts, static fn (Article $x, Article $y) => ($pos[$x->id] ?? PHP_INT_MAX) <=> ($pos[$y->id] ?? PHP_INT_MAX));

        return $arts;
    }

    public static function handle(string $action, User $user, int $languageId): array
    {
        $id = Request::post('id', 'int', 0);
        $msg = '';
        if ('tree' !== $action) {
            $a = Article::get($id, $languageId) ?? throw new ApiError(I18n::rawMsg('fluid_structure_not_found'));
            self::requirePerm($user, $a->isStartArticle() && $a->categoryId === $a->id ? (Category::get($a->id)?->parentId) : $a->categoryId);
            $isCat = null !== Category::get($a->id) && $a->isStartArticle();
            Perm::require($user, match ($action) {
                'tree_move' => Perm::forPage($a, 'move'),
                'tree_status' => Perm::forPage($a, 'publish'),
                'tree_menu' => 'article2category[]',
                default => Perm::forPage($a, 'delete'),
            });
            switch ($action) {
                case 'tree_move':
                    $msg = self::move($a, $isCat, Request::post('parent', 'int', 0) ?: null, max(0, Request::post('index', 'int', 0)), $user, $languageId);
                    break;
                case 'tree_status':
                    $on = !$a->isOnline();
                    $isCat ? CategoryHandler::changeStatus($a->id, $languageId, $on ? 1 : 0) : ArticleHandler::changeStatus($a->id, $languageId, $on ? 1 : 0);
                    $msg = I18n::rawMsg($on ? 'fluid_structure_online' : 'fluid_structure_offline', $a->name);
                    break;
                case 'tree_menu':
                    if ($isCat) {
                        // Menu item: only hide from the menu or show again – position, subpages and status remain
                        if (!self::canHide()) {
                            throw new ApiError(I18n::rawMsg('fluid_structure_hide_needs_nav'));
                        }
                        $hide = !self::isHidden($a->id);
                        self::setHidden($a->id, $languageId, $hide);
                        $msg = I18n::rawMsg($hide ? 'fluid_structure_menu_hidden' : 'fluid_structure_menu_shown', $a->name);
                    } else {
                        // Page without menu entry: menu items are categories in REDAXO
                        ArticleHandler::convertToCategory($a->id);
                        $msg = I18n::rawMsg('fluid_structure_menu_added', $a->name);
                    }
                    break;
                case 'tree_delete':
                    if ($a->id === Article::getSiteStartArticleId() || $a->id === Article::getNotfoundArticleId()) {
                        throw new ApiError(I18n::rawMsg('fluid_structure_delete_protected'));
                    }
                    $isCat ? CategoryHandler::delete($a->id) : ArticleHandler::delete($a->id);
                    $msg = I18n::rawMsg('fluid_structure_deleted', $a->name);
                    break;
            }
        }

        return ['tree' => self::tree($languageId), 'message' => $msg];
    }

    /** Dragging: new parent page (null = top level) and position within its own group (menu items or pages) */
    private static function move(Article $a, bool $isCat, ?int $parent, int $index, User $user, int $languageId): string
    {
        if (null !== $parent && !Category::get($parent)) {
            throw new ApiError(I18n::rawMsg('fluid_structure_no_children'));
        }
        self::requirePerm($user, $parent);
        if ($isCat) {
            $cat = Category::get($a->id) ?? throw new ApiError(I18n::rawMsg('fluid_structure_not_found'));
            if (null !== $parent && ($parent === $a->id || in_array($a->id, Category::get($parent)->path ?? [], true))) {
                throw new ApiError(I18n::rawMsg('fluid_structure_self'));
            }
            if ($parent !== $cat->parentId) {
                CategoryHandler::move($a->id, $parent);   // throws on errors
            }
            CategoryHandler::edit($a->id, $languageId, ['priority' => $index + 1]);
        } else {
            if ($parent !== $a->categoryId) {
                ArticleHandler::move($a->id, $a->categoryId, $parent);
            }
            $fresh = Article::get($a->id, $languageId) ?? $a;
            ArticleHandler::edit($a->id, $languageId, ['name' => $fresh->name, 'priority' => $index + 1, 'template' => $fresh->templateKey]);
        }

        return I18n::rawMsg('fluid_structure_moved', $a->name);
    }

    private static function requirePerm(User $user, ?int $categoryId): void
    {
        if ($user->admin) {
            return;
        }
        $perm = $user->getComplexPerm('structure');
        if (!$perm instanceof StructurePermission || !$perm->hasCategoryPerm($categoryId)) {
            throw new ApiError(I18n::rawMsg('fluid_structure_perm'));
        }
    }
}
