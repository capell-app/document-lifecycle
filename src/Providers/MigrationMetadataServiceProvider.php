<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\ServiceProvider;
use Override;

final class MigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/document-lifecycle', __DIR__ . '/../../database/migrations', [
                '2026_05_10_190868_01_create_document_lifecycle_documents_table' => 'document_lifecycle_documents',
                '2026_05_10_190868_02_create_document_lifecycle_publications_table' => 'document_lifecycle_publications',
                '2026_05_10_190868_03_extend_legal_acceptances_for_document_lifecycle' => 'legal_acceptances',
            ]);
        });
    }
}
