<?php

namespace Klxm\Fluid;

use Redaxo\Core\Addon\ExtensionPoint\AddonsBooted;
use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionLevel;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleHandler;
use Redaxo\Core\Content\Template;
use Redaxo\Core\Core;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Http\Request;
use Redaxo\Core\Http\Response;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Security\CsrfToken;
use Redaxo\Core\Translation\I18n;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

use function Redaxo\Core\View\escape;

/**
 * First steps: as long as there is no start page, the website shows this page instead of an error.
 * Admins (with backend login) create an empty start page or the example pages here, visitors see
 * „Diese Website wird gerade eingerichtet“ (503).
 *
 * @internal
 */
final class Welcome
{
    private const string CSRF = 'fluid_welcome';

    /** No start page yet (fresh installation): „Erste Schritte“ instead of an error – endpoints (sitemap, proxy …) stay reachable */
    public static function boot(): void
    {
        if (!Core::isFrontend()) {
            return;
        }
        // after the endpoints (Http\Endpoints), before yrewrite resolves the address
        Extension::register(AddonsBooted::class, static function (): void {
            if (self::needed() && '' === Request::get('rex-api-call', 'string', '')) {
                self::handle();
            }
        }, ExtensionLevel::Early);
    }

    public static function needed(): bool
    {
        return null === Article::getSiteStartArticle();
    }

    public static function handle(): never
    {
        $user = Editing::user();
        $admin = (bool) $user?->admin;
        $msg = '';
        if ($admin && 'POST' === Core::getRequest()->getMethod()) {
            if (!CsrfToken::factory(self::CSRF)->isValid()) {
                $msg = I18n::rawMsg('fluid_welcome_session');
            } else {
                try {
                    'demo' === Request::post('start', 'string', '') && Console\DemoCommand::available() ? self::demo() : self::blank();
                    while (ob_get_level()) {
                        ob_end_clean();
                    }
                    header('Location: ' . Core::getRequest()->getBasePath() . '/?' . Editing::PARAM . '=1', true, 303);
                    exit;
                } catch (Throwable $e) {
                    $msg = I18n::rawMsg('fluid_welcome_failed', $e->getMessage());
                }
            }
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        http_response_code($admin ? 200 : 503);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        if (!$admin) {
            header('Retry-After: 3600');
        }
        $name = escape(Settings::name() ?: 'REDAXO');
        $demo = Console\DemoCommand::available();
        $backend = escape(Url::backendController());
        $body = $admin
            ? '<h1>' . I18n::msg('fluid_welcome_title') . '</h1><p>' . I18n::msg('fluid_welcome_intro') . '</p>'
                . ('' !== $msg ? '<p class="err">' . escape($msg) . '</p>' : '')
                . '<form method="post">' . CsrfToken::factory(self::CSRF)->getHiddenField()
                . '<button name="start" value="blank" class="primary">' . I18n::msg('fluid_welcome_blank') . '</button>'
                . ($demo ? '<button name="start" value="demo">' . I18n::msg('fluid_welcome_demo') . '</button>' : '') . '</form>'
                . '<p class="small">' . I18n::msg($demo ? 'fluid_welcome_help' : 'fluid_welcome_help_core') . '</p>'
            : '<h1>' . $name . '</h1><p>Diese Website wird gerade eingerichtet.</p>'
                . '<p class="small"><a href="' . $backend . '">Anmelden</a></p>';
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . $name . '</title><style nonce="' . \Redaxo\Core\View\escape(Response::getNonce()) . '">'
            . 'body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.55 system-ui,sans-serif;background:#f6f7fb;color:#1c1d26}'
            . 'main{max-width:34rem;margin:1rem;padding:2.25rem;background:#fff;border-radius:16px;box-shadow:0 10px 40px rgb(20 20 50/.08)}'
            . 'h1{margin:0 0 .5rem;font-size:1.6rem;letter-spacing:-.01em}form{display:flex;flex-wrap:wrap;gap:.6rem;margin:1.25rem 0}'
            . 'button{font:inherit;font-weight:600;padding:.7rem 1.1rem;border-radius:10px;border:1px solid #c9cbe0;background:#fff;color:#1c1d26;cursor:pointer}'
            . 'button.primary{background:#4f46e5;border-color:#4f46e5;color:#fff}.small{font-size:.875rem;color:#55576a}.err{color:#b42318}code{font-size:.85em}'
            . 'a{color:#4338ca}</style></head><body><main>' . $body . '</main></body></html>';
        exit;
    }

    /** Empty start page with the kit fluid: online, start page and error page, working version on */
    private static function blank(): void
    {
        Core::setConfig('article_work_version', true);
        // Template „fluid“ of a kit (fluid_plus: FluidTemplate, styled by the kit); fluid alone: the project's default template
        $template = Template::exists('fluid') ? 'fluid' : Template::getDefaultKey();
        if (null === $template) {
            throw new RuntimeException(I18n::rawMsg('fluid_welcome_no_template'));
        }
        $id = ArticleHandler::add(['category_id' => null, 'priority' => 1, 'name' => I18n::rawMsg('fluid_page_home'), 'template' => $template])->id;
        foreach (Language::getAll() as $l) {
            ArticleHandler::changeStatus($id, $l->id, 1);
        }
        Core::setConfig('start_article_id', $id);
        Core::setConfig('notfound_article_id', $id);
        Activity::log('page_add', $id, I18n::rawMsg('fluid_welcome_log'));
    }

    private static function demo(): void
    {
        $out = new BufferedOutput();
        $cmd = new Console\DemoCommand();
        $code = $cmd->run(new ArrayInput(['--set' => 'redaxo6']), $out);
        if (0 !== $code) {
            throw new RuntimeException(trim(strip_tags($out->fetch())) ?: I18n::rawMsg('fluid_welcome_demo_failed'));
        }
    }
}
