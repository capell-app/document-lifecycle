<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Actions\ArchiveDocumentAction;
use Capell\DocumentLifecycle\Actions\ArchiveExpiredDocumentsAction;
use Capell\DocumentLifecycle\Actions\RestoreDocumentAction;
use Capell\DocumentLifecycle\Enums\DocumentStatusEnum;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

it('archives controlled documents', function (): void {
    $document = Document::factory()->active()->create();

    $archivedDocument = ArchiveDocumentAction::run($document);

    expect($archivedDocument->status)->toBe(DocumentStatusEnum::Archived)
        ->and($document->refresh()->status)->toBe(DocumentStatusEnum::Archived);
});

it('restores archived documents to active when they have publications', function (): void {
    $document = Document::factory()->archived()->create();

    DocumentPublication::factory()->document($document)->create();

    $restoredDocument = RestoreDocumentAction::run($document);

    expect($restoredDocument->status)->toBe(DocumentStatusEnum::Active)
        ->and($document->refresh()->status)->toBe(DocumentStatusEnum::Active);
});

it('restores archived documents to draft when they have no publications', function (): void {
    $document = Document::factory()->archived()->create();

    $restoredDocument = RestoreDocumentAction::run($document);

    expect($restoredDocument->status)->toBe(DocumentStatusEnum::Draft)
        ->and($document->refresh()->status)->toBe(DocumentStatusEnum::Draft);
});

it('keeps review dates informational while expiry archives only active documents and retains evidence', function (): void {
    $reviewDue = Document::factory()->active()->create(['review_due_at' => now()->subDay(), 'expires_at' => now()->addDay()]);
    $expired = Document::factory()->active()->create(['expires_at' => now()->addDay()]);
    $draft = Document::factory()->create(['status' => DocumentStatusEnum::Draft, 'expires_at' => now()->subDay()]);
    $publication = DocumentPublication::factory()->document($expired)->create();
    Notification::fake();
    Queue::fake();

    expect(ArchiveExpiredDocumentsAction::run())->toBe(0);
    Notification::assertNothingSent();
    Queue::assertNothingPushed();

    $expired->update(['expires_at' => now()->subMinute()]);
    $count = ArchiveExpiredDocumentsAction::run();

    expect($count)->toBe(1)
        ->and($reviewDue->refresh()->status)->toBe(DocumentStatusEnum::Active)
        ->and($expired->refresh()->status)->toBe(DocumentStatusEnum::Archived)
        ->and($draft->refresh()->status)->toBe(DocumentStatusEnum::Draft)
        ->and($publication->refresh()->document_id)->toBe($expired->getKey());
    Notification::assertNothingSent();
});
