<?php

namespace Klxm\Fluid\RecordUrl;

use Redaxo\Core\Content\Article;

/**
 * Address of the records of a table, provided by a rewriter (URL addon, yrewrite, own code). fluid does not rewrite:
 * without a profile a record has the address `{page}?eintrag={id}`.
 *
 * Provisional until there is a general solution for REDAXO 6, preferably the URL addon.
 *
 * @experimental
 */
interface RecordUrl
{
    /** Address of the record; null = fluid's default */
    public function url(RecordRef $record): ?string;

    /** ID of the record the current request shows on this page (after the rewriter resolved the address); null = none */
    public function current(Article $article): ?int;
}
