<?php

namespace Klxm\Fluid\Extension;

use Closure;
use Klxm\Fluid\EditLock;
use Klxm\Fluid\FeatureSelfTest;
use Klxm\Fluid\Live;
use Klxm\Fluid\Presence;
use Redaxo\Core\ClassDiscovery;

/** All groups of the self-test: fluid's own and those of other addons ({@see AsFluidSelfTest}) */
final class SelfTests
{
    /** @return array<string, Closure(): array{ok: int, fails: list<string>}> name => test */
    public static function all(): array
    {
        $groups = ['Live' => Live::selftest(...), 'Presence' => Presence::selftest(...), 'Lock' => EditLock::selftest(...)] + FeatureSelfTest::groups();
        foreach (ClassDiscovery::getInstance()->discoverByMethodAttribute(AsFluidSelfTest::class) as $entry) {
            if ($entry['isStatic']) {
                $groups[$entry['attribute']->name] ??= Closure::fromCallable([$entry['class'], $entry['method']]);
            }
        }

        return $groups;
    }
}
