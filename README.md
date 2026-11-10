# Document Lifecycle

<!-- prettier-ignore-start -->

## What It Does

Document Lifecycle records controlled documents, immutable versioned publications with content hashes, and the acceptance history for each published version.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/extensions/document-lifecycle).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/extensions/document-lifecycle).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.66`, `capell-app/core ^1.0.75`, `capell-app/publishing-studio ^1.0`.
- **Install:** `composer require capell-app/document-lifecycle`.

Administrators manage document status, publications, review dates, and acceptances, while an optional Customer Portal contribution exposes relevant document history to signed-in customers.

## Who It Is For

**For developers:** Publication, hashing, acceptance, and re-acceptance rules are implemented as Actions, with Publishing Studio and Customer Portal integrations registered at package boundaries.

**For teams:** Compliance teams can show which version was published, who accepted it, and when a changed document requires acceptance again.

## Quick Start

1. Install the package: `composer require capell-app/document-lifecycle`.
2. Open the package admin surface at `/admin/document-lifecycle/documents` and confirm Document Lifecycle is available.

## Configure

- **Commands:** `php artisan capell:document-lifecycle:archive-expired`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.66`, `capell-app/core ^1.0.75`, `capell-app/publishing-studio ^1.0`.
- Run migrations before opening package resources or public routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `capell:document-lifecycle:archive-expired (daily; package registered)`.

## Screens And Workflow

![Controlled documents index](docs/screenshots/controlled-documents-index.png)

![Controlled document edit form](docs/screenshots/controlled-document-edit.png)

- Controlled documents index (admin).
- Controlled document edit form (admin).
- Document publications relation manager (admin).
- Document acceptances relation manager (admin).
- Controlled document publish action (admin).
- Controlled documents customer portal feed (frontend).
- Controlled documents index with admin sidebar menu open (admin).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`, `capell-app/publishing-studio`.
- Admin navigation: declares `admin-resource: DocumentResourceContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: none declared.
- Permissions: `ViewAny:Document`, `View:Document`, `Create:Document`, `Update:Document`, `Delete:Document`, `DeleteAny:Document`, `Restore:Document`, `ForceDelete:Document`, `Replicate:Document`, `Reorder:Document`; access also governed by package policies: `DocumentAcceptancePolicy`, `DocumentPolicy`, `DocumentPublicationPolicy`.
- Public routes: none declared.
- Database changes: package migrations are declared.
- Config: no package config files.
- Settings: no package settings declared.
- Queues or schedules: scheduled commands `capell:document-lifecycle:archive-expired (daily; package registered)`.
- Cache tags: none declared.
- Commands: `capell:document-lifecycle:archive-expired`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |

## Upgrading

No manual steps between minor versions.

Read [CHANGELOG.md](CHANGELOG.md) before upgrading.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Admin guide](docs/admin-guide.md)
- [Troubleshooting](#troubleshooting)
- [Developer reference](docs/reference.md)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Publishing Studio](../publishing-studio/README.md), [Customer Portal](../customer-portal/README.md).

<!-- prettier-ignore-end -->
