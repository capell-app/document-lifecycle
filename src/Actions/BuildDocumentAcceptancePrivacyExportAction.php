<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Support\Privacy\DocumentAcceptanceSubjectQuery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/** @method static array<string, mixed> run(Model $subject) */
final class BuildDocumentAcceptancePrivacyExportAction
{
    use AsFake;
    use AsObject;

    /** @return array<string, mixed> */
    public function handle(Model $subject): array
    {
        $rows = DocumentAcceptanceSubjectQuery::for($subject)->oldest('id')->get()
            ->map(static fn (DocumentAcceptance $acceptance): array => Arr::only($acceptance->attributesToArray(), [
                'document_key', 'document_version', 'document_hash', 'legal_bundle_version', 'legal_bundle_hash',
                'legal_document_versions', 'accepted_at', 'context', 'metadata',
            ]))->all();

        return $rows === [] ? [] : ['acceptances' => $rows];
    }
}
