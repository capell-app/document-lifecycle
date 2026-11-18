<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Data;

use Spatie\LaravelData\Data;

/**
 * The person an acceptance link was issued to. It travels encrypted inside a
 * signed URL, so the recipient can neither read nor change it.
 */
final class DocumentAcceptanceLinkData extends Data
{
    public function __construct(
        public string $documentKey,
        public string $acceptorType,
        public int|string $acceptorId,
        public string $subjectType,
        public int|string $subjectId,
        public ?int $siteId,
        public int $expiresAt,
        // Null preserves the visitor bearer flow; a guard binds a gate link to its current user.
        public ?string $authenticatedGuard = null,
    ) {}
}
