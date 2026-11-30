<?php

namespace Klxm\Fluid\RecordUrl;

use Attribute;
use Redaxo\Core\Translation\Translatable;

/**
 * Kind of address that can be chosen per table in the backend (fluid → Adressen) – at a class implementing
 * {@see RecordUrlSchema}, e.g. by an addon with a rewriter:
 *
 *     #[AsFluidUrlSchema('url.profile', 'URL-Profil')]
 *     final class ProfileSchema implements RecordUrlSchema { … }
 *
 * Provisional until there is a general solution for REDAXO 6, preferably the URL addon.
 *
 * @experimental
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsFluidUrlSchema
{
    /** @param string $key unique name, by convention with the addon's name in front */
    public function __construct(
        public string $key,
        public string|Translatable $label,
        public int $priority = 0,
    ) {}
}
