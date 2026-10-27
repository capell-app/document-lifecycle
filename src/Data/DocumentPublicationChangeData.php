<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Data;

use Spatie\LaravelData\Data;

final class DocumentPublicationChangeData extends Data
{
    public function __construct(
        public readonly int $line,
        public readonly ?string $before,
        public readonly ?string $after,
    ) {}
}
