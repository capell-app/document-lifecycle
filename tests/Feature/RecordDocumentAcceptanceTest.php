<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Actions\PublishDocumentAction;
use Capell\DocumentLifecycle\Actions\RecordDocumentAcceptanceAction;
use Capell\DocumentLifecycle\Actions\RegisterDocumentAction;
use Capell\DocumentLifecycle\Exceptions\PublicationEvidenceProtectedException;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Http\Request;
use PHPUnit\Framework\Assert;

require_once dirname(__DIR__) . '/DocumentLifecycleTestCase.php';

it('records acceptance against the latest published document metadata', function (): void {
    config()->set('legal.bundle_version', '2026-05-07.1');
    config()->set('legal.bundle_hash', str_repeat('a', 64));
    config()->set('legal.documents', ['terms' => 'fallback']);

    $document = RegisterDocumentAction::run('terms', 'Terms of Service');
    $older = PublishDocumentAction::run($document, 'Old terms', versionLabel: '2026-05-07', publishedAt: now()->subDay());
    $latest = PublishDocumentAction::run($document->refresh(), 'Current terms', versionLabel: '2026-05-08');
    $user = User::factory()->create();

    $acceptance = RecordDocumentAcceptanceAction::run(
        documentKey: 'terms',
        acceptor: $user,
        subject: $user,
        context: 'registration',
        metadata: ['flow' => 'fortify'],
        ipAddress: '198.51.100.24',
        userAgent: 'Capell Acceptance Test/1.0',
    );
    $acceptor = $acceptance->acceptor;
    $subject = $acceptance->subject;

    Assert::assertInstanceOf(User::class, $acceptor);
    Assert::assertInstanceOf(User::class, $subject);

    expect($acceptance->document_key)->toBe('terms')
        ->and($acceptance->document_version)->toBe('2026-05-08')
        ->and($acceptance->document_publication_id)->toBe($latest->getKey())
        ->and($acceptance->document_publication_id)->not->toBe($older->getKey())
        ->and($acceptance->document_hash)->toBe($latest->content_hash)
        ->and($acceptance->legal_bundle_version)->toBe('2026-05-07.1')
        ->and($acceptance->legal_bundle_hash)->toBe(str_repeat('a', 64))
        ->and($acceptance->legal_document_versions)->toBe(['terms' => 'fallback'])
        ->and($acceptor->is($user))->toBeTrue()
        ->and($subject->is($user))->toBeTrue()
        ->and($acceptance->context)->toBe('registration')
        ->and($acceptance->metadata)->toBe(['flow' => 'fortify'])
        ->and($acceptance->ip_hash)->toBe(hash('sha256', config('app.key') . ':198.51.100.24'))
        ->and($acceptance->user_agent_hash)->toBe(hash('sha256', config('app.key') . ':Capell Acceptance Test/1.0'));
});

it('hashes explicitly provided ip and user agent independently of the request', function (): void {
    PublishDocumentAction::run(RegisterDocumentAction::run('terms', 'Terms of Service'), 'Current terms', versionLabel: '2026-05-08');

    $acceptance = RecordDocumentAcceptanceAction::run(
        documentKey: 'terms',
        context: 'console',
        ipAddress: '203.0.113.5',
        userAgent: 'queue-worker/1.0',
    );

    expect($acceptance->ip_hash)
        ->toBe(hash('sha256', config('app.key') . ':203.0.113.5'))
        ->and($acceptance->user_agent_hash)
        ->toBe(hash('sha256', config('app.key') . ':queue-worker/1.0'));
});

it('does not read request context inside the action', function (): void {
    app()->instance('request', Request::create(
        uri: '/admin/document-lifecycle',
        method: Symfony\Component\HttpFoundation\Request::METHOD_POST,
        server: [
            'REMOTE_ADDR' => '198.51.100.44',
            'HTTP_USER_AGENT' => 'admin-browser/2.0',
        ],
    ));
    PublishDocumentAction::run(RegisterDocumentAction::run('terms', 'Terms of Service'), 'Current terms', versionLabel: '2026-05-08');

    $acceptance = RecordDocumentAcceptanceAction::run(
        documentKey: 'terms',
        context: 'console',
    );

    expect($acceptance->ip_hash)->toBeNull()
        ->and($acceptance->user_agent_hash)->toBeNull();
});

it('records legacy version evidence for a key that has no registered document', function (): void {
    config()->set('legal.terms_version', '2026-05-07');
    config()->set('legal.documents', ['author_terms' => '2026-05-08']);

    $acceptance = RecordDocumentAcceptanceAction::run('author_terms', context: 'cms-managed');

    expect($acceptance->document_version)->toBe('2026-05-08')
        ->and($acceptance->document_publication_id)->toBeNull()
        ->and($acceptance->document_hash)->toBeNull()
        ->and(DocumentAcceptance::query()->count())->toBe(1);
});

it('falls back to the terms version for an undocumented key with no configured version', function (): void {
    config()->set('legal.terms_version', '2026-05-07');
    config()->set('legal.documents', []);

    $acceptance = RecordDocumentAcceptanceAction::run('unlisted', context: 'cms-managed');

    expect($acceptance->document_version)->toBe('2026-05-07')
        ->and($acceptance->document_publication_id)->toBeNull();
});

it('refuses to record an acceptance for a registered document with no published text, even when a version is configured', function (): void {
    config()->set('legal.terms_version', '2026-05-07');
    config()->set('legal.documents', ['privacy' => '2026-05-08']);
    RegisterDocumentAction::run('privacy', 'Privacy notice');

    expect(fn (): DocumentAcceptance => RecordDocumentAcceptanceAction::run('privacy', context: 'legacy-preview'))
        ->toThrow(PublicationEvidenceProtectedException::class);

    expect(DocumentAcceptance::query()->count())->toBe(0);
});

it('records the publication and its hash for a published document', function (): void {
    config()->set('legal.documents', ['privacy' => 'ignored']);
    $document = RegisterDocumentAction::run('privacy', 'Privacy notice');
    $publication = PublishDocumentAction::run($document, 'Privacy text', versionLabel: '2026-05-09');

    $acceptance = RecordDocumentAcceptanceAction::run('privacy', context: 'registration');

    expect($acceptance->document_version)->toBe('2026-05-09')
        ->and($acceptance->document_publication_id)->toBe($publication->getKey())
        ->and($acceptance->document_hash)->toBe($publication->content_hash);
});
