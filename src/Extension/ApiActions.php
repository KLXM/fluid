<?php

namespace Klxm\Fluid\Extension;

use Redaxo\Core\ClassDiscovery;

use function sprintf;

/**
 * Actions of the editor API registered with {@see AsFluidApi}, read once per request.
 *
 * @phpstan-type Action array{class: class-string, method: string, attribute: AsFluidApi}
 */
final class ApiActions
{
    /** @var array<string, Action>|null */
    private static ?array $all = null;

    /** @var list<string> */
    public static array $problems = [];

    /** @return array<string, Action> action => method */
    public static function all(): array
    {
        if (null !== self::$all) {
            return self::$all;
        }
        self::$all = [];
        self::$problems = [];
        foreach (ClassDiscovery::getInstance()->discoverByMethodAttribute(AsFluidApi::class) as $entry) {
            $attribute = $entry['attribute'];
            if (!$entry['isStatic']) {
                self::$problems[] = sprintf('%s (%s::%s): the method must be static', $attribute->action, $entry['class'], $entry['method']);
                continue;
            }
            if (isset(self::$all[$attribute->action])) {
                self::$problems[] = sprintf('%s: registered twice (%s::%s)', $attribute->action, $entry['class'], $entry['method']);
                continue;
            }
            self::$all[$attribute->action] = ['class' => $entry['class'], 'method' => $entry['method'], 'attribute' => $attribute];
        }

        return self::$all;
    }

    /** @return Action|null */
    public static function get(string $action): ?array
    {
        return self::all()[$action] ?? null;
    }
}
