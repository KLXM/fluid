<?php

namespace Klxm\Fluid\Tests\Integration;

use Closure;
use Klxm\Fluid\BlockSelfTest;
use Klxm\Fluid\EditLock;
use Klxm\Fluid\FeatureSelfTest;
use Klxm\Fluid\Live;
use Klxm\Fluid\Presence;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function implode;

/** Die Selbsttests von fluid (`console fluid:selftest`) als Testfälle – sie ändern keine Daten. */
final class SelfTestTest extends TestCase
{
    /** @return iterable<string, array{Closure(): array{ok: int, fails: list<string>}}> */
    public static function selfTests(): iterable
    {
        yield 'Live' => [Live::selftest(...)];
        yield 'Presence' => [Presence::selftest(...)];
        yield 'Lock' => [EditLock::selftest(...)];
        yield 'Blocks' => [BlockSelfTest::selftest(...)];
        foreach (FeatureSelfTest::groups() as $name => $test) {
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
