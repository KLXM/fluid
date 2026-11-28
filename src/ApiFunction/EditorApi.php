<?php

namespace Klxm\Fluid\ApiFunction;

use Klxm\Fluid\Api;
use Override;
use Redaxo\Core\ApiFunction\ApiFunction;
use Redaxo\Core\ApiFunction\AsApiFunction;
use Redaxo\Core\ApiFunction\Result;

/**
 * Transport of the editor API: `{page address}?rex-api-call=fluid&fluid_api={action}` (POST). An API function of the
 * core, so it works with every rewriter. fluid checks login, its own CSRF token, guest mode and edit lock itself
 * ({@see Api::handle()}).
 *
 * @internal
 */
#[AsApiFunction('fluid')]
final class EditorApi extends ApiFunction
{
    protected bool $published = true;
    protected bool $requiresCsrfProtection = false;   // fluid's own token (Api::CSRF), checked in Api::handle()

    #[Override]
    public function execute(): Result
    {
        Api::handle();
    }
}
