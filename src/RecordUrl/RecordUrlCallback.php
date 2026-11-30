<?php

namespace Klxm\Fluid\RecordUrl;

use Closure;
use Override;
use Redaxo\Core\Content\Article;

/**
 * Address from own code: `new RecordUrlCallback(url: fn (RecordRef $r) => …, current: fn (Article $a) => …)`.
 *
 * Provisional until there is a general solution for REDAXO 6, preferably the URL addon.
 *
 * @experimental
 */
final readonly class RecordUrlCallback implements RecordUrl
{
    /**
     * @param Closure(RecordRef): ?string $url
     * @param Closure(Article): ?int $current
     */
    public function __construct(
        private Closure $url,
        private Closure $current,
    ) {}

    #[Override]
    public function url(RecordRef $record): ?string
    {
        return ($this->url)($record);
    }

    #[Override]
    public function current(Article $article): ?int
    {
        return ($this->current)($article);
    }
}
