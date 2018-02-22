# Document Lifecycle

<!-- prettier-ignore-start -->

## What This Plugin Adds

Document Lifecycle is an **Available**, **Schema-owning** Capell package in the **Capell Publishing** product group. It ships as `capell-app/document-lifecycle` and extends these surfaces: admin, console.

Document Lifecycle records controlled documents, immutable versioned publications with content hashes, and the acceptance history for each published version.

Administrators manage document status, publications, review dates, and acceptances, while an optional Customer Portal contribution exposes relevant document history to signed-in customers.

Evidence: [`capell.json`](capell.json), [`src/Models/Document.php`](src/Models/Document.php), [`src/Models/DocumentPublication.php`](src/Models/DocumentPublication.php), [`src/Models/DocumentAcceptance.php`](src/Models/DocumentAcceptance.php), [`docs/overview.admin.md`](docs/overview.admin.md), [`docs/screenshots.json`](docs/screenshots.json), [`src/Filament/Resources/Documents/DocumentResource.php`](src/Filament/Resources/Documents/DocumentResource.php), [`tests/Feature/CustomerPortalDocumentFeedTest.php`](tests/Feature/CustomerPortalDocumentFeedTest.php).

Status details:

- Status: Available
- Tier: premium
- Bundle: publishing
- Composer package: `capell-app/document-lifecycle`
- Namespace: `Capell\DocumentLifecycle`
- Theme key: not applicable

## Why It Matters

**For developers:** Publication, hashing, acceptance, and re-acceptance rules are implemented as Actions, with Publishing Studio and Customer Portal integrations registered at package boundaries.

**For teams:** Compliance teams can show which version was published, who accepted it, and when a changed document requires acceptance again.

Evidence: [`src/Actions/PublishDocumentAction.php`](src/Actions/PublishDocumentAction.php), [`src/Actions/PublishDocumentFromPublishingRevisionAction.php`](src/Actions/PublishDocumentFromPublishingRevisionAction.php), [`src/Actions/RequiresDocumentReAcceptanceAction.php`](src/Actions/RequiresDocumentReAcceptanceAction.php), [`src/Providers/DocumentLifecycleServiceProvider.php`](src/Providers/DocumentLifecycleServiceProvider.php), [`docs/admin-guide.md`](docs/admin-guide.md), [`tests/Feature/DocumentPublicationTest.php`](tests/Feature/DocumentPublicationTest.php), [`tests/Feature/RecordDocumentAcceptanceTest.php`](tests/Feature/RecordDocumentAcceptanceTest.php), [`src/Actions/BuildDocumentAcceptanceCertificateAction.php`](src/Actions/BuildDocumentAcceptanceCertificateAction.php).

## Screens And Workflow

Screenshot contract: `docs/screenshots.json`.

![Controlled documents index](docs/screenshots/controlled-documents-index.png)

![Controlled document edit form](docs/screenshots/controlled-document-edit.png)

- Controlled documents index (admin, required evidence).
- Controlled document edit form (admin, required evidence).
- Document publications relation manager (admin, required evidence).
- Document acceptances relation manager (admin, required evidence).
- Controlled document publish action (admin, supplementary evidence).
- Document acceptance certificate (admin, supplementary evidence).
- Controlled documents customer portal feed (frontend, supplementary evidence).
- Controlled documents index with admin sidebar menu open (admin, supplementary evidence).

## Technical Shape

### Service providers

- `Capell\DocumentLifecycle\Providers\DocumentLifecycleServiceProvider`

### Migrations

- `packages/document-lifecycle/database/migrations/2026_05_10_190868_01_create_document_lifecycle_documents_table.php`
- `packages/document-lifecycle/database/migrations/2026_05_10_190868_02_create_document_lifecycle_publications_table.php`
- `packages/document-lifecycle/database/migrations/2026_05_10_190868_03_extend_legal_acceptances_for_document_lifecycle.php`
- `packages/document-lifecycle/database/migrations/2026_06_06_000001_add_review_dates_to_document_lifecycle_documents_table.php`
- `packages/document-lifecycle/database/migrations/2026_07_23_150000_expand_legal_acceptance_subject_ids.php`

### Models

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

- `DocumentPolicy`

### Actions

- `ArchiveDocumentAction`
- `ArchiveExpiredDocumentsAction`
- `BuildDocumentAcceptanceCertificateAction`
- `BuildDocumentAcceptanceEvidenceCsvAction`
- `BuildDocumentLifecycleHealthReportAction`
- `BuildDocumentPublicationDiffAction`
- `BuildOutstandingDocumentAcceptancesCsvAction`
- `ComputeDocumentContentHashAction`
- `PublishDocumentAction`
- `PublishDocumentFromPublishingRevisionAction`
- `RecordDocumentAcceptanceAction`
- `RegisterDocumentAction`
- `RequiresDocumentReAcceptanceAction`
- `ResolveLatestDocumentPublicationAction`
- `RestoreDocumentAction`

### Data objects

- `DocumentLifecycleHealthReportData`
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


## Data Model

- Required tables: `document_lifecycle_documents`, `document_lifecycle_publications`, `legal_acceptances`.
- Models: `Document`, `DocumentAcceptance`, `DocumentPublication`.
- Migration files: `2026_05_10_190868_01_create_document_lifecycle_documents_table.php`, `2026_05_10_190868_02_create_document_lifecycle_publications_table.php`, `2026_05_10_190868_03_extend_legal_acceptances_for_document_lifecycle.php`, `2026_06_06_000001_add_review_dates_to_document_lifecycle_documents_table.php`, `2026_07_23_150000_expand_legal_acceptance_subject_ids.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships and null-on-delete relationships; no timed pruning or retention schedule is declared in `capell.json`.

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`, `capell-app/publishing-studio`.
- Admin navigation: declares `admin-resource: DocumentResourceContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: none declared.
- Permissions: `ViewAny:Document`, `View:Document`, `Create:Document`, `Update:Document`, `Delete:Document`, `DeleteAny:Document`, `Restore:Document`, `ForceDelete:Document`, `Replicate:Document`, `Reorder:Document`; access also governed by package policies: `DocumentPolicy`.
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: no package config files.
- Settings: no package settings declared.
- Queues or schedules: scheduled commands `capell:document-lifecycle:archive-expired (daily; package registered)`.
- Cache tags: none declared.
- Commands: `capell:document-lifecycle:archive-expired`.

## Common Pitfalls

- Keep required Capell packages on compatible v4 releases: `capell-app/admin`, `capell-app/core`, `capell-app/publishing-studio`.
- Run migrations before opening package resources or public routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `capell:document-lifecycle:archive-expired (daily; package registered)`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |

## Quick Start

1. Install the package: `composer require capell-app/document-lifecycle`.
2. Open the package admin surface at `/screenshot-fixtures/document-lifecycle/controlled-documents-index` and confirm Document Lifecycle is available.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Admin guide](docs/admin-guide.md)
- [Troubleshooting](#troubleshooting)
- [Screenshot contract](docs/screenshots.json)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Publishing Studio](../publishing-studio/README.md), [Customer Portal](../customer-portal/README.md).
- Focused tests: `vendor/bin/pest packages/document-lifecycle/tests --configuration=phpunit.xml`.

<!-- prettier-ignore-end -->
