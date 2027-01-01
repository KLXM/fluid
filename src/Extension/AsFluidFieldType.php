<?php

namespace Klxm\Fluid\Extension;

use Attribute;

/**
 * Field type of another addon in fluid elements: a field attribute of the core that fluid does not know itself
 * (e.g. `Klxm\DataPicker\Field\DataPicker`) gets its own control in the sidebar and in the backend.
 *
 * The class behind it needs no fluid class (without fluid the attribute is simply never read) and has three static
 * methods:
 *
 *     public static function schema(\Redaxo\Core\Form\Field\Field $field): array   // settings for control() and normalize()
 *     public static function control(array $field, mixed $value, string $name, string $id, bool $backend): string
 *     public static function normalize(array $field, mixed $value): mixed          // submitted value → stored value
 *
 * `control()` returns the HTML of the control; `$id` belongs on the element the label points to. `normalize()` must
 * check the submitted value – fluid stores what it returns. Scripts come through FLUID_EDITOR_CONFIG (`scripts`).
 *
 * See docs/erweiterungs-api.md.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsFluidFieldType
{
    /**
     * @param string $key name of the type in the block schema, by convention with the addon's name (`data_picker`)
     * @param class-string $field field attribute class of the core this type renders (subclasses included)
     */
    public function __construct(
        public string $key,
        public string $field,
    ) {}
}
