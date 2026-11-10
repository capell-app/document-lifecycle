<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Actions\PublishDocumentAction;
use Capell\DocumentLifecycle\Actions\RecordDocumentAcceptanceAction;
use Capell\DocumentLifecycle\Actions\RegisterDocumentAction;
use Capell\DocumentLifecycle\Exceptions\PublicationEvidenceProtectedException;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;

require_once dirname(__DIR__) . '/DocumentLifecycleTestCase.php';

/**
 * @return array{0: Document, 1: DocumentPublication, 2: DocumentAcceptance}
 */
function documentLifecyclePublishedWithAcceptance(): array
{
    $document = RegisterDocumentAction::run('terms', 'Terms of Service');
    $publication = PublishDocumentAction::run($document, 'The terms the customer agreed to.', versionLabel: '2026-11-01');
    $acceptance = RecordDocumentAcceptanceAction::run('terms', acceptor: User::factory()->create(), context: 'checkout');

    return [$document->refresh(), $publication, $acceptance];
}

it('refuses to delete a document that has published versions and keeps the evidence', function (): void {
    [$document, $publication, $acceptance] = documentLifecyclePublishedWithAcceptance();

    expect(fn (): ?bool => $document->delete())->toThrow(PublicationEvidenceProtectedException::class);

    expect(Document::query()->whereKey($document->getKey())->exists())->toBeTrue()
        ->and(DocumentPublication::query()->whereKey($publication->getKey())->exists())->toBeTrue()
        ->and($acceptance->refresh()->publication?->content_hash)->toBe($publication->content_hash);
});

it('refuses the delete in the database too, for writes that bypass the model', function (): void {
    [$document] = documentLifecyclePublishedWithAcceptance();

    expect(fn (): int => DB::table('document_lifecycle_documents')->where('id', $document->getKey())->delete())
        ->toThrow(QueryException::class);

    expect(DB::table('document_lifecycle_publications')->where('document_id', $document->getKey())->count())->toBe(1);
});

it('still deletes a document that was never published', function (): void {
    $draft = RegisterDocumentAction::run('draft-policy', 'Draft policy');

    expect($draft->delete())->toBeTrue()
        ->and(Document::query()->whereKey($draft->getKey())->exists())->toBeFalse();
});

it('denies the delete ability for a published document even to a user holding the permission', function (): void {
    [$document] = documentLifecyclePublishedWithAcceptance();
    $draft = RegisterDocumentAction::run('draft-policy', 'Draft policy');
    $user = User::factory()->create();
    Permission::findOrCreate('Delete:Document');
    $user->givePermissionTo('Delete:Document');

    expect(Gate::forUser($user)->allows('delete', $draft))->toBeTrue()
        ->and(Gate::forUser($user)->allows('delete', $document))->toBeFalse();
});

it('refuses to rewrite or delete a published version', function (): void {
    [, $publication] = documentLifecyclePublishedWithAcceptance();
    $originalHash = $publication->content_hash;

    expect(fn (): bool => $publication->update(['content_hash' => str_repeat('0', 64)]))
        ->toThrow(PublicationEvidenceProtectedException::class)
        ->and(fn (): ?bool => $publication->delete())
        ->toThrow(PublicationEvidenceProtectedException::class);

    expect($publication->refresh()->content_hash)->toBe($originalHash);
});

it('refuses to rewrite a recorded acceptance', function (): void {
    [, , $acceptance] = documentLifecyclePublishedWithAcceptance();

    expect(fn (): bool => $acceptance->update(['document_version' => 'forged']))
        ->toThrow(PublicationEvidenceProtectedException::class);

    expect($acceptance->refresh()->document_version)->toBe('2026-11-01');
});

it('locks the key of a published document so acceptances keep pointing at it', function (): void {
    [$document] = documentLifecyclePublishedWithAcceptance();

    expect(fn (): bool => $document->update(['key' => 'renamed-terms']))
        ->toThrow(PublicationEvidenceProtectedException::class);

    expect($document->refresh()->update(['title' => 'Terms of Service (2026)']))->toBeTrue()
        ->and($document->refresh()->key)->toBe('terms');
});

it('refuses bulk query-builder updates and deletes of published versions', function (): void {
    [$document, $publication] = documentLifecyclePublishedWithAcceptance();
    $originalHash = $publication->content_hash;

    $writes = [
        'update' => fn (): mixed => DocumentPublication::query()->whereKey($publication->getKey())->update(['content_hash' => str_repeat('0', 64)]),
        'relation delete' => fn (): mixed => $document->publications()->delete(),
        'delete' => fn (): mixed => DocumentPublication::query()->delete(),
        'force delete' => fn (): mixed => DocumentPublication::query()->forceDelete(),
        'increment' => fn (): mixed => DocumentPublication::query()->increment('published_revision_id'),
        'upsert' => fn (): mixed => DocumentPublication::query()->upsert([['id' => $publication->getKey(), 'document_id' => $document->getKey(), 'version_label' => 'forged', 'content_hash' => 'x', 'published_at' => now()]], ['id'], ['version_label']),
        'truncate' => fn (): mixed => DocumentPublication::query()->truncate(),
        'update or insert' => fn (): mixed => DocumentPublication::query()->updateOrInsert(['id' => $publication->getKey()], ['version_label' => 'forged']),
    ];

    foreach ($writes as $write) {
        expect($write)->toThrow(PublicationEvidenceProtectedException::class);
    }

    expect(DocumentPublication::query()->count())->toBe(1)
        ->and($publication->refresh()->content_hash)->toBe($originalHash)
        ->and($publication->version_label)->toBe('2026-11-01');
});

it('refuses bulk query-builder rewrites and deletes of recorded acceptances', function (): void {
    [, , $acceptance] = documentLifecyclePublishedWithAcceptance();

    $writes = [
        'evidence update' => fn (): mixed => DocumentAcceptance::query()->update(['document_version' => 'forged']),
        'mixed update' => fn (): mixed => DocumentAcceptance::query()->update(['ip_hash' => null, 'document_hash' => null]),
        'non-null minimisation' => fn (): mixed => DocumentAcceptance::query()->update(['ip_hash' => str_repeat('a', 64)]),
        'delete' => fn (): mixed => DocumentAcceptance::query()->delete(),
        'force delete' => fn (): mixed => DocumentAcceptance::query()->forceDelete(),
        'model delete' => fn (): mixed => $acceptance->delete(),
        'truncate' => fn (): mixed => DocumentAcceptance::query()->truncate(),
    ];

    foreach ($writes as $write) {
        expect($write)->toThrow(PublicationEvidenceProtectedException::class);
    }

    expect(DocumentAcceptance::query()->count())->toBe(1)
        ->and($acceptance->refresh()->document_version)->toBe('2026-11-01');
});

it('still lets retention policy clear the personal request data on an acceptance', function (): void {
    [, , $acceptance] = documentLifecyclePublishedWithAcceptance();
    DB::table('legal_acceptances')->where('id', $acceptance->getKey())->update([
        'ip_hash' => str_repeat('a', 64),
        'user_agent_hash' => str_repeat('b', 64),
        'metadata' => json_encode(['campaign' => 'spring']),
    ]);

    $cleared = DocumentAcceptance::query()->whereKey($acceptance->getKey())->update([
        'ip_hash' => null,
        'user_agent_hash' => null,
        'metadata' => null,
    ]);
    $acceptance->refresh();

    expect($cleared)->toBe(1)
        ->and($acceptance->ip_hash)->toBeNull()
        ->and($acceptance->user_agent_hash)->toBeNull()
        ->and($acceptance->metadata)->toBeNull()
        ->and($acceptance->document_version)->toBe('2026-11-01')
        ->and($acceptance->document_publication_id)->not->toBeNull();
});

it('keeps an acceptance linked to its publication in the database: the publication cannot be deleted under it', function (): void {
    [, $publication, $acceptance] = documentLifecyclePublishedWithAcceptance();

    expect(fn (): int => DB::table('document_lifecycle_publications')->where('id', $publication->getKey())->delete())
        ->toThrow(QueryException::class);

    expect(DB::table('legal_acceptances')->where('id', $acceptance->getKey())->value('document_publication_id'))
        ->toBe($publication->getKey());
});
