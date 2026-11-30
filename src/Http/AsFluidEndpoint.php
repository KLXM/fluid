<?php

namespace Klxm\Fluid\Http;

use Attribute;

/**
 * Address of a service (live updates, map proxy, MCP …) answered before the pages – on a static method
 * `fn (string $rest): void` that ends the request itself (otherwise it continues with the pages). Not for pages:
 * their addresses belong to yrewrite.
 *
 *     #[AsFluidEndpoint('/fluid-live')]                    exactly this path
 *     #[AsFluidEndpoint('/proxy/*')]                       prefix, the rest comes as $rest
 *     #[AsFluidEndpoint('/mcp', param: 'mcp')]             path or parameter ?mcp=…
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class AsFluidEndpoint
{
    public function __construct(
        public string $path,
        public ?string $param = null,
    ) {}
}
