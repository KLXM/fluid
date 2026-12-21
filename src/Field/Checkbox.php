<?php

namespace Klxm\Fluid\Field;

use Attribute;
use Redaxo\Core\Form\Field\Checkbox as CoreCheckbox;
use Redaxo\Core\View\Renderable;

/**
 * Core field (`Checkbox`) with the additions of fluid – all additional parameters are optional, without them
 * it behaves exactly like the core field (see docs/entwickler.md, „Felder“).
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
class Checkbox extends CoreCheckbox implements FluidField
{
    /**
     * @param 'half'|null $width fluid: half width in the form
     * @param list<string>|null $variants fluid: only in these displays of the block
     * @param bool $switch shows the checkbox as a switch (core), for settings that are turned on or off
     */
    public function __construct(
        string|Renderable $label,
        string|Renderable|null $note = null,
        bool $required = false,
        ?string $key = null,
        public readonly ?string $width = null,
        /** @var list<string>|null */
        public readonly ?array $variants = null,
        bool $switch = false,
    ) {
        parent::__construct($label, $note, $required, $key, switch: $switch);
    }

    public function fluid(): array
    {
        return array_filter(['width' => $this->width, 'variants' => $this->variants], static fn ($v) => null !== $v);
    }
}
