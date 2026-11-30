<?php

namespace Klxm\Fluid\RecordUrl;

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
}
