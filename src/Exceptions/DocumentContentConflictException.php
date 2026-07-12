<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Exceptions;

use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use LogicException;

final class DocumentContentConflictException extends LogicException
{
    public static function forPublication(Document $document, DocumentPublication $publication): self
    {
        return new self(sprintf(
            'Document [%s] version [%s] has already been published with a different content hash.',
            $document->key,
            $publication->version_label,
        ));
    }
}
