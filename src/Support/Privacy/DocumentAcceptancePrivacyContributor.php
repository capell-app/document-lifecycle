<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Support\Privacy;

use Capell\Core\Contracts\Privacy\PrivacySubjectEraser;
use Capell\Core\Contracts\Privacy\PrivacySubjectExporter;
use Capell\Core\Data\Privacy\PrivacyErasureReceiptData;
use Capell\Core\Data\Privacy\PrivacyExportSectionData;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\DocumentLifecycle\Actions\BuildDocumentAcceptancePrivacyExportAction;
use Capell\DocumentLifecycle\Actions\MinimiseDocumentAcceptancePrivacyDataAction;
use Illuminate\Database\Eloquent\Model;
use Override;

final class DocumentAcceptancePrivacyContributor implements PrivacySubjectEraser, PrivacySubjectExporter
{
    #[Override]
    public function contributor(): string
    {
        return 'document-lifecycle';
    }

    #[Override]
    public function supports(PrivacySubject $subject): bool
    {
        return $subject->model instanceof Model;
    }

    #[Override]
    public function export(PrivacySubject $subject): PrivacyExportSectionData
    {
        return new PrivacyExportSectionData($subject->model instanceof Model ? BuildDocumentAcceptancePrivacyExportAction::run($subject->model) : []);
    }

    #[Override]
    public function erase(PrivacySubject $subject, PrivacyErasureMode $mode): PrivacyErasureReceiptData
    {
        return new PrivacyErasureReceiptData(
            contributor: $this->contributor(),
            mode: PrivacyErasureMode::Anonymize,
            affectedRecords: $subject->model instanceof Model ? MinimiseDocumentAcceptancePrivacyDataAction::run($subject->model) : 0,
        );
    }

    #[Override]
    public function retainsSuppressionMarker(): bool
    {
        return false;
    }
}
