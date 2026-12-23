<?php

namespace Klxm\Fluid\RecordUrl;

use Klxm\Fluid\Data\Detail;
use Klxm\Fluid\FluidAddon;
use Redaxo\Core\Addon\ExtensionPoint\AddonsBooted;
use Redaxo\Core\Cache\Cache;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Translation\Translatable;
use TypeError;

use function array_filter;
use function array_map;
use function get_object_vars;
use function is_a;
use function is_scalar;
use function is_string;
use function property_exists;
use function uasort;

/**
 * Profiles for the addresses of records. Priority: the project's configuration, classes with {@see AsFluidRecordUrl},
 * then the choice in the backend (a schema, {@see AsFluidUrlSchema}); within each an entry `table@page` wins over `table`.
 *
 * Provisional until there is a general solution for REDAXO 6, preferably the URL addon.
 *
 * @experimental
 */
final class RecordUrls
{
    public static ?RecordUrlConfig $config = null;

    private const string CONFIG = 'record_urls';

    /** @var array<string, RecordUrl>|null */
    private static ?array $registered = null;

    /** @var array<string, RecordUrl>|null */
    private static ?array $stored = null;

    /** Profile of a table, on a page: an entry `table@page` wins over the table's */
    public static function for(string $table, int $articleId = 0): ?RecordUrl
    {
        $profile = null;
        foreach ([self::$config->tables ?? [], self::registered(), self::stored()] as $tables) {
            if (null !== ($profile = $tables[$table . '@' . $articleId] ?? $tables[$table] ?? null)) {
                break;
            }
        }

        return is_string($profile) ? new RecordUrlParam($profile) : $profile;
    }

    /**
     * The record as `?eintrag=`, where everything in fluid reads it – once the rewriter has resolved the address.
     *
     * @internal
     */
    #[AsExtension(AddonsBooted::class, ExtensionLevel::Late)]
    public static function resolve(): void
    {
        if (!Core::isFrontend() || !Core::hasRequest() || Request::get(Detail::PARAM, 'int', 0) > 0
            || [] === (self::$config->tables ?? []) && [] === self::registered() && [] === self::stored()) {
            return;
        }
        $article = Article::getCurrent();
        $config = null !== $article ? Detail::config($article->id, $article->languageId) : null;
        $id = null !== $config ? self::for((string) $config['table'], $article->id)?->current($article) : null;
        if (null !== $id && $id > 0) {
            Core::getRequest()->query->set(Detail::PARAM, (string) $id);
            $_GET[Detail::PARAM] = (string) $id;
        }
    }

    /**
     * Record in the query of an address of this website (default or profile parameter); 0 = none
     *
     * @internal
     * @param array<array-key, mixed> $query
     */
    public static function fromQuery(string $table, array $query, int $articleId = 0): int
    {
        $profile = self::for($table, $articleId);

        return (int) ($query[Detail::PARAM] ?? ($profile instanceof RecordUrlParam ? $query[$profile->param] ?? 0 : 0));
    }

    /** Entries set in code (project, classes) – the backend shows them read-only: key => class or parameter */
    public static function fromCode(): array
    {
        return array_map(static fn (RecordUrl|string $p): string => is_string($p) ? '?' . $p . '=…' : $p::class, (self::$config->tables ?? []) + self::registered());
    }

    // ------------------------------------------------------------------ Backend: schemas and choices

    /** @return array<string, array{class: class-string<RecordUrlSchema>, label: string}> key => schema */
    public static function schemas(): array
    {
        $found = ClassDiscovery::getInstance()->discoverByAttribute(AsFluidUrlSchema::class, RecordUrlSchema::class);
        uasort($found, static fn (AsFluidUrlSchema $a, AsFluidUrlSchema $b): int => $b->priority <=> $a->priority);
        $out = [];
        foreach ($found as $class => $attribute) {
            $out[$attribute->key] ??= ['class' => $class, 'label' => $attribute->label instanceof Translatable ? $attribute->label->translate() : $attribute->label];
        }

        return $out;
    }

    /** @return array<string, array{schema: string, options: array<string, scalar|null>}> table or table@page => choice */
    public static function choices(): array
    {
        return (array) FluidAddon::instance()->getConfig(self::CONFIG, []);
    }

    /** Schema object with stored values (null = unknown schema) */
    public static function schema(string $key, array $options = []): ?RecordUrlSchema
    {
        $class = self::schemas()[$key]['class'] ?? null;
        if (null === $class) {
            return null;
        }
        $schema = new $class();
        foreach ($options as $name => $value) {
            if (property_exists($schema, (string) $name)) {
                try {
                    $schema->$name = $value;
                } catch (TypeError) {
                    // the schema has changed since: keep its default
                }
            }
        }

        return $schema;
    }

    public static function saveChoice(string $key, string $schemaKey, RecordUrlSchema $schema): void
    {
        $options = array_filter(get_object_vars($schema), static fn (mixed $v): bool => null === $v || is_scalar($v));
        self::store([...self::choices(), $key => ['schema' => $schemaKey, 'options' => $options]]);
    }

    public static function removeChoice(string $key): void
    {
        $choices = self::choices();
        unset($choices[$key]);
        self::store($choices);
    }

    private static function store(array $choices): void
    {
        FluidAddon::instance()->setConfig(self::CONFIG, $choices);
        self::$stored = null;
        Cache::delete();   // rendered content contains the old addresses
    }

    /** @return array<string, RecordUrl> */
    private static function stored(): array
    {
        if (null === self::$stored) {
            self::$stored = [];
            foreach (self::choices() as $key => $choice) {
                if (null !== ($schema = self::schema((string) ($choice['schema'] ?? ''), (array) ($choice['options'] ?? [])))) {
                    self::$stored[$key] = $schema->recordUrl();
                }
            }
        }

        return self::$stored;
    }

    /** @return array<string, RecordUrl> */
    private static function registered(): array
    {
        if (null === self::$registered) {
            self::$registered = [];
            foreach (ClassDiscovery::getInstance()->discoverByAttribute(AsFluidRecordUrl::class) as $class => $attribute) {
                if (is_a($class, RecordUrl::class, true)) {
                    self::$registered[$attribute->table] ??= new $class();
                }
            }
        }

        return self::$registered;
    }
}
