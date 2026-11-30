<?php

namespace Klxm\Fluid;

/**
 * Live updates (presence of editors, live elements), set by the project in Project::configure():
 *
 *     Live::$config = new LiveConfig(stream: true);
 *
 * @api
 */
final readonly class LiveConfig
{
    /**
     * @param bool $stream keep a connection open per tab (updates within a second). Every open connection occupies a PHP
     *     process for up to 20 seconds – only with a large PHP-FPM pool (pm.max_children), otherwise pages and images wait
     * @param int $poll seconds between two requests without open connections
     */
    public function __construct(
        public bool $stream = false,
        public int $poll = 10,
    ) {}
}
