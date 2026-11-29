<?php

namespace Klxm\Fluid\Data;

use DateTimeImmutable;
use Override;
use Yakamara\YForm\Data\Query;
use Yakamara\YForm\Data\Record;
use Yakamara\YForm\Field\Choice;
use Yakamara\YForm\Table\Table;

// Only with YForm (fluid also runs without it)
if (!class_exists(Choice::class)) {
    return;
}

/**
 * YForm field „Status“ for any table: draft or online – visitors only see online entries (data list, detail view,
 * sitemap, everything that reads via YFormBridge). Editors see drafts in edit mode, marked, and switch the status on
 * the website. With a date field the entry is scheduled: it appears once the date has come.
 *
 *     yield FluidStatus::new('status');                          // draft | online
 *     yield FluidStatus::new('status')->scheduledBy('date');     // … and from the date of the field „date“ on
 *
 * Like the field „Sprache“ (FluidLanguage) it works by itself – no condition needed in the block.
 */
final class FluidStatus extends Choice
{
    public const string DRAFT = 'draft';
    public const string ONLINE = 'online';

    /** Date field: online entries with a date in the future are scheduled */
    public protected(set) ?string $dateField = null;

    #[Override]
    protected function init(): void
    {
        parent::init();
        $this->label('translate:fluid_status');
        $this->options([self::DRAFT => 'translate:fluid_status_draft', self::ONLINE => 'translate:fluid_status_online']);
        $this->default(self::DRAFT);
        $this->required();
        $this->filterable();
    }

    public function scheduledBy(string $dateField): static
    {
        $this->dateField = $dateField;

        return $this;
    }

    /** Status field of a table (first FluidStatus) */
    public static function of(Table $t): ?self
    {
        foreach ($t->getFields() as $f) {
            if ($f instanceof self) {
                return $f;
            }
        }

        return null;
    }

    /** Only entries visitors may see: online, and the date has come */
    public function visible(Query $q): Query
    {
        $q->where($this->name, self::ONLINE);
        if (null !== $this->dateField) {
            $date = $this->dateField;
            $q->whereAny(static fn (Query $g) => $g->whereNull($date)->where($date, '<=', new DateTimeImmutable()));
        }

        return $q;
    }

    /** draft | scheduled | online */
    public function state(Record $r): string
    {
        if (self::ONLINE !== (string) $r->get($this->name)) {
            return 'draft';
        }
        $d = null !== $this->dateField ? $r->get($this->dateField) : null;

        return $d instanceof \DateTimeInterface && $d > new DateTimeImmutable() ? 'scheduled' : 'online';
    }
}
