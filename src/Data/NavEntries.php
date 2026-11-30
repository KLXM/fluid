<?php

namespace Klxm\Fluid\Data;

use Klxm\Nav\ExtensionPoint\NavItemGenerated;
use Klxm\Nav\NavItem;
use Redaxo\Core\Content\Category;

use function array_map;
use function array_values;

if (!class_exists(NavItemGenerated::class)) {
    return;
}

/** Entries of a data list as items of klxm/nav (optional) */
final class NavEntries
{
    /**
     * klxm/nav ({@see NavItemGenerated}): the entries as virtual items below their overview page – in every navigation
     * (menus, `flatten()`, JSON), on the first two levels like the menu of the kits.
     */
    public static function item(NavItemGenerated $ep): NavItem
    {
        $item = $ep->subject;
        if ($item->level > 1 || !$item->element instanceof Category || !YFormBridge::available()) {
            return $item;
        }
        $entries = MenuEntries::items($item->id, $item->element->languageId);
        if ([] === $entries) {
            return $item;
        }
        $map = static function (array $e, int $level) use (&$map, $item): NavItem {
            return NavItem::virtual(
                (string) $e['label'],
                (string) $e['href'],
                $level,
                (bool) $e['current'],
                array_map(static fn (array $c): NavItem => $map($c, $level + 1), array_values((array) ($e['children'] ?? []))),
                ['entry' => (int) ($e['entry'] ?? 0)],
                parentId: $item->id,
            );
        };

        return $item->withChildren([...$item->children, ...array_map(static fn (array $e): NavItem => $map($e, $item->level + 1), $entries)]);
    }
}
