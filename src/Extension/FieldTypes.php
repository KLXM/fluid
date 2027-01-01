<?php

namespace Klxm\Fluid\Extension;

use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Form\Field\Field;

use function in_array;
use function is_a;
use function is_array;
use function method_exists;
use function preg_match;
use function sprintf;

/**
 * Field types of other addons ({@see AsFluidFieldType}): read once per request.
 */
final class FieldTypes
{
    /** @var array<string, array{class: class-string, field: class-string}>|null key => handler */
    private static ?array $all = null;

    /** @var list<string> problems found while reading (status page, self-test) */
    public static array $problems = [];

    /** @return array<string, array{class: class-string, field: class-string}> */
    public static function all(): array
    {
        if (null !== self::$all) {
            return self::$all;
        }
        self::$all = [];
        self::$problems = [];
        foreach (ClassDiscovery::getInstance()->discoverByAttribute(AsFluidFieldType::class) as $class => $attribute) {
            $missing = array_filter(['schema', 'control', 'normalize'], static fn (string $m) => !method_exists($class, $m));
            if ([] !== $missing) {
                self::$problems[] = sprintf('%s (%s): method(s) %s missing', $attribute->key, $class, implode(', ', $missing));
                continue;
            }
            // own names only: the built-in types of fluid can not be replaced
            if (1 !== preg_match('~^[a-z][a-z0-9_]*$~', $attribute->key) || in_array($attribute->key, self::BUILT_IN, true)) {
                self::$problems[] = sprintf('%s (%s): invalid or reserved key', $attribute->key, $class);
                continue;
            }
            self::$all[$attribute->key] ??= ['class' => $class, 'field' => $attribute->field];
        }

        return self::$all;
    }

    /**
     * Schema of a core field that a registered type renders (`type` set), `null` if none does.
     *
     * @return array<string, mixed>|null
     */
    public static function schema(Field $field): ?array
    {
        foreach (self::all() as $key => $type) {
            if (is_a($field, $type['field'])) {
                $schema = $type['class']::schema($field);

                return ['type' => $key] + (is_array($schema) ? $schema : []);
            }
        }

        return null;
    }

    /** @param array<string, mixed> $field */
    public static function control(string $key, array $field, mixed $value, string $name, string $id, bool $backend): ?string
    {
        $type = self::all()[$key] ?? null;

        return null === $type ? null : (string) $type['class']::control($field, $value, $name, $id, $backend);
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** @param array<string, mixed> $field */
    public static function normalize(string $key, array $field, mixed $value): mixed
    {
        $type = self::all()[$key] ?? null;

        return null === $type ? $value : $type['class']::normalize($field, $value);
    }

    /** Types of fluid itself (FieldForm::control()) */
    private const array BUILT_IN = ['text', 'textarea', 'richtext', 'select', 'bool', 'number', 'email', 'datetime', 'article', 'media', 'file',
        'mediacategory', 'yform_table', 'yform_field', 'yform_form', 'time', 'date', 'geo', 'url', 'link', 'repeater', 'hidden', 'hotspots', 'listtemplate'];
}
