<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Data;

use Spatie\LaravelData\Data;

final class DocumentAcceptanceContinuationData extends Data
{
    public function __construct(public ?string $path) {}

    public static function forPath(?string $path): self
    {
        // Redirect only to a local path. Browsers also interpret backslashes as slashes.
        $safe = is_string($path)
            && str_starts_with($path, '/')
            && ! str_starts_with($path, '//')
            && ! str_contains($path, '\\')
            && preg_match('/[\x00-\x20\x7f]/', $path) === 0;

        return new self($safe ? $path : null);
    }
}
