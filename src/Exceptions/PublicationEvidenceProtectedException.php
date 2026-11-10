<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Exceptions;

use LogicException;

/**
 * Published document text and the acceptances recorded against it are legal
 * evidence: what someone agreed to must stay provable, so it is never rewritten
 * or removed in place.
 */
final class PublicationEvidenceProtectedException extends LogicException
{
    public static function documentHasPublications(string $documentKey): self
    {
        return new self(sprintf('Document [%s] has published versions and cannot be deleted. Archive it instead.', $documentKey));
    }

    public static function documentKeyLocked(string $documentKey): self
    {
        return new self(sprintf('Document [%s] has published versions; its key links recorded acceptances and cannot change.', $documentKey));
    }

    public static function publicationImmutable(): self
    {
        return new self('A published document version cannot be changed or deleted. Publish a new version instead.');
    }

    public static function acceptanceImmutable(): self
    {
        return new self('A recorded acceptance cannot be changed or deleted. Only its personal request data (hashed IP address, hashed user agent and metadata) may be cleared when its retention period ends.');
    }

    public static function noPublication(string $documentKey): self
    {
        return new self(sprintf('Document [%s] has no published version, so there is no text to record an acceptance against. Publish it first.', $documentKey));
    }
}
