<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Support;

use Capell\DocumentLifecycle\Data\DocumentPublicationMetadataData;
use Capell\DocumentLifecycle\Models\DocumentPublication;

final class DocumentPublicationSnapshots
{
    public function previous(DocumentPublication $publication): ?DocumentPublication
    {
        return $publication->document
            ->publications()
            ->where('published_at', '<=', $publication->published_at)
            ->where('id', '<', $publication->getKey())
            ->latest('published_at')
            ->latest('id')
            ->first();
    }

    public function content(?DocumentPublication $publication): ?string
    {
        if (! $publication instanceof DocumentPublication || ! $publication->metadata instanceof DocumentPublicationMetadataData) {
            return null;
        }

        $snapshot = $publication->metadata->get('content_snapshot');

        return is_string($snapshot) ? $snapshot : null;
    }
}
