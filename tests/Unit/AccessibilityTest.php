<?php

namespace Klxm\Fluid\Tests\Unit;

use Klxm\Fluid\Data\BuiltForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function class_exists;

/** Barrierefreiheit: Zweck der Formularfelder für das automatische Ausfüllen (WCAG 1.3.5) */
final class AccessibilityTest extends TestCase
{
    #[DataProvider('provideAutocomplete')]
    public function testAutocomplete(string $type, string $name, string $label, ?string $expected): void
    {
        if (!class_exists(BuiltForm::class)) {
            self::markTestSkipped('YForm fehlt');
        }
        self::assertSame($expected, BuiltForm::autocomplete($type, $name, $label));
    }

    /** @return iterable<string, array{string, string, string, ?string}> */
    public static function provideAutocomplete(): iterable
    {
        yield 'e-mail by type' => ['email', 'f1', 'Kontakt', 'email'];
        yield 'first name' => ['text', 'vorname', 'Vorname', 'given-name'];
        yield 'last name before name' => ['text', 'f2', 'Nachname', 'family-name'];
        yield 'name' => ['text', 'name', 'Ihr Name', 'name'];
        yield 'company' => ['text', 'f3', 'Firma', 'organization'];
        yield 'postal code' => ['text', 'plz', 'PLZ', 'postal-code'];
        yield 'city' => ['text', 'f4', 'Ort', 'address-level2'];
        yield 'no guess for other fields' => ['text', 'f5', 'Ihre Frage', null];
        yield 'no guess for a textarea' => ['textarea', 'nachricht', 'Nachricht', null];
        yield 'part of a word does not count' => ['text', 'f6', 'Bundesland', null];
    }
}
