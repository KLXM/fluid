<?php

namespace Klxm\Fluid\RecordUrl;

use Override;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;

/**
 * The record as parameter of the page's address – the way URL profiles of the URL addon are addressed
 * (`Url::article($page, $language, ['project-id' => 5])`). A rewriter that knows the parameter turns it into a clean
 * address; without one the address works as it is.
 *
 * Provisional until there is a general solution for REDAXO 6, preferably the URL addon.
 *
 * @experimental
 */
final readonly class RecordUrlParam implements RecordUrl
{
    public function __construct(public string $param) {}

    #[Override]
    public function url(RecordRef $record): string
    {
        return Url::article($record->articleId, $record->languageId, [...$record->params, $this->param => $record->id]);
    }

    #[Override]
    public function current(Article $article): ?int
    {
        $id = Request::get($this->param, 'int', 0);

        return $id > 0 ? $id : null;
    }
}
