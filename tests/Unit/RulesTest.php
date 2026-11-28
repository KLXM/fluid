<?php

namespace Klxm\Fluid\Tests\Unit;

use Klxm\Fluid\BlockModule;
use Klxm\Fluid\Lock;
use Klxm\Fluid\Versions;
use PHPUnit\Framework\TestCase;
use Redaxo\Core\Content\ArticleRevision;

/** Regeln ohne Datenbank: Speicherformat, Sperre und Design-Recht, Schlüssel der Versionen */
final class RulesTest extends TestCase
{
    public function testStoreKeepsValuesAndSectionApart(): void
    {
        $stored = BlockModule::stored(BlockModule::encodeStore(['title' => 'Hallo', 'tunes' => 'x'], ['background' => 'muted']));

        self::assertSame(['title' => 'Hallo'], $stored['values']);
        self::assertSame(['background' => 'muted'], $stored['tunes']);
    }

    public function testStoredReadsTheFormerFormat(): void
    {
        $stored = BlockModule::stored('{"values":{"title":"Alt"},"tunes":{"anchor":"a"}}');

        self::assertSame(['title' => 'Alt'], $stored['values']);
        self::assertSame(['anchor' => 'a'], $stored['tunes']);
    }

    public function testStoredToleratesEmptyAndBrokenData(): void
    {
        self::assertSame(['values' => [], 'tunes' => []], BlockModule::stored(null));
        self::assertSame(['values' => [], 'tunes' => []], BlockModule::stored('{kaputt'));
    }

    public function testModulePermissionComesBeforeTheLock(): void
    {
        self::assertSame('perm', Lock::reasonFor(false, true, true));
        self::assertSame('lock', Lock::reasonFor(true, true, false));
        self::assertSame('', Lock::reasonFor(true, true, true));
        self::assertSame('', Lock::reasonFor(true, false, false));
    }

    public function testDesignValuesStayWithoutDesignPermission(): void
    {
        $stored = ['background' => 'muted', Lock::TUNE => true];
        $input = ['background' => 'dark', 'anchor' => 'neu', Lock::TUNE => false];

        $tunes = Lock::tunesFor(false, false, $stored, $input);

        self::assertSame('muted', $tunes['background']);
        self::assertArrayNotHasKey('anchor', $tunes);
        self::assertTrue($tunes[Lock::TUNE]);
    }

    public function testLockOnlyWithFullDesignPermission(): void
    {
        $tunes = Lock::tunesFor(true, false, [], ['background' => 'dark', Lock::TUNE => true]);

        self::assertSame('dark', $tunes['background']);
        self::assertArrayNotHasKey(Lock::TUNE, $tunes);
        self::assertTrue(Lock::tunesFor(true, true, [], [Lock::TUNE => true])[Lock::TUNE]);
    }

    public function testVersionKeys(): void
    {
        self::assertSame(['revision' => ArticleRevision::LIVE, 'date' => null], Versions::parseKey('live'));
        self::assertSame(['revision' => 1, 'date' => '2026-11-28 09:15:00'], Versions::parseKey('1-20261128091500'));
        self::assertNull(Versions::parseKey('1-2026'));
        self::assertNull(Versions::parseKey("1-20261128091500' OR 1"));
        self::assertNull(Versions::parseKey(''));
    }
}
