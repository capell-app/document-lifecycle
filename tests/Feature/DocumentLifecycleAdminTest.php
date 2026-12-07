<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Actions\BuildDocumentPublicationComparisonAction;
use Capell\DocumentLifecycle\Actions\BuildDocumentPublicationDiffAction;
use Capell\DocumentLifecycle\Actions\ComputeDocumentContentHashAction;
use Capell\DocumentLifecycle\Actions\PublishDocumentAction;
use Capell\DocumentLifecycle\Actions\RegisterDocumentAction;
use Capell\DocumentLifecycle\Enums\DocumentStatusEnum;
use Capell\DocumentLifecycle\Filament\Resources\Documents\DocumentResource;
use Capell\DocumentLifecycle\Filament\Resources\Documents\Pages\CreateDocument;
use Capell\DocumentLifecycle\Filament\Resources\Documents\Pages\EditDocument;
use Capell\DocumentLifecycle\Filament\Resources\Documents\Pages\ListDocuments;
use Capell\DocumentLifecycle\Filament\Resources\Documents\RelationManagers\AcceptancesRelationManager;
use Capell\DocumentLifecycle\Filament\Resources\Documents\RelationManagers\PublicationsRelationManager;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Permission;

uses(CreatesAdminUser::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * @param  array<string, mixed>  $manifest
 */
function documentLifecycleManifestInt(array $manifest, string $key, int $default): int
{
    $value = data_get($manifest, $key, $default);

    if (is_int($value)) {
        return $value;
    }

    return is_string($value) && ctype_digit($value) ? (int) $value : $default;
}

/**
 * @return array<string, mixed>
 */
function documentLifecycleStringMap(mixed $value): array
{
    throw_unless(is_array($value), RuntimeException::class, 'Expected document lifecycle manifest array.');

    $map = [];

    foreach ($value as $key => $item) {
        if (is_string($key)) {
            $map[$key] = $item;
        }
    }

    return $map;
}

it('exposes controlled documents in the admin surface', function (): void {
    test()->actingAsAdmin();

    $document = Document::query()->create([
        'key' => 'terms',
        'title' => 'Terms of Service',
        'status' => DocumentStatusEnum::Active,
        'metadata' => ['source' => 'test'],
    ]);

    get(DocumentResource::getUrl())
        ->assertOk()
        ->assertSee('Terms of Service');

    get(DocumentResource::getUrl('edit', ['record' => $document]))
        ->assertOk()
        ->assertSee('terms');

    $list = livewire(ListDocuments::class)->assertSuccessful();
    $listPage = $list->instance();

    throw_unless($listPage instanceof ListDocuments, RuntimeException::class, 'Expected document list Livewire page instance.');

    expect(array_keys($listPage->getTable()->getFilters()))->toContain('status');
});

it('keeps the controlled document index within the manifest query budget', function (): void {
    test()->actingAsAdmin();

    Document::factory()
        ->count(5)
        ->active()
        ->create()
        ->each(static function (Document $document): void {
            DocumentPublication::factory()->document($document)->create();
        });

    $queries = 0;

    DB::listen(static function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $queries++;
        }
    });

    livewire(ListDocuments::class)->assertSuccessful();

    $manifest = documentLifecycleStringMap(json_decode(
        (string) file_get_contents(dirname(__DIR__, 2) . '/capell.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    ));

    expect($queries)->toBeLessThanOrEqual(documentLifecycleManifestInt($manifest, 'performance.adminQueryBudget', 40));
});

it('shows controlled document publication and acceptance audit trails', function (): void {
    test()->actingAsAdmin();

    $document = Document::query()->create([
        'key' => 'terms',
        'title' => 'Terms of Service',
        'status' => DocumentStatusEnum::Active,
    ]);

    $publication = DocumentPublication::query()->create([
        'document_id' => $document->getKey(),
        'version_label' => '2026-05-14',
        'content_hash' => str_repeat('a', 64),
        'published_at' => Date::parse('2026-05-14 10:00:00'),
    ]);

    $acceptance = DocumentAcceptance::query()->create([
        'document_key' => 'terms',
        'document_version' => '2026-05-14',
        'document_publication_id' => $publication->getKey(),
        'document_hash' => str_repeat('a', 64),
        'accepted_at' => Date::parse('2026-05-14 11:00:00'),
        'context' => 'registration',
    ]);

    livewire(PublicationsRelationManager::class, [
        'ownerRecord' => $document,
        'pageClass' => EditDocument::class,
    ])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$publication])
        ->assertTableColumnStateSet('version_label', '2026-05-14', $publication);

    livewire(AcceptancesRelationManager::class, [
        'ownerRecord' => $document,
        'pageClass' => EditDocument::class,
    ])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$acceptance])
        ->assertTableColumnStateSet('context', 'registration', $acceptance);
});

it('denies controlled document resources to panel users without document permissions', function (): void {
    test()->actingAsUser();

    $document = Document::query()->create([
        'key' => 'terms',
        'title' => 'Terms of Service',
        'status' => DocumentStatusEnum::Active,
    ]);

    get(DocumentResource::getUrl())->assertForbidden();
    get(DocumentResource::getUrl('edit', ['record' => $document]))->assertForbidden();
});

it('allows permitted users to list and edit controlled documents', function (): void {
    Permission::findOrCreate('ViewAny:Document', 'web');
    Permission::findOrCreate('View:Document', 'web');
    Permission::findOrCreate('Update:Document', 'web');

    test()->actingAs(test()->createUserWithPermission([
        'ViewAny:Document',
        'View:Document',
        'Update:Document',
    ]));

    $document = Document::query()->create([
        'key' => 'terms',
        'title' => 'Terms of Service',
        'status' => DocumentStatusEnum::Active,
    ]);

    expect(DocumentResource::canAccess())->toBeTrue()
        ->and(DocumentResource::canViewAny())->toBeTrue()
        ->and(DocumentResource::canEdit($document))->toBeTrue();
});

it('registers controlled documents from the admin create page', function (): void {
    test()->actingAsAdmin();

    get(DocumentResource::getUrl('create'))->assertOk();

    livewire(CreateDocument::class)
        ->assertSuccessful()
        ->fillForm([
            'key' => 'Terms of Service',
            'title' => 'Terms of Service',
            'status' => DocumentStatusEnum::Draft->value,
            'metadata' => ['owner' => 'legal'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas('document_lifecycle_documents', [
        'key' => 'terms_of_service',
        'title' => 'Terms of Service',
        'status' => DocumentStatusEnum::Draft->value,
    ]);
});

it('archives and restores controlled documents from table actions', function (): void {
    test()->actingAsAdmin();

    $document = Document::factory()->active()->create([
        'key' => 'terms',
        'title' => 'Terms of Service',
    ]);

    DocumentPublication::factory()->document($document)->create([
        'version_label' => '2026-06-04',
    ]);

    livewire(ListDocuments::class)
        ->assertSuccessful()
        ->assertActionVisible(TestAction::make('archive')->table($document))
        ->assertActionHidden(TestAction::make('restore')->table($document))
        ->callAction(TestAction::make('archive')->table($document))
        ->assertHasNoActionErrors()
        ->assertNotified(__('capell-document-lifecycle::navigation.messages.document_archived'));

    expect($document->refresh()->status)->toBe(DocumentStatusEnum::Archived);

    livewire(ListDocuments::class)
        ->assertSuccessful()
        ->assertActionHidden(TestAction::make('archive')->table($document))
        ->assertActionVisible(TestAction::make('restore')->table($document))
        ->callAction(TestAction::make('restore')->table($document))
        ->assertHasNoActionErrors()
        ->assertNotified(__('capell-document-lifecycle::navigation.messages.document_restored'));

    expect($document->refresh()->status)->toBe(DocumentStatusEnum::Active);
});

it('publishes controlled document versions from table actions', function (): void {
    test()->actingAsAdmin();

    $admin = auth()->user();

    throw_unless($admin instanceof Model, RuntimeException::class, 'Expected an authenticated admin model.');

    $document = Document::factory()->draft()->create([
        'key' => 'terms',
        'title' => 'Terms of Service',
    ]);

    livewire(ListDocuments::class)
        ->assertSuccessful()
        ->assertActionVisible(TestAction::make('publish_version')->table($document))
        ->callAction(TestAction::make('publish_version')->table($document), data: [
            'version_label' => '2026-06-04',
            'content' => 'Terms updated for June 2026.',
            'metadata_note' => 'Approved by legal.',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified(__('capell-document-lifecycle::navigation.messages.version_published'));

    $publication = $document->refresh()->publications()->firstOrFail();

    expect($document->status)->toBe(DocumentStatusEnum::Active)
        ->and($publication->version_label)->toBe('2026-06-04')
        ->and($publication->content_hash)->toBe(ComputeDocumentContentHashAction::run('Terms updated for June 2026.'))
        ->and($publication->published_actor_type)->toBe($admin->getMorphClass())
        ->and($publication->published_actor_id)->toBe($admin->getKey())
        ->and($publication->metadata['admin_note'] ?? null)->toBe('Approved by legal.')
        ->and($publication->metadata['content_snapshot'] ?? null)->toBe('Terms updated for June 2026.')
        ->and($publication->metadata['content_snapshot_format'] ?? null)->toBe('text');
});

it('records admin acceptances from table actions', function (): void {
    test()->actingAsAdmin();

    $admin = auth()->user();

    throw_unless($admin instanceof Model, RuntimeException::class, 'Expected an authenticated admin model.');

    $document = Document::factory()->active()->create([
        'key' => 'terms',
        'title' => 'Terms of Service',
    ]);
    $emptyDocument = Document::factory()->active()->create([
        'key' => 'privacy',
        'title' => 'Privacy Policy',
    ]);
    $publication = DocumentPublication::factory()->document($document)->create([
        'version_label' => '2026-06-04',
        'content_hash' => str_repeat('b', 64),
    ]);

    livewire(ListDocuments::class)
        ->assertSuccessful()
        ->assertActionVisible(TestAction::make('record_acceptance')->table($document))
        ->assertActionHidden(TestAction::make('record_acceptance')->table($emptyDocument))
        ->callAction(TestAction::make('record_acceptance')->table($document), data: [
            'context' => 'admin-review',
            'metadata_note' => 'Accepted while reviewing controlled document setup.',
        ])
        ->assertHasNoActionErrors()
        ->assertNotified(__('capell-document-lifecycle::navigation.messages.acceptance_recorded'));

    $acceptance = DocumentAcceptance::query()
        ->where('document_key', 'terms')
        ->firstOrFail();

    expect($acceptance->document_version)->toBe('2026-06-04')
        ->and($acceptance->document_publication_id)->toBe($publication->getKey())
        ->and($acceptance->document_hash)->toBe(str_repeat('b', 64))
        ->and($acceptance->acceptor_type)->toBe($admin->getMorphClass())
        ->and($acceptance->acceptor_id)->toBe($admin->getKey())
        ->and($acceptance->context)->toBe('admin-review')
        ->and($acceptance->metadata)->toBe(['admin_note' => 'Accepted while reviewing controlled document setup.']);
});

it('restores archived documents without publications to draft', function (): void {
    test()->actingAsAdmin();

    $document = Document::factory()->archived()->create();

    livewire(ListDocuments::class)
        ->assertSuccessful()
        ->callAction(TestAction::make('restore')->table($document))
        ->assertHasNoActionErrors();

    expect($document->refresh()->status)->toBe(DocumentStatusEnum::Draft);
});

it('compares two real publications read only in an escaped native modal while retaining the evidence export', function (): void {
    test()->actingAsAdmin();
    $document = RegisterDocumentAction::run('comparison', 'Comparison policy');
    $first = PublishDocumentAction::run($document, "Old policy\n<script>old()</script>", versionLabel: 'v1');
    $second = PublishDocumentAction::run($document->refresh(), "New policy\n<script>new()</script>", versionLabel: 'v2');
    $before = $second->refresh()->getRawOriginal();
    $json = BuildDocumentPublicationDiffAction::run($second);

    $modal = livewire(PublicationsRelationManager::class, ['ownerRecord' => $document, 'pageClass' => EditDocument::class])
        ->mountAction(TestAction::make('compare_publication')->table($second));
    $modal->assertMountedActionModalSee('v1')->assertMountedActionModalSee('v2')
        ->assertMountedActionModalSee('Old policy')->assertMountedActionModalSee('New policy')
        ->assertMountedActionModalSee('<script>new()</script>')
        ->assertMountedActionModalDontSeeHtml('<script>new()</script>');

    expect($second->refresh()->getRawOriginal())->toBe($before)
        ->and(BuildDocumentPublicationDiffAction::run($second))->toBe($json)
        ->and($document->publications()->count())->toBe(2);
});

it('explains first publications and missing legacy snapshots without suggesting an empty comparison is complete', function (): void {
    test()->actingAsAdmin();
    $document = RegisterDocumentAction::run('legacy-comparison', 'Legacy policy');
    $first = PublishDocumentAction::run($document, 'First policy', versionLabel: 'v1');
    livewire(PublicationsRelationManager::class, ['ownerRecord' => $document, 'pageClass' => EditDocument::class])
        ->mountAction(TestAction::make('compare_publication')->table($first))
        ->assertMountedActionModalSee(__('capell-document-lifecycle::navigation.comparison.first'));
    $second = DocumentPublication::factory()->document($document)->create(['version_label' => 'legacy', 'metadata' => null]);
    livewire(PublicationsRelationManager::class, ['ownerRecord' => $document, 'pageClass' => EditDocument::class])
        ->mountAction(TestAction::make('compare_publication')->table($second))
        ->assertMountedActionModalSee(__('capell-document-lifecycle::navigation.comparison.unavailable'));
});

it('denies publication comparison data to actors without document view permission', function (): void {
    test()->actingAsUser();
    $publication = DocumentPublication::factory()->create();
    expect(fn () => BuildDocumentPublicationComparisonAction::run($publication))
        ->toThrow(AuthorizationException::class);
});

it('bounds comparison previews without truncating the JSON evidence', function (): void {
    test()->actingAsAdmin();
    $document = RegisterDocumentAction::run('large-comparison', 'Large policy');
    PublishDocumentAction::run($document, 'Before', versionLabel: 'v1');
    $publication = PublishDocumentAction::run($document->refresh(), implode("\n", array_fill(0, 220, str_repeat('x', 3000))), versionLabel: 'v2');
    $comparison = BuildDocumentPublicationComparisonAction::run($publication);
    expect($comparison->truncated)->toBeTrue()->and($comparison->changes)->toHaveCount(200)
        ->and(strlen($comparison->changes[0]->after ?? ''))->toBeLessThan(2020);
    $payload = json_decode(BuildDocumentPublicationDiffAction::run($publication), true, flags: JSON_THROW_ON_ERROR);
    $exportedLine = data_get($payload, 'diff.0.after');
    throw_unless(is_string($exportedLine), RuntimeException::class, 'Expected the complete exported line.');
    expect(data_get($payload, 'diff'))->toHaveCount(220)
        ->and(strlen($exportedLine))->toBe(3000);
});

it('bounds memory while previewing many short changed lines', function (): void {
    test()->actingAsAdmin();
    $document = RegisterDocumentAction::run('many-line-comparison', 'Many short lines');
    $publication = PublishDocumentAction::run($document, str_repeat("x\n", 150000), versionLabel: 'v1');
    $publication->loadMissing('document');

    memory_reset_peak_usage();
    $memoryBefore = memory_get_usage(false);
    $comparison = BuildDocumentPublicationComparisonAction::run($publication);
    $previewMemory = memory_get_peak_usage(false) - $memoryBefore;

    expect($comparison->available)->toBeTrue()
        ->and($comparison->firstPublication)->toBeTrue()
        ->and($comparison->truncated)->toBeTrue()
        ->and($comparison->changes)->toHaveCount(200)
        ->and($comparison->changes[199]->line)->toBe(200)
        ->and($comparison->changes[199]->after)->toBe('x')
        ->and($previewMemory)->toBeLessThan(32 * 1024 * 1024);
});

it('splits the controlled document list into review due, expired and draft tabs with badges', function (): void {
    test()->actingAsAdmin();

    $reviewDue = Document::factory()->active()->create(['key' => 'review-due', 'review_due_at' => now()->subDay()]);
    $reviewLater = Document::factory()->active()->create(['key' => 'review-later', 'review_due_at' => now()->addMonth()]);
    $expired = Document::factory()->active()->create(['key' => 'expired', 'expires_at' => now()->subDay()]);
    $archivedExpired = Document::factory()->archived()->create(['key' => 'archived-expired', 'expires_at' => now()->subDay()]);
    $draft = Document::factory()->draft()->create(['key' => 'draft']);

    $list = livewire(ListDocuments::class)
        ->assertSeeText([
            __('capell-document-lifecycle::navigation.tabs.all'),
            __('capell-document-lifecycle::navigation.tabs.review_due'),
            __('capell-document-lifecycle::navigation.tabs.expired'),
            __('capell-document-lifecycle::navigation.status.draft'),
        ]);

    $page = $list->instance();

    throw_unless($page instanceof ListDocuments, LogicException::class);

    $tabs = $page->getCachedTabs();
    expect($tabs['review_due']->getBadge())->toEqual(1)
        ->and($tabs['expired']->getBadge())->toEqual(1)
        ->and($tabs['draft']->getBadge())->toBeNull();

    $list->set('activeTab', 'review_due')
        ->assertCanSeeTableRecords([$reviewDue])
        ->assertCanNotSeeTableRecords([$reviewLater, $expired, $archivedExpired, $draft]);

    $list->set('activeTab', 'expired')
        ->assertCanSeeTableRecords([$expired])
        ->assertCanNotSeeTableRecords([$reviewDue, $reviewLater, $archivedExpired, $draft]);

    $list->set('activeTab', 'draft')
        ->assertCanSeeTableRecords([$draft])
        ->assertCanNotSeeTableRecords([$reviewDue, $reviewLater, $expired, $archivedExpired]);

    $list->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$reviewDue, $reviewLater, $expired, $archivedExpired, $draft]);
});
