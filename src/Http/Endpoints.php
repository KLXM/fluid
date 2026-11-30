<?php

namespace Klxm\Fluid\Http;

use Redaxo\Core\ClassDiscovery;
use Redaxo\Core\Core;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Yakamara\YRewrite\YRewrite;

use function header;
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
    #[AsExtension('PACKAGES_INCLUDED', ExtensionLevel::Early)]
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
                YRewrite::init();   // addresses in the answer; yrewrite itself may come later
                [$entry['class'], $entry['method']]($rest);
            }
        }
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
