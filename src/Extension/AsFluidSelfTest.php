<?php

namespace Klxm\Fluid\Extension;

use Attribute;

/**
 * Group of the self-test (`console fluid:selftest`, status page, PHPUnit) at a static method of any addon:
 *
 *     #[AsFluidSelfTest('Blocks')]
 *     public static function selftest(): array   // {ok: int, fails: list<string>} – must not change data
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class AsFluidSelfTest
{
    public function __construct(
        public string $name,
    ) {}
}
