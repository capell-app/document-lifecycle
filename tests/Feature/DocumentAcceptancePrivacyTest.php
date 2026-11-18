<?php

declare(strict_types=1);

use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\DocumentLifecycle\Actions\RecordDocumentAcceptanceAction;
use Capell\DocumentLifecycle\Support\Privacy\DocumentAcceptancePrivacyContributor;
use Capell\Tests\Fixtures\Models\User;

it('exports account acceptances and minimises request data while retaining immutable legal evidence', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $acceptance = RecordDocumentAcceptanceAction::run(
        'privacy-terms',
        acceptor: $user,
        subject: $user,
        metadata: ['private' => 'personal detail'],
        ipAddress: '203.0.113.1',
        userAgent: 'Private browser',
    );
    $unrelated = RecordDocumentAcceptanceAction::run(
        'privacy-terms',
        acceptor: $other,
        subject: $other,
        metadata: ['private' => 'other detail'],
        ipAddress: '203.0.113.2',
    );
    $subject = PrivacySubject::forModel($user);
    $registry = app(PrivacySubjectRegistry::class);
    $sections = $registry->export($subject);

    expect($sections)->toHaveKey('document-lifecycle')
        ->and($registry->exporters()['document-lifecycle'] ?? null)->toBeInstanceOf(DocumentAcceptancePrivacyContributor::class)
        ->and($registry->erasers()['document-lifecycle'] ?? null)->toBeInstanceOf(DocumentAcceptancePrivacyContributor::class);
    /** @var list<array<string, mixed>> $rows */
    $rows = $sections['document-lifecycle']->data['acceptances'];
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['document_key'])->toBe('privacy-terms')
        ->and($rows[0]['metadata'])->toBe(['private' => 'personal detail']);

    $result = $registry->erase($subject, PrivacyErasureMode::Delete, ['document-lifecycle']);
    expect($result->isComplete())->toBeTrue()
        ->and($result->receipts)->toHaveCount(1)
        ->and($result->receipts[0]->mode)->toBe(PrivacyErasureMode::Anonymize)
        ->and($acceptance->refresh()->ip_hash)->toBeNull()
        ->and($acceptance->user_agent_hash)->toBeNull()
        ->and($acceptance->metadata)->toBeNull()
        ->and($acceptance->acceptor_id)->toBe($user->getKey())
        ->and($acceptance->document_key)->toBe('privacy-terms')
        ->and($unrelated->refresh()->metadata)->toBe(['private' => 'other detail'])
        ->and($registry->erase($subject, PrivacyErasureMode::Delete, ['document-lifecycle'])->receipts[0]->affectedRecords)->toBe(0);
});
