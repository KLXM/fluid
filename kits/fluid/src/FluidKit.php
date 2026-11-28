<?php

namespace Klxm\Fluid\Kit\Fluid;

use Klxm\Fluid\AsFluidKit;
use Klxm\Fluid\Kit;
use Redaxo\Core\Content\Article;
use Klxm\Fluid\Settings;
use Klxm\Fluid\KitHead;
use Klxm\Fluid\Editing;
use Override;
use Redaxo\Core\Filesystem\Url;

use function dirname;

/**
 * Kit „fluid“: breakpoint-free, for many kinds of projects (from KLXM Studio). Base kit all others inherit from.
 * Its assets live in the AddOn under assets/kits/fluid/ and are published with the AddOn.
 */
#[AsFluidKit('fluid', 'Fluid')]
final class FluidKit extends Kit
{
    #[Override]
    public function key(): string
    {
        return self::DEFAULT;
    }

    #[Override]
    public function path(string $file = ''): string
    {
        return dirname(__DIR__) . ('' !== $file ? '/' . $file : '');
    }

    #[Override]
    protected function sourceAsset(string $file): string
    {
        return dirname(__DIR__, 3) . '/assets/kits/fluid/' . $file;
    }

    #[Override]
    protected function publicAssetUrl(string $file): string
    {
        return Url::addonAssets('fluid', 'kits/fluid/' . $file);
    }

    #[Override]
    protected function publish(): void
    {
        // published by the core with the AddOn's assets
    }

    #[Override]
    public function head(Article $article): string
    {
        $design = $this->design();
        $ncss = self::get('native');
        $prefs = KitHead::visitorPreferences() && null !== $ncss;
        $prefsFonts = $prefs && (bool) Settings::get('visitor_prefs_fonts', true);
        // styles of a derived kit (kit.php → 'css') last, so they can override base and element styles of the parent kit
        $css = [$this->assetUrl('css/site.css'), ...$this->designCss(), ...$this->blockCss(Editing::active()), ...$this->kitCss()];
        if ($prefs) {
            $css = [...$css, $ncss->assetUrl('ncss/components/preferences.css'), ...($prefsFonts ? [$ncss->assetUrl('ncss/components/preferences-fonts.css')] : []), $this->assetUrl('css/prefs.css')];
        }
        $h = self::titleTags($article);
        if ($prefs) {
            $h .= self::script($ncss->assetUrl('ncss/js/preferences-early.js')) . self::script($this->assetUrl('js/prefs-theme.js'));
        }
        $h .= self::stylesheets($css) . $design->head($prefs);
        if ($prefs) {
            $h .= self::script($ncss->assetUrl('ncss/js/preferences.js'), true);
        }
        if (!Editing::active()) {
            if ('morph' === ($design->values()['transition'] ?? '')) {
                $h .= self::script($this->assetUrl('js/vt.js'));
            }
            $h .= self::script($this->assetUrl('js/site.js'), true);
            foreach ($this->blockJs() as $js) {
                $h .= self::script($js, true);
            }
            // scripts of NativeCSS (without dependencies) that this kit uses too – only on pages with these features
            foreach (['@tablesort' => 'ncss/js/table-sort.js', '@filter' => 'ncss/js/filter.js'] as $key => $file) {
                if ($this->used($key) && null !== $ncss) {
                    $h .= self::script($ncss->assetUrl($file), true);
                }
            }
        }

        return $h;
    }
}
