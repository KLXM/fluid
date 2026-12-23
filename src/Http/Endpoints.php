<?php

namespace Klxm\Fluid\Http;

use Redaxo\Core\Addon\ExtensionPoint\AddonsBooted;
use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;
use Redaxo\Core\Language\Language;
use Yakamara\YRewrite\Domain;
use Yakamara\YRewrite\YRewrite;

use function class_exists;
use function header;
use function is_array;
use function ltrim;
use function rawurldecode;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/** Dispatches {@see AsFluidEndpoint} before yrewrite resolves the address */
final class Endpoints
{
    /** @internal */
    #[AsExtension(AddonsBooted::class, ExtensionLevel::Early)]
    public static function run(): void
    {
        if (!Core::isFrontend() || !Core::hasRequest()) {
            return;
        }
        $request = Core::getRequest();
        $path = '/' . trim(rawurldecode($request->getPathInfo()), '/');
        foreach (ClassDiscovery::getInstance()->discoverByMethodAttribute(AsFluidEndpoint::class) as $entry) {
            $endpoint = $entry['attribute'];
            if (!$entry['isStatic']) {
                continue;
            }
            $rest = self::rest($endpoint->path, $path) ?? (null !== $endpoint->param && $request->query->has($endpoint->param) ? '' : null);
            if (null !== $rest) {
                if (class_exists(YRewrite::class)) {
                    YRewrite::init();   // addresses in the answer; yrewrite itself may come later
                }
                [$entry['class'], $entry['method']]($rest);
            }
        }
    }

    /**
     * yrewrite knows no page `index.php` and answers 404 – but the front controller is the address of API functions
     * (`index.php?rex-api-call=…`, e.g. subtitles, cookie consent): it is the start page.
     *
     * @internal
     */
    #[AsExtension('YREWRITE_PREPARE')]
    public static function frontController(ExtensionPoint $ep): mixed
    {
        $domain = $ep->getParam('domain');
        if ('index.php' !== $ep->getParam('url') || !$domain instanceof Domain || is_array($ep->subject)) {
            return $ep->subject;
        }

        return ['article_id' => $domain->getStartId(), 'clang' => Language::getCurrentId()];
    }

    /**
     * Sends a response and ends the request.
     *
     * @param list<string> $headers
     */
    public static function respond(string $body, string $type, array $headers = []): never
    {
        header('Content-Type: ' . $type);
        foreach ($headers as $h) {
            header($h);
        }
        echo $body;
        exit;
    }

    private static function rest(string $match, string $path): ?string
    {
        if (!str_ends_with($match, '*')) {
            return $path === $match ? '' : null;
        }
        $prefix = substr($match, 0, -1);

        return str_starts_with($path, $prefix) ? ltrim(substr($path, strlen($prefix)), '/') : null;
    }
}
