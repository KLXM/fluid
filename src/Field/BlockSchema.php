<?php

namespace Klxm\Fluid\Field;

use Klxm\Fluid\Extension\FieldTypes;
use Klxm\Fluid\Form\Stored;
use Redaxo\Core\Form\Field as Core;
use Redaxo\Core\Form\Fieldset;
use Redaxo\Core\Translation\Translatable;
use Redaxo\Core\View\Renderable;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionProperty;

use function array_filter;
use function array_map;
use function is_array;
use function preg_replace;
use function strtolower;

/**
 * Definition of a block from its class's attributes: #[AsFluidBlock] on the class, core field attributes on the
 * properties (as with every core module; fluid's fields of the same name are subclasses with optional
 * additions, see FluidField). Order: inherited properties first, then those of the class.
 *
 * The result is fluid's field schema (format of Form\FieldForm) – the sidebar, the backend form and
 * on-page editing are built from it. Saving and loading work as in the core (flat per field key).
 *
 * @internal
 */
final class BlockSchema
{
    /**
     * @param class-string $class
     * @return array<string, mixed>
     */
    public static function of(string $class, string $name): array
    {
        $ref = new ReflectionClass($class);
        $block = ($ref->getAttributes(AsFluidBlock::class)[0] ?? null)?->newInstance() ?? new AsFluidBlock();
        $def = ['label' => null !== $block->label ? Translatable::text($block->label) : $name, 'icon' => $block->icon, 'group' => Translatable::text($block->group)];
        foreach (['help' => null !== $block->help ? Translatable::text($block->help) : null, 'requires' => $block->requires, 'background' => $block->background, 'jsonld' => $block->jsonld] as $k => $v) {
            if (null !== $v) {
                $def[$k] = $v;
            }
        }
        $drags = array_map(static fn (array $d) => isset($d['label']) ? ['label' => self::text($d['label'])] + $d : $d, $block->drags);
        foreach (['variants' => self::texts($block->variants), 'variant_help' => self::texts($block->variantHelp), 'drags' => $drags] as $k => $v) {
            if ([] !== $v) {
                $def[$k] = $v;
            }
        }
        if (false !== $block->nestable) {
            $def['nestable'] = $block->nestable;
        }
        if ($block->reload) {
            $def['reload'] = true;
        }
        if (false !== $block->listTemplate) {
            $def['list_template'] = $block->listTemplate;
        }
        $def['fields'] = self::fields($class);

        return $def;
    }

    /**
     * Fields of a class (block or collection entry) as field schema.
     *
     * @param class-string $class
     * @return list<array<string, mixed>>
     */
    public static function fields(string $class): array
    {
        $chain = [];
        for ($c = new ReflectionClass($class); false !== $c; $c = $c->getParentClass()) {
            array_unshift($chain, $c);
        }
        $out = [];
        // groups as in the core form: #[Fieldset] starts one at its property, up to the next (FormSchema)
        $group = null;
        $groups = 0;
        foreach ($chain as $c) {
            foreach ($c->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
                if ($prop->isStatic() || $prop->getDeclaringClass()->getName() !== $c->getName()) {
                    continue;
                }
                $attr = $prop->getAttributes(Core\Field::class, ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
                if (null === $attr || is_a($attr->getName(), Stored::class, true)) {
                    continue;   // not a field property, or internal values (display, section)
                }
                $design = [] !== $prop->getAttributes(Design::class);
                if (null !== ($fs = ($prop->getAttributes(Fieldset::class)[0] ?? null)?->newInstance())) {
                    $group = null === $fs->legend ? null : ['id' => ++$groups, 'legend' => self::text($fs->legend), 'design' => $design];
                }
                $s = self::field($attr->newInstance(), $prop);
                if (null !== $group) {
                    $s['group'] = $group['legend'];
                    $s['group_id'] = $group['id'];
                }
                if (null !== $group ? $group['design'] : $design) {
                    $s['tab'] = 'design';
                }
                $rules = array_map(static fn (ReflectionAttribute $a) => $a->newInstance()->toArray(), $prop->getAttributes(VisibleIf::class));
                if ([] !== $rules) {
                    $s['visible_if'] = $rules;
                }
                $out[] = $s;
            }
        }

        return $out;
    }

    /** Key as in the core: `key`, otherwise the property name in snake_case (`$maxItems` → `max_items`) */
    public static function key(Core\Field $field, string $property): string
    {
        return $field->key ?? strtolower((string) preg_replace('/(?<=[a-z0-9])[A-Z]|(?<=[A-Z])[A-Z](?=[a-z])/', '_$0', $property));
    }

    /** @return array<string, mixed> */
    private static function field(Core\Field $f, ReflectionProperty $prop): array
    {
        // prop: name of the property – the core form expects the input under it (backend, sidebar for modules)
        $s = ['name' => self::key($f, $prop->getName()), 'prop' => $prop->getName(), 'label' => self::text($f->label), 'type' => 'text'];
        if ($f->required) {
            $s['required'] = true;
        }
        if (null !== $f->note) {
            $s['help'] = self::text($f->note);
        }
        $own = $f instanceof FluidField ? $f->fluid() : [];
        // field types of other addons (#[AsFluidFieldType], e.g. klxm/data_picker)
        if (!isset($own['type']) && null !== ($custom = FieldTypes::schema($f))) {
            $own = $custom + $own;
        }
        $s = isset($own['type']) ? $s : match (true) {
            $f instanceof Core\Textarea => ['type' => 'textarea', 'rows' => $f->rows, 'max' => $f->maxLength] + $s,
            $f instanceof Core\Email => ['type' => 'email', 'max' => $f->maxLength] + $s,
            $f instanceof Core\Url => ['type' => 'url', 'max' => $f->maxLength] + $s,
            $f instanceof Core\Text => ['max' => $f->maxLength] + $s,
            $f instanceof Core\Number => ['type' => 'number', 'min' => $f->min, 'max_value' => $f->max, 'step' => $f->step] + $s,
            $f instanceof Core\Checkbox => ['type' => 'bool', 'switch' => $f->switch ?: null] + $s,
            $f instanceof Core\Choice => ['type' => 'select', 'options' => self::texts($f->choices()), 'multiple' => $f->multiple ?: null, 'placeholder' => null !== $f->placeholder ? Translatable::text($f->placeholder) : null] + $s,
            $f instanceof Core\DateTimePicker => ['type' => 'datetime'] + $s,
            $f instanceof Core\DatePicker => ['type' => 'date'] + $s,
            $f instanceof Core\TimePicker => ['type' => 'time'] + $s,
            $f instanceof Core\MediaPicker => ['type' => $f->preview ? 'media' : 'file', 'types' => [] !== $f->types ? $f->types : null, 'multiple' => $f->multiple ?: null] + $s,
            $f instanceof Core\ArticlePicker => ['type' => 'article', 'multiple' => $f->multiple ?: null] + $s,
            $f instanceof Core\Collection => ['type' => 'repeater', 'fields' => self::fields($f->item), 'min_items' => $f->min, 'max_items' => $f->max] + $s,
            default => $s,
        };
        // fluid's additions (width, displays, placeholder, own field type …) override
        $s = $own + $s;
        // default value: the property's default (as in the core)
        $default = $prop->hasDefaultValue() ? $prop->getDefaultValue() : null;
        if (null !== $default && '' !== $default && [] !== $default && !(false === $default && 'bool' === $s['type'])) {
            $s['default'] = $default;
        }

        return array_filter($s, static fn ($v) => null !== $v);
    }

    /** Plain text of a label: given directly, as translation key (Translatable) or as other renderable */
    private static function text(string|Renderable $text): string
    {
        return match (true) {
            $text instanceof Translatable => $text->translate(),
            $text instanceof Renderable => (string) $text->render(),
            default => $text,
        };
    }

    /**
     * Labels of a list (variants, choices – also grouped) as plain text.
     *
     * @param array<array-key, mixed> $labels
     * @return array<array-key, mixed>
     */
    private static function texts(array $labels): array
    {
        return array_map(static fn ($l) => match (true) {
            is_array($l) => self::texts($l),
            $l instanceof Translatable => $l->translate(),
            default => $l,
        }, $labels);
    }
}
