<?php

namespace Klxm\Fluid\RecordUrl;

use Klxm\Fluid\Data\Detail;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\Http\Request;

use function is_a;
use function is_string;

/**
 * Profiles for the addresses of records: the project's configuration, then classes with {@see AsFluidRecordUrl}.
 *
 * @api
 */
final class RecordUrls
{
    public static ?RecordUrlConfig $config = null;

    /** @var array<string, RecordUrl>|null */
    private static ?array $registered = null;

    /** Profile of a table, on a page: an entry `table@page` wins over the table's */
    public static function for(string $table, int $articleId = 0): ?RecordUrl
    {
        $tables = (self::$config->tables ?? []) + self::registered();
        $profile = $tables[$table . '@' . $articleId] ?? $tables[$table] ?? null;

        return is_string($profile) ? new RecordUrlParam($profile) : $profile;
    }

    /**
     * The record as `?eintrag=`, where everything in fluid reads it – once the rewriter has resolved the address.
     *
     * @internal
     */
    #[AsExtension('PACKAGES_INCLUDED', ExtensionLevel::Late)]
    public static function resolve(): void
    {
        if (!Core::isFrontend() || !Core::hasRequest() || Request::get(Detail::PARAM, 'int', 0) > 0
            || [] === (self::$config->tables ?? []) && [] === self::registered()) {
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
