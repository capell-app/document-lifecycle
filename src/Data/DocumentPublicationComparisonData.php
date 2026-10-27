<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Data;

use Spatie\LaravelData\Data;

final class DocumentPublicationComparisonData extends Data
{
    /** @param list<DocumentPublicationChangeData> $changes */
    public function __construct(
        public readonly string $title,
        public readonly ?string $fromVersion,
        public readonly ?string $fromDate,
        public readonly string $toVersion,
        public readonly ?string $toDate,
        public readonly bool $available,
        public readonly bool $firstPublication,
        public readonly bool $truncated,
        public readonly array $changes,
    ) {}
}
