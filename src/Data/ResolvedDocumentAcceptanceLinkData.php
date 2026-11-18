<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Data;

use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Illuminate\Database\Eloquent\Model;
use Spatie\LaravelData\Data;

final class ResolvedDocumentAcceptanceLinkData extends Data
{
    public function __construct(
        public DocumentAcceptanceLinkData $link,
        public Document $document,
        public DocumentPublication $publication,
        public Model $acceptor,
        public Model $subject,
    ) {}
}
