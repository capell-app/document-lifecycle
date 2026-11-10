# Document Lifecycle reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/document-lifecycle`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Document Lifecycle is an **Available**, **Schema-owning** Capell package in the **Capell Publishing** product group. It ships as `capell-app/document-lifecycle` and extends these surfaces: admin, console.

- Status: Available
- Tier: premium
- Bundle: publishing
- Composer package: `capell-app/document-lifecycle`
- Namespace: `Capell\DocumentLifecycle`
- Theme key: not applicable

## Technical Shape

### Service providers

- `Capell\DocumentLifecycle\Providers\MigrationMetadataServiceProvider`
- `Capell\DocumentLifecycle\Providers\DocumentLifecycleServiceProvider`

### Migrations

- `packages/document-lifecycle/database/migrations/2026_05_10_190868_01_create_document_lifecycle_documents_table.php`
- `packages/document-lifecycle/database/migrations/2026_05_10_190868_02_create_document_lifecycle_publications_table.php`
- `packages/document-lifecycle/database/migrations/2026_05_10_190868_03_extend_legal_acceptances_for_document_lifecycle.php`
- `packages/document-lifecycle/database/migrations/2026_06_06_000001_add_review_dates_to_document_lifecycle_documents_table.php`
- `packages/document-lifecycle/database/migrations/2026_07_23_150000_expand_legal_acceptance_subject_ids.php`
- `packages/document-lifecycle/database/migrations/2026_09_29_120000_remove_implicit_timestamp_updates_from_document_lifecycle.php`
- `packages/document-lifecycle/database/migrations/2026_11_03_130000_restrict_document_deletion_with_publications.php`

### Models

- `DocumentAcceptanceBuilder`
- `DocumentPublicationBuilder`
- `Document`
- `DocumentAcceptance`
- `DocumentPublication`

### Filament classes

- `DocumentResource`
- `CreateDocument`
- `EditDocument`
- `ListDocuments`
- `AcceptancesRelationManager`
- `PublicationsRelationManager`

### Policies

- `DocumentAcceptancePolicy`
- `DocumentPolicy`
- `DocumentPublicationPolicy`

### Actions

- `ArchiveDocumentAction`
- `ArchiveExpiredDocumentsAction`
- `BuildDocumentAcceptanceCertificateAction`
- `BuildDocumentAcceptanceEvidenceCsvAction`
- `BuildDocumentLifecycleHealthReportAction`
- `BuildDocumentPublicationComparisonAction`
- `BuildDocumentPublicationDiffAction`
- `BuildOutstandingDocumentAcceptancesCsvAction`
- `ComputeDocumentContentHashAction`
- `PublishDocumentAction`
- `PublishDocumentFromPublishingRevisionAction`
- `RecordDocumentAcceptanceAction`
- `RegisterDocumentAction`
- `RequiresDocumentReAcceptanceAction`
- `ResolveDocumentAcceptanceIdentityAction`
- `ResolveLatestDocumentPublicationAction`
- `RestoreDocumentAction`

### Data objects

- `DocumentLifecycleHealthReportData`
- `DocumentPublicationChangeData`
- `DocumentPublicationComparisonData`
- `DocumentPublicationMetadataData`

### Command signatures

- `capell:document-lifecycle:archive-expired`

### Scheduled commands

- `capell:document-lifecycle:archive-expired (daily; package registered)`

### Console command classes

- `ArchiveExpiredDocumentsCommand`

### Manifest contributions

- `admin-resource: Capell\DocumentLifecycle\Manifest\DocumentResourceContribution`
- `migration: Capell\DocumentLifecycle\Manifest\DocumentLifecycleMigrationsContribution`
- `model: Capell\DocumentLifecycle\Manifest\DocumentLifecycleModelsContribution`
- `scheduled-job: Capell\DocumentLifecycle\Manifest\DocumentLifecycleRetentionScheduleContribution`

### Health checks

- `Capell\DocumentLifecycle\Health\DocumentLifecycleHealthCheck`

### Blade views

- `packages/document-lifecycle/resources/views/filament/publication-comparison.blade.php`


## Data Model

- Required tables: `document_lifecycle_documents`, `document_lifecycle_publications`, `legal_acceptances`.
- Models: `DocumentAcceptanceBuilder`, `DocumentPublicationBuilder`, `Document`, `DocumentAcceptance`, `DocumentPublication`.
- Migration files: `2026_05_10_190868_01_create_document_lifecycle_documents_table.php`, `2026_05_10_190868_02_create_document_lifecycle_publications_table.php`, `2026_05_10_190868_03_extend_legal_acceptances_for_document_lifecycle.php`, `2026_06_06_000001_add_review_dates_to_document_lifecycle_documents_table.php`, `2026_07_23_150000_expand_legal_acceptance_subject_ids.php`, `2026_09_29_120000_remove_implicit_timestamp_updates_from_document_lifecycle.php`, `2026_11_03_130000_restrict_document_deletion_with_publications.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships, null-on-delete relationships, and restricted-delete relationships; no timed pruning or retention schedule is declared in `capell.json`.

<!-- prettier-ignore-end -->
