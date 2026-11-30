<?php

namespace Klxm\Fluid\RecordUrl;

use Closure;
use Klxm\Fluid\Address;
use Override;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Http\Request;

use function array_pad;
use function explode;
use function http_build_query;
use function preg_replace_callback;
use function rawurlencode;
use function rtrim;

/**
 * Address from a pattern, for rewriters with a trigger in the path (Virtual URLs) or other schemes:
 *
 *     new RecordUrlPattern('{page}/projekt/{slug}', current: fn (Article $a) => …id from the rewriter…)
 *
 * Placeholders: `{page}` address of the page without a slash at the end, `{id}`, `{slug}` (title), `{field:url}` (a field of
 * the record as it is). fluid only builds the address – resolving it is the rewriter's task; `current` tells fluid
 * which record it found. A field that is missing or empty gives no address: fluid's default applies.
 *
 * Provisional until there is a general solution for REDAXO 6, preferably the URL addon.
 *
 * @experimental
 */
final readonly class RecordUrlPattern implements RecordUrl
{
    /** @param string|Closure(Article): ?int $current parameter in which the rewriter hands over the ID, or own code */
    public function __construct(
        public string $pattern,
        public string|Closure $current,
    ) {}

    #[Override]
    public function url(RecordRef $record): ?string
    {
        // the page's own query (e.g. index.php?article_id=…) cannot carry a path
        [$page, $query] = array_pad(explode('?', Address::url($record->articleId, $record->languageId), 2), 2, '');
        if ('' !== $query) {
            return null;
        }
        $complete = true;
        $url = (string) preg_replace_callback('~\{(page|id|slug|field:(\w+))\}~', static function (array $m) use ($record, $page, &$complete): string {
            $value = match ($m[1]) {
                'page' => rtrim($page, '/'),
                'id' => (string) $record->id,
                'slug' => Address::slugify($record->title),
                default => rawurlencode($record->field($m[2]) ?? ''),
            };
            if ('' === $value && 'page' !== $m[1]) {
                $complete = false;
            }

            return $value;
        }, $this->pattern);

        return $complete ? $url . ([] !== $record->params ? '?' . http_build_query($record->params) : '') : null;
    }

    #[Override]
    public function current(Article $article): ?int
    {
        if ($this->current instanceof Closure) {
            return ($this->current)($article);
        }
        $id = Request::get($this->current, 'int', 0);

        return $id > 0 ? $id : null;
    }
}
