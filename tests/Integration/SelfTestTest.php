<?php

namespace Klxm\Fluid\Tests\Integration;

use Closure;
use Klxm\Fluid\Extension\SelfTests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function implode;

/** Die Selbsttests von fluid (`console fluid:selftest`) als Testfälle – sie ändern keine Daten. */
final class SelfTestTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{ok: int, fails: list<string>}}> */
    public static function selfTests(): iterable
    {
        foreach (SelfTests::all() as $name => $test) {
            yield $name => [$test];
        }
    }

    /** @param Closure(): array{ok: int, fails: list<string>} $test */
    #[DataProvider('selfTests')]
    public function testGroup(Closure $test): void
    {
        $result = $test();

        self::assertSame([], $result['fails'], implode("\n", $result['fails']));
        self::assertGreaterThan(0, $result['ok']);
    }
}
