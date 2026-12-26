<?php

namespace Klxm\Fluid\Extension;

use Klxm\Fluid\Form\FieldForm;
use ReflectionClass;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleHandler;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Content\CategoryHandler;
use Redaxo\Core\Form\Field\Checkbox;
use Redaxo\Core\Form\Field\Choice;
use Redaxo\Core\Form\Field\DatePicker;
use Redaxo\Core\Form\Field\DateTimePicker;
use Redaxo\Core\Form\Field\Email;
use Redaxo\Core\Form\Field\Field;
use Redaxo\Core\Form\Field\MediaPicker;
use Redaxo\Core\Form\Field\Number;
use Redaxo\Core\Form\Field\Textarea;
use Redaxo\Core\Form\Field\TimePicker;
use Redaxo\Core\Form\Field\Url;
use Redaxo\Core\MetaInfo\MetaContext;
use Redaxo\Core\MetaInfo\MetaEntity;
use Redaxo\Core\MetaInfo\MetaField;
use Redaxo\Core\MetaInfo\MetaSchema;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\Translation\Translatable;
use Redaxo\Core\View\Renderable;
use Stringable;
use Throwable;

use function array_filter;
use function array_values;
use function count;
use function is_array;
use function is_bool;
use function is_scalar;
use function is_string;
use function spl_object_id;
use function preg_replace;
use function trim;
use function str_replace;
use function usort;

/**
 * Panels in the page settings on the website: the meta schemas of the core for articles and categories
 * (`#[AsMetaSchema]`), from any addon or the project. Shown with fluid's form fields, saved through the handlers of
 * the core (so all extension points of the core run). Fine tuning per schema: {@see AsFluidPanel}.
 *
 * Field types shown on the website: text, text area, checkbox, choice, number, e-mail, URL, date, time, media.
 * Other fields stay in the backend form of the core.
 *
 * @phpstan-type Panel array{key: string, class: class-string<MetaSchema>, entity: MetaEntity, label: string, fields: list<array<string, mixed>>, values: array<string, mixed>, meta: array<string, MetaField>}
 */
final class Panels
{
    public const string PARAM = 'panel';

    /** @return list<Panel> */
    public static function forArticle(Article $article, ?User $user): array
    {
        if (null === $user) {
            return [];
        }
        $category = Category::get($article->categoryId ?? 0);
        $targets = [[MetaEntity::Article, $article, new MetaContext(MetaEntity::Article, $article, $category)]];
        if ($article->isStartArticle() && null !== ($own = Category::get($article->id, $article->languageId))) {
            $targets[] = [MetaEntity::Category, $own, new MetaContext(MetaEntity::Category, $own, Category::get($own->parentId ?? 0))];
        }
        $out = [];
        foreach ($targets as [$entity, $subject, $context]) {
            foreach (MetaSchema::getSchemas($entity) as $class) {
                $attr = (new ReflectionClass($class)->getAttributes(AsFluidPanel::class)[0] ?? null)?->newInstance();
                if (true === $attr?->hidden || (null !== $attr?->permission && !$user->admin && !$user->hasPerm($attr->permission))) {
                    continue;
                }
                try {
                    $values = $class::of($subject);
                } catch (Throwable) {
                    continue;   // columns not created yet (before migrate)
                }
                $fields = [];
                $data = [];
                $meta = [];
                foreach (MetaSchema::fieldsOf($class) as $f) {
                    if (!$class::isFieldAllowed($f->property, $context) || null === ($field = self::field($f))) {
                        continue;
                    }
                    $key = $f->definition->key;
                    $fields[] = $field;
                    $meta[$key] = $f;
                    $data[$key] = self::toForm($f->definition->getValue($values));
                }
                if ([] !== $fields) {
                    $out[] = ['key' => str_replace('\\', '.', $class), 'class' => $class, 'entity' => $entity, 'label' => self::label($attr?->label, $class),
                        'fields' => $fields, 'values' => $data, 'meta' => $meta, 'order' => $attr->order ?? 100];
                }
            }
        }
        usort($out, static fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return $out;
    }

    /** HTML of all panels for the page settings form */
    public static function render(Article $article, ?User $user): string
    {
        $h = '';
        foreach (self::forArticle($article, $user) as $p) {
            // same accordion as the SEO groups; open when it holds a value
            $open = [] !== array_filter($p['values'], static fn (mixed $v): bool => null !== $v && '' !== $v && false !== $v && '0' !== $v && 0 !== $v && [] !== $v);
            $h .= '<details class="blocks-form__sec" data-panel="' . \Redaxo\Core\View\escape($p['key']) . '"' . ($open ? ' open' : '') . '><summary>' . \Redaxo\Core\View\escape($p['label']) . '</summary><div class="blocks-form__sec-body">'
                . FieldForm::standalone($p['fields'], $p['values'], self::PARAM . '[' . $p['key'] . ']') . '</div></details>';
        }

        return $h;
    }

    /**
     * Save the posted panel values (page settings form) through the handlers of the core.
     *
     * @param array<string, mixed> $posted panel key => field key => raw value
     */
    public static function save(Article $article, ?User $user, array $posted): void
    {
        $byEntity = [];
        foreach (self::forArticle($article, $user) as $p) {
            $raw = is_array($posted[$p['key']] ?? null) ? $posted[$p['key']] : [];
            foreach ($p['meta'] as $key => $f) {
                $value = $raw[$key] ?? null;
                if ($f->definition->field instanceof Checkbox) {
                    $value = !empty($value) ? '1' : '';
                }
                $byEntity[$p['entity']->name][$key] = $f->definition->field->fromRaw(is_scalar($value) || is_array($value) ? (is_bool($value) ? ($value ? '1' : '') : $value) : null, $f->definition->type);
            }
        }
        if ([] !== ($byEntity[MetaEntity::Article->name] ?? [])) {
            ArticleHandler::edit($article->id, $article->languageId, [], $byEntity[MetaEntity::Article->name]);
        }
        if ([] !== ($byEntity[MetaEntity::Category->name] ?? [])) {
            CategoryHandler::edit($article->id, $article->languageId, [], $byEntity[MetaEntity::Category->name]);
        }
    }

    /** fluid's field array for a field of the core – null if the website can't show it */
    private static function field(MetaField $f): ?array
    {
        $field = $f->definition->field;
        $type = match (true) {
            $field instanceof Checkbox => 'bool',
            $field instanceof Textarea => 'textarea',
            $field instanceof Choice => 'select',
            $field instanceof Number => 'number',
            $field instanceof Email => 'email',
            $field instanceof Url => 'url',
            $field instanceof DateTimePicker => 'datetime',
            $field instanceof DatePicker => 'date',
            $field instanceof TimePicker => 'time',
            $field instanceof MediaPicker => 'media',
            $field instanceof \Redaxo\Core\Form\Field\Text => 'text',
            default => null,
        };
        if (null === $type) {
            return null;
        }
        $out = ['name' => $f->definition->key, 'type' => $type, 'label' => self::text($field->label)];
        if (null !== $field->note) {
            $out['help'] = self::text($field->note);
        }
        if ($field->required) {
            $out['required'] = true;
        }
        // groups (#[Fieldset]) as collapsible sections, like in the element forms
        if (null !== ($fs = $f->definition->fieldset) && null !== $fs->legend) {
            $out['group'] = self::text($fs->legend);
            $out['group_id'] = spl_object_id($fs);
        }
        if ($field instanceof Choice) {
            $options = [];
            foreach ($field->choices() as $value => $label) {
                $options[(string) $value] = self::text($label);
            }
            $out['options'] = $options;
        }

        return $out;
    }

    private static function toForm(mixed $value): mixed
    {
        return match (true) {
            is_bool($value) => $value ? 1 : 0,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \Redaxo\Core\MediaPool\Media => $value->fileName,
            default => $value,
        };
    }

    private static function label(string|Translatable|null $label, string $class): string
    {
        if (null === $label && 'Klxm\\Nav\\NavMeta' === $class) {
            return I18n::rawMsg('fluid_panel_navigation');
        }
        if (null !== $label) {
            return self::text($label);
        }
        $short = new ReflectionClass($class)->getShortName();
        $short = str_replace('Meta', '', $short) ?: $short;

        return trim((string) preg_replace('~(?<=[a-z])(?=[A-Z])~', ' ', $short));
    }

    private static function text(mixed $s): string
    {
        return match (true) {
            $s instanceof Translatable => Translatable::text($s),
            $s instanceof Renderable => (string) $s->render(),
            $s instanceof Stringable, is_string($s) => (string) $s,
            default => '',
        };
    }
}
