<?php

namespace Klxm\Fluid;

use Redaxo\Core\ExtensionPoint\Extension;
use Redaxo\Core\ExtensionPoint\ExtensionPoint;

use function is_array;
use function is_numeric;
use function is_string;

/**
 * Coordinates „Breite, Länge“ – the location of the website (settings) and its schema.org node.
 *
 * Maps themselves come from the addon klxm/maps (Klxm\Maps\Maps): the field type „geo“ becomes a map picker and
 * kits render maps with it when it is installed. Without it the field stays a plain text field.
 */
final class Geo
{
    /** Is klxm/maps installed (maps, picker, address search)? */
    public static function maps(): bool
    {
        return class_exists(\Klxm\Maps\Maps::class);
    }

    /** Geo coordinates of the website in the organization's schema.org node (start page) */
    public static function boot(): void
    {
        Extension::register('FLUID_STRUCTURED_DATA', static function (ExtensionPoint $ep): array {
            $data = (array) $ep->subject;
            $geo = self::site();
            foreach ((array) ($data['@graph'] ?? []) as $i => $node) {
                if ($geo && ($node['@id'] ?? null) === $ep->getParam('org') && isset($node['address'])) {
                    $data['@graph'][$i]['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => $geo[0], 'longitude' => $geo[1]];
                }
            }

            return $data;
        });
    }

    /**
     * "51.16, 10.45" | ['lat'=>…, 'lng'=>…] → [lat, lng] or null.
     *
     * @return array{0: float, 1: float}|null
     */
    public static function parse(mixed $v): ?array
    {
        if (is_array($v)) {
            $lat = $v['lat'] ?? $v[0] ?? null;
            $lng = $v['lng'] ?? $v['lon'] ?? $v[1] ?? null;
        } elseif (is_string($v) && preg_match('~^\s*(-?\d{1,2}(?:\.\d+)?)\s*[,;]\s*(-?\d{1,3}(?:\.\d+)?)\s*$~', $v, $m)) {
            [$lat, $lng] = [$m[1], $m[2]];
        } else {
            return null;
        }
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }
        $lat = (float) $lat;
        $lng = (float) $lng;
        if (abs($lat) > 85 || abs($lng) > 180 || (0.0 === $lat && 0.0 === $lng)) {
            return null;
        }

        return [round($lat, 6), round($lng, 6)];
    }

    /** @param array{0: float, 1: float}|null $p */
    public static function format(?array $p): string
    {
        $n = static fn (float $f): string => rtrim(rtrim(number_format($f, 6, '.', ''), '0'), '.');

        return $p ? $n($p[0]) . ', ' . $n($p[1]) : '';
    }

    /**
     * Location of the website (Website → Kontakt & Zeiten → „Standort für die Karte“).
     *
     * @return array{0: float, 1: float}|null
     */
    public static function site(): ?array
    {
        return self::parse(Settings::get('geo'));
    }

    /** Postal address of the website in one line */
    public static function siteAddress(): string
    {
        return implode(', ', array_filter([trim((string) Settings::get('street', '')), trim(Settings::get('zip', '') . ' ' . Settings::get('city', ''))]));
    }

    /**
     * Address search for logged-in editors – only with klxm/maps.
     *
     * @return list<array{label: string, lat: float, lng: float}>
     */
    public static function geocode(string $query): array
    {
        return self::maps() ? \Klxm\Maps\Maps::geocode($query) : [];
    }
}
