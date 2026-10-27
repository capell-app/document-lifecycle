<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Filament\Resources\Documents\Pages\EditDocument;
use Capell\DocumentLifecycle\Filament\Resources\Documents\RelationManagers\PublicationsRelationManager;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;

use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Permission;

uses(CreatesAdminUser::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('denies publications to users without document view permission', function (): void {
    test()->actingAsUser();
    $document = Document::factory()->create();
    $publication = DocumentPublication::factory()->document($document)->create();

    expect(Gate::allows('viewAny', DocumentPublication::class))->toBeFalse()
        ->and(Gate::allows('view', $publication))->toBeFalse()
        ->and(PublicationsRelationManager::canViewForRecord($document, EditDocument::class))->toBeFalse();
});

it('lets document viewers read publications without granting publication writes', function (string $viewPermission): void {
    $permissions = [$viewPermission, 'Create:Document', 'Update:Document', 'Delete:Document', 'DeleteAny:Document'];
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    test()->actingAs(test()->createUserWithPermission($permissions));
    $document = Document::factory()->create();
    $publication = DocumentPublication::factory()->document($document)->create();

    expect(Gate::allows('viewAny', DocumentPublication::class))->toBeTrue()
        ->and(Gate::allows('view', $publication))->toBeTrue()
        ->and(PublicationsRelationManager::canViewForRecord($document, EditDocument::class))->toBeTrue()
        ->and(Gate::allows('create', DocumentPublication::class))->toBeFalse()
        ->and(Gate::allows('update', $publication))->toBeFalse()
        ->and(Gate::allows('delete', $publication))->toBeFalse()
        ->and(Gate::allows('deleteAny', DocumentPublication::class))->toBeFalse();

    livewire(PublicationsRelationManager::class, [
        'ownerRecord' => $document,
        'pageClass' => EditDocument::class,
    ])->assertSuccessful()->assertCanSeeTableRecords([$publication]);
})->with(['ViewAny:Document', 'View:Document']);
