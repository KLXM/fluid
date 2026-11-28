<?php

namespace Klxm\Fluid\Extension;

use Attribute;

/**
 * Action of the editor API at a static method – for fluid itself and for other addons:
 *
 *     #[AsFluidApi('glossary.terms', permission: 'glossary[]')]
 *     public static function terms(Article $article, User $user): array { … }
 *
 * The editor calls it with `window.fluid.api('glossary.terms', data)` (POST fields via Request::post()). fluid checks
 * login, CSRF token and guest mode beforehand (guests of the demo never change anything permanently), with
 * `locked: true` also the edit lock of the page, and the permission of the core if given. The returned array goes
 * to the editor as JSON together with the page state. Errors: Klxm\Fluid\ApiError or UserMessageException.
 *
 * See docs/erweiterungs-api.md.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class AsFluidApi
{
    public function __construct(
        public string $action,
        public ?string $permission = null,
        public bool $locked = false,
    ) {}
}
