<?php

namespace Klxm\Fluid\Extension;

use Attribute;
use Redaxo\Core\Translation\Translatable;

/**
 * Optional at a meta schema of the core (`#[AsMetaSchema(MetaEntity::Article)]` or `MetaEntity::Category`): how fluid
 * shows it in the page settings on the website. Without this attribute fluid shows every article and category schema
 * under the name of its addon.
 *
 *     #[AsMetaSchema(MetaEntity::Article)]
 *     #[AsFluidPanel(label: new Translatable('blog_post'), permission: 'blog[]', order: 30)]
 *     final class PostMeta extends MetaSchema { … }
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsFluidPanel
{
    public function __construct(
        public string|Translatable|null $label = null,
        public ?string $permission = null,
        public int $order = 100,
        public bool $hidden = false,
    ) {}
}
