<?php

namespace Klxm\Fluid\RecordUrl;

/**
 * Addresses of records, set by the project in Project::configure():
 *
 *     RecordUrls::$config = new RecordUrlConfig(tables: [
 *         'rex_yf_project' => 'project-id',       // URL profile: parameter of the page's address
 *         'rex_yf_event' => new EventUrl(),        // anything else: own class (RecordUrl)
 *     ]);
 *
 * @api
 */
final readonly class RecordUrlConfig
{
    /** @param array<string, RecordUrl|string> $tables table => profile (parameter name or object) */
    public function __construct(public array $tables = []) {}
}
