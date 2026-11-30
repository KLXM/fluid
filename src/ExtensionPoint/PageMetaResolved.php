<?php

namespace Klxm\Fluid\ExtensionPoint;

use Klxm\Fluid\Seo\PageMeta;
use Redaxo\Core\Content\Article;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

/**
 * Data of the page head (subject), from yrewrite's fields and what the page shows – return the changed object.
 *
 * @extends ExtensionPoint<PageMeta>
 */
final class PageMetaResolved extends ExtensionPoint
{
    public function __construct(PageMeta $meta, public readonly Article $article)
    {
        parent::__construct(self::class, $meta);
    }
}
