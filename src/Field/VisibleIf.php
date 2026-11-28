<?php

namespace Klxm\Fluid\Field;

use Attribute;

/**
 * Shows the field only under a condition on another field of the same block – a marker next to the field attribute,
 * like the core's `#[Translated]`:
 *
 * ```php
 * #[Choice(label: 'Medium', choices: ['image' => 'Bild', 'video' => 'Video'])]
 * public string $kind = 'image';
 *
 * #[Url(label: 'Video-Adresse')]
 * #[VisibleIf('kind', is: 'video')]
 * public string $video = '';
 *
 * #[Text(label: 'Button-Text')]
 * #[VisibleIf('link')]                       // only once a link is set
 * public string $buttonLabel = '';
 * ```
 *
 * `is`: one value or a list (one of them is enough), `not`: none of these values, `filled`: set or empty (without
 * `is`/`not` the default is „set“). A checkbox counts as set when ticked. Several `#[VisibleIf]` must all hold. In a
 * repeater group the field of the same entry is meant, otherwise the block's field; `variant` is the block's display.
 *
 * Only affects the form: a hidden field keeps its value (switching back and forth loses nothing) and is not required
 * while hidden.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class VisibleIf
{
    /**
     * @param string $field key of the other field (as in the storage: `button_label`, or the property name)
     * @param string|int|bool|list<string|int|bool>|null $is
     * @param string|int|bool|list<string|int|bool>|null $not
     */
    public function __construct(
        public string $field,
        public string|int|bool|array|null $is = null,
        public string|int|bool|array|null $not = null,
        public ?bool $filled = null,
    ) {}

    /** @return array{field: string, is?: list<string>, not?: list<string>, filled?: bool} */
    public function toArray(): array
    {
        $list = static fn (string|int|bool|array $v): array => array_values(array_map(static fn ($x) => true === $x ? '1' : (false === $x ? '' : (string) $x), (array) $v));
        $rule = ['field' => $this->field];
        if (null !== $this->is) {
            $rule['is'] = $list($this->is);
        }
        if (null !== $this->not) {
            $rule['not'] = $list($this->not);
        }
        if (null !== $this->filled || (null === $this->is && null === $this->not)) {
            $rule['filled'] = $this->filled ?? true;
        }

        return $rule;
    }
}
