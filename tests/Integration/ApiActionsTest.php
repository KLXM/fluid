<?php

namespace Klxm\Fluid\Tests\Integration;

use Klxm\Fluid\Extension\ApiActions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/** Actions of the editor API at methods (#[AsFluidApi]): found, static, unique, with the contract (Article, User): array */
final class ApiActionsTest extends TestCase
{
    public function testActionsKeepTheContract(): void
    {
        $all = ApiActions::all();

        self::assertSame([], ApiActions::$problems);
        self::assertArrayHasKey('seo_advice', $all);
        foreach ($all as $action => $entry) {
            $method = new ReflectionMethod($entry['class'], $entry['method']);
            self::assertTrue($method->isStatic(), $action);
            self::assertSame('array', (string) $method->getReturnType(), $action);
            $params = $method->getParameters();
            self::assertSame('Redaxo\Core\Content\Article', (string) ($params[0] ?? null)?->getType(), $action);
            self::assertSame('Redaxo\Core\Security\User', (string) ($params[1] ?? null)?->getType(), $action);
        }
    }
}
