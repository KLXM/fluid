<?php

namespace Klxm\Fluid;

use Klxm\Fonts\AsFontUsage;
use Klxm\Fonts\Fonts;
use Klxm\Fonts\FontUsage;
use Override;
use Throwable;

use function is_array;
use function strlen;

/**
 * Fonts of the kits for klxm/fonts: kits declare their fonts in design.php (→ fonts, 'fontsource' => id) and never
 * bundle them. Reported are the fonts the website uses – values of the website and of all areas ({@see Area}), the
 * defaults of the active kit and of kits with stored values, fonts with 'always' – plus fonts of the catalog chosen in
 * the style editor ("installed:{id}", kept by the cleanup).
 *
 * @internal
 */
#[AsFontUsage('fluid', label: 'fluid')]
final class KitFonts implements FontUsage
{
    #[Override]
    public function fonts(): array
    {
        $out = [];
        $active = Kit::active()->key();
        foreach (Kit::all() as $key => $kit) {
            $design = $kit->design();
            $fonts = $design->kitFonts();
            $used = $key === $active || is_array(FluidAddon::instance()->getConfig('design.' . $key));
            $sets = $used ? [$design->siteValues(), $design->defaults()] : [];
            foreach (Area::all() as $a) {
                if (isset($a['design'][$key]) && [] !== $a['design'][$key]) {
                    $sets[] = $a['design'][$key];
                }
            }
            $keys = [];
            foreach ($design->tokens() as $n => $t) {
                if ('font' === ($t['type'] ?? '')) {
                    foreach ($sets as $values) {
                        $keys[(string) ($values[$n] ?? '')] = true;
                    }
                }
            }
            if ($used) {
                foreach ($fonts as $k => $f) {
                    if (!empty($f['always'])) {
                        $keys[(string) $k] = true;
                    }
                }
            }
            foreach (array_keys($keys) as $v) {
                $v = (string) $v;
                if (str_starts_with($v, Fonts::PREFIX)) {
                    $out[substr($v, strlen(Fonts::PREFIX))] ??= true;
                } elseif ('' !== (string) ($fonts[$v]['fontsource'] ?? '')) {
                    $id = (string) $fonts[$v]['fontsource'];
                    $out[$id] = self::merge($out[$id] ?? null, $fonts[$v]);
                }
            }
        }

        return $out;
    }

    /**
     * Kit fonts of the given values (style editor: preview and save) – installs what's missing, so the preview shows
     * the font. Only fonts the kit declares; errors are ignored (the stack applies).
     *
     * @param array<string, mixed> $values
     */
    public static function ensureFor(Design $design, array $values): void
    {
        $fonts = $design->kitFonts();
        $want = [];
        foreach ($design->tokens() as $n => $t) {
            $v = (string) ($values[$n] ?? '');
            if ('font' === ($t['type'] ?? '') && '' !== (string) ($fonts[$v]['fontsource'] ?? '')) {
                $id = (string) $fonts[$v]['fontsource'];
                $want[$id] = self::merge($want[$id] ?? null, $fonts[$v]);
            }
        }
        if ([] === $want) {
            return;
        }
        try {
            Fonts::ensure(array_filter($want, is_array(...)));
        } catch (Throwable) {
        }
    }

    /**
     * Two entries of the same font (several kits or tokens) → one requirement.
     *
     * @param array<string, mixed>|true|null $a
     * @param array<string, mixed> $b
     * @return array<string, mixed>
     */
    private static function merge(array|bool|null $a, array $b): array
    {
        $sb = Fonts::spec($b);
        $sa = is_array($a) ? Fonts::spec($a + ['fontsource' => $b['fontsource'] ?? '']) : null;
        if (null === $sb) {
            return is_array($a) ? $a : $b;
        }
        $s = null !== $sa ? Fonts::mergeSpec($sa, $sb) : $sb;

        return ['fontsource' => $s['id'], 'variable' => $s['variable'], 'weights' => $s['weights'], 'styles' => $s['styles'], 'subsets' => $s['subsets'], 'axis' => $s['axis']];
    }
}
