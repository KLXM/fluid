<?php

namespace Klxm\Fluid\Extension;

use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Security\User;
use Throwable;

use function array_filter;
use function array_intersect;
use function array_values;
use function is_array;
use function is_string;
use function method_exists;
use function sprintf;
use function uasort;

/**
 * Dialogs of other addons ({@see AsFluidDialog}): read once per request, offered per user and target.
 *
 * @phpstan-type Dialog array{key: string, targets: list<string>, config: array<string, mixed>}
 */
final class Dialogs
{
    /** @var array<class-string, AsFluidDialog>|null */
    private static ?array $all = null;

    /** @var list<string> problems found while reading (status page, self-test) */
    public static array $problems = [];

    /** @return array<class-string, AsFluidDialog> all registered dialogs with a valid contract */
    public static function all(): array
    {
        if (null !== self::$all) {
            return self::$all;
        }
        self::$all = [];
        self::$problems = [];
        $found = ClassDiscovery::getInstance()->discoverByAttribute(AsFluidDialog::class);
        foreach ($found as $class => $attribute) {
            if (!method_exists($class, 'config')) {
                self::$problems[] = sprintf('%s (%s): method config(User $user): ?array is missing', $attribute->key, $class);
                continue;
            }
            self::$all[$class] = $attribute;
        }
        uasort(self::$all, static fn (AsFluidDialog $a, AsFluidDialog $b) => $b->priority <=> $a->priority);

        return self::$all;
    }

    /**
     * Dialogs this user may use, optionally only for one target.
     *
     * @return list<Dialog>
     */
    public static function forUser(?User $user, ?string $target = null): array
    {
        if (null === $user) {
            return [];
        }
        $out = [];
        foreach (self::all() as $class => $attribute) {
            if (null !== $target && [] === array_intersect([$target], $attribute->targets)) {
                continue;
            }
            if (null !== $attribute->permission && !$user->admin && !$user->hasPerm($attribute->permission)) {
                continue;
            }
            try {
                $config = $class::config($user);
            } catch (Throwable $e) {
                self::$problems[] = sprintf('%s: config() failed – %s', $attribute->key, $e->getMessage());
                continue;
            }
            if (!is_array($config) || !is_string($config['script'] ?? null) || !is_array($config['actions'] ?? null) || [] === $config['actions']) {
                continue;
            }
            $config['actions'] = array_values(array_filter($config['actions'], static fn ($a) => is_array($a) && is_string($a['key'] ?? null) && is_string($a['label'] ?? null)));
            $out[] = ['key' => $attribute->key, 'targets' => $attribute->targets, 'config' => $config];
        }

        return $out;
    }

    /** Preview address of a file from the first dialog that offers one (e.g. image editor: edited version) */
    public static function thumb(string $file, int $width): ?string
    {
        foreach (self::all() as $class => $attribute) {
            if (method_exists($class, 'thumb')) {
                $url = $class::thumb($file, $width);
                if (is_string($url) && '' !== $url) {
                    return $url;
                }
            }
        }

        return null;
    }

    /** @internal tests */
    public static function reset(): void
    {
        self::$all = null;
    }
}
