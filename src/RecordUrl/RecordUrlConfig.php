<?php

namespace Klxm\Fluid\RecordUrl;

/**
 * Addresses of records, set by the project in Project::configure(). fluid does not rewrite – this tells it which
 * addresses a rewriter (URL addon, Virtual URLs, own code) gives the records of a table:
 *
 *     RecordUrls::$config = new RecordUrlConfig(tables: [
 *         'rex_yf_project' => 'project-id',                              // key of a URL profile (parameter)
 *         'rex_yf_news' => new RecordUrlPattern('{page}/news/{slug}', current: …),   // trigger in the path
 *         'rex_yf_event' => new EventUrl(),                              // own class (RecordUrl) or RecordUrlCallback
 *         'rex_yf_event@12' => 'event-id',                               // only on page 12
 *     ]);
 *
 * Without an entry: `{page}?eintrag={id}`. Addons use {@see AsFluidRecordUrl}; the project's entry wins.
 *
 * Provisional until there is a general solution for REDAXO 6, preferably the URL addon.
 *
 * @experimental
 */
final readonly class RecordUrlConfig
{
    /** @param array<string, RecordUrl|string> $tables table or table@page => profile */
    public function __construct(public array $tables = []) {}
}
