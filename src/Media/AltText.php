<?php

namespace Klxm\Fluid\Media;

use Klxm\Meta\Alt;
use Redaxo\Core\MediaPool\Media;

use function class_exists;
use function is_string;
use function trim;

/** Alt texts from klxm/meta_extras (optional); without it the title of the medium */
final class AltText
{
    /** '' = decorative, null = none maintained */
    public static function of(Media|string|null $media): ?string
    {
        return class_exists(Alt::class) ? Alt::of($media) : null;
    }

    public static function isDecorative(Media|string|null $media): bool
    {
        return class_exists(Alt::class) && Alt::isDecorative($media);
    }

    /** Value for the alt attribute */
    public static function attribute(Media|string|null $media): string
    {
        if (class_exists(Alt::class)) {
            return Alt::attribute($media);
        }
        $media = is_string($media) ? Media::get($media) : $media;

        return trim((string) $media?->title);
    }
}
