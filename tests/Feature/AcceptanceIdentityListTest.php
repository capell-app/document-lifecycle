<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Actions\BuildDocumentAcceptanceEvidenceCsvAction;
use Capell\DocumentLifecycle\Actions\ResolveDocumentAcceptanceIdentityAction;
use Capell\DocumentLifecycle\Filament\Resources\Documents\Pages\EditDocument;
use Capell\DocumentLifecycle\Filament\Resources\Documents\RelationManagers\AcceptancesRelationManager;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

uses(CreatesAdminUser::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('distinguishes acceptors subjects and missing identities without changing evidence', function (): void {
    test()->actingAsAdmin();
    $document = Document::factory()->create();
    $alice = User::factory()->create(['name' => 'Alice <identity-fixture>']);
    $bob = User::factory()->create(['name' => 'Bob identity fixture']);
    $subject = User::factory()->create(['name' => 'Subject identity fixture']);
    $deleted = User::factory()->create();
    $deletedId = $deleted->getKey();
    $first = DocumentAcceptance::factory()->acceptor($alice)->subject($alice)->create(['document_key' => $document->key]);
    $second = DocumentAcceptance::factory()->acceptor($bob)->subject($subject)->create(['document_key' => $document->key]);
    $missing = DocumentAcceptance::factory()->acceptor($deleted)->create(['document_key' => $document->key]);
    $deleted->delete();
    $evidence = BuildDocumentAcceptanceEvidenceCsvAction::run($document);
    $stored = $second->refresh()->getAttributes();

    $component = livewire(AcceptancesRelationManager::class, [
        'ownerRecord' => $document, 'pageClass' => EditDocument::class,
    ])->assertSuccessful()->assertCanSeeTableRecords([$first, $second, $missing]);
    $dom = HTMLDocument::createFromString($component->html(), LIBXML_NOERROR, 'UTF-8');
    $rows = $dom->querySelectorAll('table tbody tr');
    $root = $dom->documentElement;
    throw_if($root === null, RuntimeException::class, 'Expected a rendered document.');
    $text = (string) $root->textContent;
    expect($rows->length)->toBe(3)
        ->and($text)->toContain('Alice <identity-fixture>')
        ->and($dom->querySelectorAll('identity-fixture')->length)->toBe(0);
    $bobRows = [];
    foreach ($rows as $row) {
        if (str_contains($row->textContent ?? '', 'Bob identity fixture')) {
            $bobRows[] = $row;
        }
    }
    expect($bobRows)->toHaveCount(1)
        ->and($bobRows[0]->textContent)->toContain('Subject identity fixture')
        ->and(trim((string) $rows->item($rows->length - 1)?->textContent))->not->toBe('');
    expect($text)->toContain(__('capell-document-lifecycle::navigation.identities.missing', [
        'reference' => class_basename($deleted->getMorphClass()) . ' #' . $deletedId,
    ]));
    $component
        ->assertTableColumnStateSet('acceptor_identity', ResolveDocumentAcceptanceIdentityAction::run($bob, $bob->getMorphClass(), $bob->getKey()), $second)
        ->assertTableColumnStateSet('subject_identity', ResolveDocumentAcceptanceIdentityAction::run($subject, $subject->getMorphClass(), $subject->getKey()), $second);

    expect($second->refresh()->getAttributes())->toBe($stored)
        ->and(BuildDocumentAcceptanceEvidenceCsvAction::run($document))->toBe($evidence);
});

it('denies the acceptance relation itself to users without document access', function (): void {
    $document = Document::factory()->create();
    test()->actingAsUser();

    expect(AcceptancesRelationManager::canViewForRecord($document, EditDocument::class))->toBeFalse();
    $manager = new AcceptancesRelationManager;
    $manager->ownerRecord = $document;
    expect(fn () => $manager->mount())->toThrow(AuthorizationException::class);
});

it('loads identities in bounded queries for a full acceptance page', function (): void {
    test()->actingAsAdmin();
    $document = Document::factory()->create();
    for ($index = 0; $index < 10; $index++) {
        $actor = User::factory()->create();
        $subject = User::factory()->create();
        DocumentAcceptance::factory()->acceptor($actor)->subject($subject)->create(['document_key' => $document->key]);
    }

    $identityQueries = 0;
    $queries = 0;
    DB::listen(static function (QueryExecuted $query) use (&$identityQueries, &$queries): void {
        if (! str_starts_with(strtolower($query->sql), 'select')) {
            return;
        }
        $queries++;
        if (str_contains($query->sql, 'users')) {
            $identityQueries++;
        }
    });

    livewire(AcceptancesRelationManager::class, [
        'ownerRecord' => $document, 'pageClass' => EditDocument::class,
    ])->assertSuccessful()->assertCountTableRecords(10);

    expect($identityQueries)->toBeLessThanOrEqual(4)
        ->and($queries)->toBeLessThanOrEqual(40);
});

it('uses available identity labels without requiring a particular identity model schema', function (): void {
    $identity = new class extends Model {};
    foreach ([
        ['attributes' => ['name' => '  Named person  '], 'label' => 'Named person'],
        ['attributes' => ['title' => 'Organisation fixture'], 'label' => 'Organisation fixture'],
        ['attributes' => ['name' => '', 'email' => 'person@example.test'], 'label' => 'person@example.test'],
    ] as $fixture) {
        $identity->setRawAttributes($fixture['attributes']);
        expect(ResolveDocumentAcceptanceIdentityAction::run($identity, 'identity', 'stable-id'))
            ->toBe($fixture['label'] . ' (identity #stable-id)');
    }
    $identity->setRawAttributes(['name' => 123]);
    expect(ResolveDocumentAcceptanceIdentityAction::run($identity, 'identity', 'stable-id'))->toBe('identity #stable-id')
        ->and(ResolveDocumentAcceptanceIdentityAction::run(null, null, null))
        ->toBe(__('capell-document-lifecycle::navigation.identities.unrecorded'));
});
