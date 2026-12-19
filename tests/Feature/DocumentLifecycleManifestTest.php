<?php

declare(strict_types=1);

use Capell\Core\Contracts\Extensions\RegistersExtensionAdminResource;
use Capell\Core\Contracts\Extensions\RunsExtensionMigration;
use Capell\Core\Contracts\Extensions\RunsScheduledExtensionJob;
use Capell\DocumentLifecycle\Filament\Resources\Documents\DocumentResource;
use Capell\DocumentLifecycle\Manifest\DocumentLifecycleMigrationsContribution;
use Capell\DocumentLifecycle\Manifest\DocumentLifecycleModelsContribution;
use Capell\DocumentLifecycle\Manifest\DocumentLifecycleRetentionScheduleContribution;
use Capell\DocumentLifecycle\Manifest\DocumentResourceContribution;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Models\DocumentPublication;

/**
 * @return array<string, mixed>
 */
function documentLifecycleManifest(): array
{
    $manifest = json_decode(
        (string) file_get_contents(dirname(__DIR__, 2) . '/capell.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    throw_unless(is_array($manifest), RuntimeException::class, 'Expected document lifecycle manifest array.');

    return $manifest;
}

/**
 * @return array<string, mixed>
 */
function documentLifecycleComposerManifest(): array
{
    $composerManifest = json_decode(
        (string) file_get_contents(dirname(__DIR__, 2) . '/composer.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    throw_unless(is_array($composerManifest), RuntimeException::class, 'Expected document lifecycle composer manifest array.');

    return $composerManifest;
}

/**
 * @param  array<string, mixed>  $manifest
 * @return list<array<string, mixed>>
 */
function documentLifecycleManifestList(array $manifest, string $key): array
{
    $items = $manifest[$key] ?? [];

    throw_unless(is_array($items), RuntimeException::class, 'Expected document lifecycle manifest list.');

    $list = [];

    foreach ($items as $item) {
        if (is_array($item)) {
            $list[] = capell_string_keyed_array($item);
        }
    }

    return $list;
}

it('declares the document admin resource as a manifest contribution', function (): void {
    $manifest = documentLifecycleManifest();

    $contribution = array_find(
        documentLifecycleManifestList($manifest, 'contributes'),
        static fn (array $manifestContribution): bool => ($manifestContribution['type'] ?? null) === 'admin-resource',
    );

    expect($contribution)
        ->toBeArray()
        ->and($contribution['class'] ?? null)->toBe(DocumentResourceContribution::class)
        ->and($contribution['resourceClass'] ?? null)->toBe(DocumentResource::class)
        ->and($contribution['group'] ?? null)->toBe('Document')
        ->and(DocumentResourceContribution::compatibleCapellApiVersion())->toBe('^1.0')
        ->and(class_implements(DocumentResourceContribution::class))->toContain(RegistersExtensionAdminResource::class);
});

it('declares only real package surfaces in the manifest', function (): void {
    $manifest = documentLifecycleManifest();
    $routes = [
        'GET /document-acceptance (capell-document-lifecycle.acceptance.show)',
        'POST /document-acceptance (capell-document-lifecycle.acceptance.store)',
    ];

    // The frontend surface is the signed acceptance page and nothing else.
    expect($manifest['surfaces'] ?? null)->toBe(['admin', 'console', 'frontend'])
        ->and($manifest['providers']['frontend'] ?? null)->toBe(['Capell\\DocumentLifecycle\\Providers\\DocumentLifecycleServiceProvider'])
        ->and(data_get($manifest, 'security.publicSurface.routeNames'))->toBe($routes)
        ->and(data_get($manifest, 'security.publicSurface.signedRoutes'))->toBe($routes)
        ->and(data_get($manifest, 'security.publicSurface.throttledRoutes'))->toBe($routes)
        ->and(data_get($manifest, 'security.publicSurface.csrfExemptRoutes'))->toBe([]);
});

it('declares the retention command as a scheduled job contribution', function (): void {
    $manifest = documentLifecycleManifest();

    $contribution = array_find(
        documentLifecycleManifestList($manifest, 'contributes'),
        static fn (array $manifestContribution): bool => ($manifestContribution['type'] ?? null) === 'scheduled-job',
    );

    expect($contribution)
        ->toBeArray()
        ->and($contribution['class'] ?? null)->toBe(DocumentLifecycleRetentionScheduleContribution::class)
        ->and($contribution['command'] ?? null)->toBe('capell:document-lifecycle:archive-expired')
        ->and($contribution['frequency'] ?? null)->toBe('daily')
        ->and(DocumentLifecycleRetentionScheduleContribution::compatibleCapellApiVersion())->toBe('^1.0')
        ->and(class_implements(DocumentLifecycleRetentionScheduleContribution::class))->toContain(RunsScheduledExtensionJob::class);
});

it('declares model and migration contributions for install diagnostics', function (): void {
    $manifest = documentLifecycleManifest();
    $contributions = collect(documentLifecycleManifestList($manifest, 'contributes'));
    $database = $manifest['database'] ?? null;
    $contributionTraceability = $manifest['contributionTraceability'] ?? null;

    throw_unless(is_array($database), RuntimeException::class, 'Expected document lifecycle database metadata array.');
    throw_unless(is_array($contributionTraceability), RuntimeException::class, 'Expected document lifecycle contribution traceability array.');

    $models = $contributions->firstWhere('class', DocumentLifecycleModelsContribution::class);
    $migrations = $contributions->firstWhere('class', DocumentLifecycleMigrationsContribution::class);

    throw_unless(is_array($models), RuntimeException::class, 'Expected document lifecycle model contribution array.');
    throw_unless(is_array($migrations), RuntimeException::class, 'Expected document lifecycle migration contribution array.');

    expect($models)->toBeArray()
        ->and($models['type'])->toBe('model')
        ->and($models['modelClasses'])->toBe([
            Document::class,
            DocumentPublication::class,
            DocumentAcceptance::class,
        ])
        ->and($models['morphAliases'])->toBe([
            'document_lifecycle_document' => Document::class,
            'document_lifecycle_publication' => DocumentPublication::class,
            'document_acceptance' => DocumentAcceptance::class,
        ])
        ->and($migrations)->toBeArray()
        ->and($migrations['type'])->toBe('migration')
        ->and($migrations['migrationFiles'])->toBe([
            '2026_05_10_190868_01_create_document_lifecycle_documents_table',
            '2026_05_10_190868_02_create_document_lifecycle_publications_table',
            '2026_05_10_190868_03_extend_legal_acceptances_for_document_lifecycle',
            '2026_06_06_000001_add_review_dates_to_document_lifecycle_documents_table',
            '2026_07_23_150000_expand_legal_acceptance_subject_ids',
            '2026_09_29_120000_remove_implicit_timestamp_updates_from_document_lifecycle',
            '2026_11_03_130000_restrict_document_deletion_with_publications',
            '2026_11_12_190000_add_acceptance_key_to_legal_acceptances',
            '2026_12_06_000001_shorten_prefixed_document_lifecycle_index_names',
            '2026_12_12_000001_convert_document_lifecycle_timestamp_columns_to_datetime',
        ])
        ->and($migrations['requiredTables'])->toBe($database['requiredTables'])
        ->and($contributionTraceability['deferredContributions'])->toBe([])
        ->and(class_implements(DocumentLifecycleMigrationsContribution::class))->toContain(RunsExtensionMigration::class);
});

it('keeps manifest and composer package copy aligned with shipped capabilities', function (): void {
    $manifest = documentLifecycleManifest();
    assertCapellPackageDescription('document-lifecycle', $manifest);
    $composerManifest = documentLifecycleComposerManifest();

    $summary = $manifest['marketplace']['summary'] ?? null;

    expect($summary)->toBeString()->not->toBeEmpty()
        ->and($composerManifest['description'] ?? null)->toBeString()->not->toBeEmpty()
        ->and($summary)->not->toContain('court-ready')
        ->and($summary)->not->toContain('immutable');
});

it('promotes committed screenshot contract captures into marketplace media', function (): void {
    $manifest = documentLifecycleManifest();
    $screenshotContract = json_decode(
        (string) file_get_contents(dirname(__DIR__, 2) . '/docs/screenshots.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    throw_unless(is_array($screenshotContract), RuntimeException::class, 'Expected screenshot contract array.');

    $contractEntries = $screenshotContract['entries'] ?? [];
    $marketplace = $manifest['marketplace'] ?? [];

    throw_unless(is_array($contractEntries), RuntimeException::class, 'Expected screenshot contract entries array.');
    throw_unless(is_array($marketplace), RuntimeException::class, 'Expected marketplace manifest array.');

    $requiredScreenshotPaths = [];

    foreach ($contractEntries as $contractEntry) {
        if (! is_array($contractEntry)) {
            continue;
        }

        if (($contractEntry['required'] ?? false) !== true) {
            continue;
        }

        $screenshotPath = $contractEntry['screenshotPath'] ?? null;

        // Match gallery-quality.cjs: illustrative captures are documentation only.
        $fixtureKind = $contractEntry['fixtureKind'] ?? null;

        if (is_string($fixtureKind) && str_starts_with($fixtureKind, 'illustrative-')) {
            continue;
        }

        if (is_string($screenshotPath)) {
            $requiredScreenshotPaths[] = str_replace('packages/document-lifecycle/', '', $screenshotPath);
        }
    }

    $manifestScreenshotEntries = $marketplace['screenshots'] ?? [];

    throw_unless(is_array($manifestScreenshotEntries), RuntimeException::class, 'Expected marketplace screenshot entries array.');

    $manifestScreenshotPaths = [];

    foreach ($manifestScreenshotEntries as $manifestScreenshotEntry) {
        if (! is_array($manifestScreenshotEntry)) {
            continue;
        }

        $screenshotPath = $manifestScreenshotEntry['path'] ?? null;

        if (is_string($screenshotPath)) {
            $manifestScreenshotPaths[] = $screenshotPath;
        }
    }

    expect($manifestScreenshotPaths)->toContain('docs/assets/marketplace/extension-card.jpg');

    foreach ($manifestScreenshotPaths as $manifestScreenshotPath) {
        expect(file_exists(dirname(__DIR__, 2) . '/' . $manifestScreenshotPath))->toBeTrue();
    }

    foreach ($requiredScreenshotPaths as $requiredScreenshotPath) {
        expect($manifestScreenshotPaths)->toContain($requiredScreenshotPath);
    }
});
