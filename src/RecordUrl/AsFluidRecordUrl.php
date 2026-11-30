<?php

namespace Klxm\Fluid\RecordUrl;

use Attribute;

/**
 * Addresses of a table's records, at a class implementing {@see RecordUrl} (constructor without arguments):
 *
 *     #[AsFluidRecordUrl('rex_yf_project')]
 *     final class ProjectUrl implements RecordUrl { … }
 *
 * Provisional until there is a general solution for REDAXO 6, preferably the URL addon.
 *
 * @experimental
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsFluidRecordUrl
{
    /** @param string $table table, or table@page for one page only */
    public function __construct(public string $table) {}
}
