<?php

namespace Klxm\Fluid\Tests\Integration;

use Klxm\Fluid\BlockModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Redaxo\Core\Core;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function count;
use function is_array;

/**
 * Jedes angemeldete Element: Definition, Felder und Varianten lassen sich bilden, die Ausgabe mit Standardwerten läuft. Sicherheitsnetz für den
 * Umzug der Elemente in die Kit-Pakete.
 */
final class ElementsTest extends TestCase
{
    /** @return iterable<string, array{class-string<BlockModule>}> */
    public static function elements(): iterable
    {
        foreach (BlockModule::all() as $key => $class) {
            yield $key => [$class];
        }
    }

    /** Ausgaben mit Formularen (CSRF-Token) brauchen eine Anfrage wie im Browser – auf der Konsole gibt es keine */
    protected function setUp(): void
    {
        if (!Core::hasRequest()) {
            $request = Request::create('/');
            $request->setSession(new Session(new MockArraySessionStorage()));
            Core::setRequest($request);
        }
    }

    protected function tearDown(): void
    {
        Core::setRequest(null);
    }

    public function testElementsAreRegistered(): void
    {
        self::assertGreaterThan(20, count(BlockModule::all()));
    }

    /** @param class-string<BlockModule> $class */
    #[DataProvider('elements')]
    public function testDefinition(string $class): void
    {
        self::assertNotSame('', $class::label());
        self::assertNotSame('', $class::type());
        self::assertIsArray($class::definition());
        foreach ($class::fields() as $field) {
            self::assertTrue(is_array($field) && isset($field['name'], $field['type']), $class . ': field without name or type');
        }
        self::assertIsArray($class::variants());
        self::assertSame($class, BlockModule::classFor($class::key()));
    }

    /** @param class-string<BlockModule> $class */
    #[DataProvider('elements')]
    public function testDefaultsRoundTrip(string $class): void
    {
        $block = $class::blockFromData('test', []);
        $stored = BlockModule::stored(BlockModule::encodeStore($block->data, $block->tunes));

        self::assertEquals($block->data, $stored['values']);
        // mit den Standardwerten ausgeben: darf nicht abbrechen
        self::assertIsString($class::renderData($block));
    }
}
