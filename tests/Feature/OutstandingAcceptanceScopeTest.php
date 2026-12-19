<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Actions\BuildOutstandingDocumentAcceptancesCsvAction;
use Capell\DocumentLifecycle\Filament\Resources\Documents\Pages\EditDocument;
use Capell\DocumentLifecycle\Filament\Resources\Documents\RelationManagers\AcceptancesRelationManager;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Dom\HTMLDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

uses(CreatesAdminUser::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('exports only previous acceptors needing renewal and matches both publication and hash', function (): void {
    $document = Document::factory()->create();
    $publication = DocumentPublication::factory()->document($document)->create();
    $previous = User::factory()->create();
    $current = User::factory()->create();
    $neverAccepted = User::factory()->create();
    DocumentAcceptance::factory()->forPublication($publication)->acceptor($previous)->subject($previous)->create([
        'document_hash' => str_repeat('0', 64),
    ]);
    DocumentAcceptance::factory()->forPublication($publication)->acceptor($current)->subject($current)->create();

    $lines = explode("\n", trim(BuildOutstandingDocumentAcceptancesCsvAction::run($document)));
    expect($lines)->toHaveCount(2);
    $headers = str_getcsv($lines[0], escape: '');
    $row = str_getcsv($lines[1], escape: '');
    $subjectIndex = array_search('subject_id', $headers, true);
    throw_unless(is_int($subjectIndex), RuntimeException::class, 'Expected subject CSV column.');
    expect($row[$subjectIndex])->toBe((string) $previous->getKey())
        ->not->toBe((string) $current->getKey())
        ->not->toBe((string) $neverAccepted->getKey());

    // Matching content on a different publication still requires renewal. The
    // model refuses to rewrite recorded evidence, so the fixture edits the row.
    DB::table('legal_acceptances')->where('acceptor_id', $previous->getKey())->update([
        'document_hash' => $publication->content_hash, 'document_publication_id' => null,
    ]);
    expect(explode("\n", trim(BuildOutstandingDocumentAcceptancesCsvAction::run($document))))->toHaveCount(2);
    DB::table('legal_acceptances')->where('acceptor_id', $previous->getKey())->update([
        'document_publication_id' => $publication->getKey(),
    ]);
    expect(explode("\n", trim(BuildOutstandingDocumentAcceptancesCsvAction::run($document))))->toHaveCount(1);
});

it('uses the latest acceptance per subject rather than every historical acceptance', function (): void {
    $document = Document::factory()->create();
    $publication = DocumentPublication::factory()->document($document)->create();
    $person = User::factory()->create();
    DocumentAcceptance::factory()->forPublication($publication)->acceptor($person)->subject($person)->create([
        'document_hash' => str_repeat('0', 64), 'accepted_at' => now()->subDay(),
    ]);
    DocumentAcceptance::factory()->forPublication($publication)->acceptor($person)->subject($person)->create();

    expect(explode("\n", trim(BuildOutstandingDocumentAcceptancesCsvAction::run($document))))->toHaveCount(1);
});

it('explains the limited empty result at the list and export handoff', function (): void {
    test()->actingAsAdmin();
    $document = Document::factory()->create();
    DocumentPublication::factory()->document($document)->create();
    User::factory()->create(); // A person who has never accepted is not an outstanding-report row.

    $component = livewire(AcceptancesRelationManager::class, [
        'ownerRecord' => $document, 'pageClass' => EditDocument::class,
    ])->assertSuccessful()->assertCountTableRecords(0);
    $dom = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR, 'UTF-8');
    // Core's one-action empty state shows a single heading, so the scope description above the table carries
    // the explanation that people who never accepted are outside the report.
    expect($dom->documentElement?->textContent)->toContain(__('capell-document-lifecycle::navigation.outstanding.scope'))
        ->toContain(__('capell-document-lifecycle::navigation.outstanding.empty'));

    $component->mountAction(TestAction::make('export_outstanding_acceptances')->table());
    $modal = HTMLDocument::createFromString($component->getMountedActionModalHtml(), LIBXML_NOERROR, 'UTF-8');
    expect($modal->querySelectorAll('[role="alertdialog"]')->length)->toBeGreaterThan(0)
        ->and($modal->querySelector('[role="alertdialog"]')?->textContent)->toContain(__('capell-document-lifecycle::navigation.outstanding.scope'))
        ->and(explode("\n", trim(BuildOutstandingDocumentAcceptancesCsvAction::run($document))))->toHaveCount(1);
});
