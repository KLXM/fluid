<?php

namespace Klxm\Fluid\RecordUrl;

use Klxm\Fluid\Data\YFormBridge;

use function is_scalar;

/** A record on its detail page, as handed to a {@see RecordUrl} */
final readonly class RecordRef
{
    /** @param array<string, mixed> $params further parameters the address must keep (edit mode, filter …) */
    public function __construct(
        public string $table,
        public int $id,
        public string $title,
        public int $articleId,
        public int $languageId,
        public array $params = [],
    ) {}

    /** Value of a field (reads the record); null = no such field or no text */
    public function field(string $name): ?string
    {
        $table = YFormBridge::table($this->table);
        $record = null !== $table && $table->hasField($name) ? $table::query()->where('id', $this->id)->first() : null;
        $value = $record?->get($name);

        return is_scalar($value) ? (string) $value : null;
    }
}
