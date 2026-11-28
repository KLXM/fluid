<?php

namespace Klxm\Fluid\Extension;

use Attribute;

/**
 * Dialog of another addon at a content: image, video or file – e.g. the image editor or the video editor.
 *
 * The class behind it needs no fluid class (without fluid the attribute is simply never read) and has one method:
 *
 *     public static function config(User $user): ?array
 *
 * It returns null if the user may not use the dialog, otherwise at least `script` (URL of the addon's adapter
 * script) and `actions` – a list of `{key, label, hint?, icon?, needs?}` (`needs: 'ratio'`: only for images with a
 * fixed format). Everything else is handed to the script as `config`. The script registers itself:
 *
 *     window.fluid.registerDialog('image_editor', { async run(action, ctx) { … return result|null; } });
 *
 * `ctx`: `{file, ratio, config, layer, addStyle(url)}`. `layer` is the shadow root of the website editor (null in the
 * backend), `addStyle` puts a stylesheet where the dialog appears. A result other than null means: something changed,
 * fluid reloads preview or element (`result.thumb`: new preview image of a media field).
 *
 * Optional: `public static function thumb(string $file, int $width): ?string` – preview address of the file as it
 * appears on the website (e.g. with the edits of the image editor).
 *
 * See docs/erweiterungs-api.md.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsFluidDialog
{
    /**
     * @param string $key unique name, by convention the addon's (`image_editor`)
     * @param list<string> $targets `image`, `video`, `file`
     * @param string|null $permission permission of the core the user needs (admins always may)
     */
    public function __construct(
        public string $key,
        public array $targets = ['image'],
        public ?string $permission = null,
        public int $priority = 0,
    ) {}
}
