<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Actions\CreateDocumentAcceptanceUrlAction;
use Capell\DocumentLifecycle\Actions\PublishDocumentAction;
use Capell\DocumentLifecycle\Actions\RecordDocumentAcceptanceAction;
use Capell\DocumentLifecycle\Actions\RegisterDocumentAction;
use Capell\DocumentLifecycle\Actions\RequiresDocumentReAcceptanceAction;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    Route::middleware(['web', 'document.acceptance'])->get('/acceptance-test/account', static function (): string {
        $status = session('capell_document_acceptance_status');

        return 'Account content ' . (is_string($status) ? $status : '');
    })->name('acceptance-test.account');
    Route::middleware(['web', 'document.acceptance'])->post('/acceptance-test/account', static function (): string {
        session()->put('acceptance_test_saved_change', request()->input('change'));

        return 'Account updated';
    })->name('acceptance-test.update');
    Route::middleware(['web', 'document.acceptance'])->get('/acceptance-test/open', static fn (): string => 'Open content')->name('acceptance-test.open');

    config()->set('capell-document-lifecycle.reacceptance', [
        'enabled' => true,
        'guard' => null,
        'documents' => ['customer_terms'],
        'routes' => ['acceptance-test.account', 'acceptance-test.update'],
        'paths' => [],
    ]);
});

it('prompts a non-staff user before continuing and records acceptance of the version shown', function (): void {
    $user = User::factory()->create();
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, '<script>private authoring text</script>', versionLabel: 'v1');
    $this->actingAs($user);

    $response = $this->get('/acceptance-test/account?tab=billing')->assertRedirect();
    $url = (string) $response->headers->get('Location');
    $this->get($url)->assertOk()
        ->assertSee('Customer terms')
        ->assertSee(__('capell-document-lifecycle::acceptance.required'))
        ->assertSee('&lt;script&gt;private authoring text&lt;/script&gt;', escape: false)
        ->assertDontSee('<script>', escape: false)
        ->assertDontSee('document_lifecycle_document')
        ->assertDontSee('wire:')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->post($url, ['publication' => $publication->content_hash, 'confirm' => '1'])
        ->assertRedirect('/acceptance-test/account?tab=billing');

    $acceptance = DocumentAcceptance::query()->sole();
    expect($acceptance->acceptor_id)->toBe($user->getKey())
        ->and($acceptance->document_publication_id)->toBe($publication->getKey())
        ->and($acceptance->document_hash)->toBe($publication->content_hash)
        ->and($acceptance->context)->toBe('acceptance_link')
        ->and(RequiresDocumentReAcceptanceAction::run($document, $user))->toBeFalse();
    $this->get('/acceptance-test/account')->assertOk()->assertSee('Account content');
});

it('blocks a superseded acceptance until the user explicitly accepts the current text', function (): void {
    $user = User::factory()->create();
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $first = PublishDocumentAction::run($document, 'First text', versionLabel: 'v1', publishedAt: now()->subDay());
    RecordDocumentAcceptanceAction::run($document->key, acceptor: $user, context: 'customer.email_registration');
    $this->actingAs($user)->get('/acceptance-test/account')->assertOk();

    $second = PublishDocumentAction::run($document->refresh(), 'Second text', versionLabel: 'v2');
    $url = (string) $this->get('/acceptance-test/account')->assertRedirect()->headers->get('Location');
    $this->get($url)->assertOk()->assertSee('Second text')->assertDontSee('First text');
    $this->post($url, ['publication' => $second->content_hash])->assertSessionHasErrors('confirm');
    $this->post($url, ['publication' => $first->content_hash, 'confirm' => '1'])->assertSessionHasErrors('publication');
    expect(DocumentAcceptance::query()->count())->toBe(1);

    $this->post($url, ['publication' => $second->content_hash, 'confirm' => '1'])->assertRedirect('/acceptance-test/account');
    $this->get('/acceptance-test/account')->assertOk();
    expect(DocumentAcceptance::query()->count())->toBe(2)
        ->and(RequiresDocumentReAcceptanceAction::run($document, $user))->toBeFalse();
});

it('is inert when disabled and leaves guests and unconfigured routes alone', function (): void {
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $this->get('/acceptance-test/account')->assertOk();
    $this->actingAs(User::factory()->create())->get('/acceptance-test/open')->assertOk();

    config()->set('capell-document-lifecycle.reacceptance.enabled', false);
    $this->get('/acceptance-test/account')->assertOk();
    $this->post('/acceptance-test/account')->assertOk()->assertSee('Account updated');
    expect(DocumentAcceptance::query()->count())->toBe(0);
});

it('matches configured path areas and never executes a protected write before acceptance', function (): void {
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    config()->set('capell-document-lifecycle.reacceptance.routes', []);
    config()->set('capell-document-lifecycle.reacceptance.paths', ['acceptance-test/*']);
    $this->actingAs(User::factory()->create());

    $this->get('/acceptance-test/account')->assertRedirect();
    $this->post('/acceptance-test/account')->assertRedirect()->assertDontSee('Account updated');
    expect(DocumentAcceptance::query()->count())->toBe(0);
});

it('requires each pending document in order and bypasses the acceptance route even with broad patterns', function (): void {
    $user = User::factory()->create();
    $first = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $firstPublication = PublishDocumentAction::run($first, 'Terms text', versionLabel: 'v1');
    $second = RegisterDocumentAction::run('privacy', 'Privacy notice');
    $secondPublication = PublishDocumentAction::run($second, 'Privacy text', versionLabel: 'v1');
    config()->set('capell-document-lifecycle.reacceptance.documents', [$first->key, $second->key]);
    config()->set('capell-document-lifecycle.reacceptance.routes', ['*']);
    Route::getRoutes()->getByName('capell-document-lifecycle.acceptance.show')?->middleware('document.acceptance');
    Route::getRoutes()->getByName('capell-document-lifecycle.acceptance.store')?->middleware('document.acceptance');
    $this->actingAs($user);

    $notice = 'Your change was not saved. Submit it again after accepting the required documents.';
    $firstUrl = (string) $this->post('/acceptance-test/account', ['change' => 'New address'])->assertRedirect()->headers->get('Location');
    $this->get($firstUrl)->assertOk()->assertSee('Terms text')->assertSee($notice);
    $this->post($firstUrl, ['publication' => $firstPublication->content_hash, 'confirm' => '1'])->assertRedirect('/acceptance-test/account');
    $secondUrl = (string) $this->get('/acceptance-test/account')->assertRedirect()->headers->get('Location');
    $this->get($secondUrl)->assertOk()->assertSee('Privacy text')->assertSee($notice);
    $this->post($secondUrl, ['publication' => $secondPublication->content_hash, 'confirm' => '1'])->assertRedirect('/acceptance-test/account');
    $this->get('/acceptance-test/account')->assertOk()->assertSee($notice)
        ->assertSessionMissing('acceptance_test_saved_change');
    expect(DocumentAcceptance::query()->count())->toBe(2);
});

it('uses a signed local return path and ignores body overrides and tampered redirects', function (): void {
    $user = User::factory()->create();
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $this->actingAs($user);
    $url = (string) $this->get('/acceptance-test/account')->assertRedirect()->headers->get('Location');
    $this->get($url . '&return=https://example.org')->assertForbidden();
    $this->post($url, [
        'publication' => $publication->content_hash,
        'confirm' => '1',
        'return' => 'https://example.org',
    ])->assertRedirect('/acceptance-test/account');

    foreach (['https://example.org', '//example.org', '/\\example.org', "/\r\nLocation: https://example.org"] as $unsafe) {
        $link = CreateDocumentAcceptanceUrlAction::run($document, $user, returnPath: $unsafe);
        expect($link)->not->toContain('return=');
    }

    // Even trusted code signing an external return target cannot turn the POST into an open redirect.
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $external = URL::temporarySignedRoute(CreateDocumentAcceptanceUrlAction::ROUTE, now()->addMinute(), [
        'link' => $query['link'], 'return' => '//example.org',
    ]);
    $this->post($external, ['publication' => $publication->content_hash, 'confirm' => '1'])->assertRedirect($external);
});

it('ships with the gate disabled even on matching routes with pending documents', function (): void {
    config()->set('capell-document-lifecycle', require dirname(__DIR__, 2) . '/config/capell-document-lifecycle.php');
    config()->set('capell-document-lifecycle.reacceptance.documents', ['customer_terms']);
    config()->set('capell-document-lifecycle.reacceptance.routes', ['*']);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');

    $this->actingAs(User::factory()->create())->get('/acceptance-test/account')->assertOk();
    expect(DocumentAcceptance::query()->count())->toBe(0);
});

it('uses the configured customer guard rather than accepting the default guards identity', function (): void {
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $staff = User::factory()->create();
    $customer = User::factory()->create();
    RecordDocumentAcceptanceAction::run($document->key, acceptor: $staff);
    config()->set('auth.guards.customer', ['driver' => 'session', 'provider' => 'users']);
    config()->set('capell-document-lifecycle.reacceptance.guard', 'customer');
    $this->actingAs($staff, 'web')->actingAs($customer, 'customer');
    Auth::shouldUse('web');

    $url = (string) $this->get('/acceptance-test/account')->assertRedirect()->headers->get('Location');
    $this->post($url, ['publication' => $publication->content_hash, 'confirm' => '1'])->assertRedirect('/acceptance-test/account');
    expect(DocumentAcceptance::query()->latest('id')->first()?->acceptor_id)->toBe($customer->getKey());
    $this->get('/acceptance-test/account')->assertOk();
});

it('refuses a gate form when the configured guards identity changes or signs out', function (bool $signOut): void {
    $user = User::factory()->create();
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    config()->set('auth.guards.customer', ['driver' => 'session', 'provider' => 'users']);
    config()->set('capell-document-lifecycle.reacceptance.guard', 'customer');
    $this->actingAs($user, 'web')->actingAs($user, 'customer');
    $url = (string) $this->get('/acceptance-test/account')->assertRedirect()->headers->get('Location');
    $this->get($url)->assertOk();

    if ($signOut) {
        Auth::guard('customer')->logout();
    } else {
        $this->actingAs(User::factory()->create(), 'customer');
    }

    Auth::shouldUse('web');

    // The original person remains signed into web; only the configured customer guard counts.
    $this->post($url, [
        'publication' => $publication->content_hash,
        'confirm' => '1',
        'authenticatedGuard' => null,
    ])->assertForbidden()->assertSee(__('capell-document-lifecycle::acceptance.errors.identity_changed'));
    expect(DocumentAcceptance::query()->count())->toBe(0);
})->with(['identity switch' => false, 'sign-out' => true]);

it('warns before and after acceptance that an interrupted write must be submitted again', function (): void {
    $user = User::factory()->create();
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $this->actingAs($user);
    $notice = 'Your change was not saved. Submit it again after accepting the required documents.';

    $url = (string) $this->post('/acceptance-test/account?tab=billing', ['change' => 'New address'])
        ->assertStatus(303)->assertSessionMissing('acceptance_test_saved_change')->headers->get('Location');
    expect($url)->not->toContain('New%20address')->not->toContain('New+address')->not->toContain('change=');
    $this->get($url)->assertOk()->assertSee($notice);
    $this->get($url . '&interrupted=0')->assertForbidden();

    $this->post($url, [
        'publication' => $publication->content_hash,
        'confirm' => '1',
        'interrupted' => '0',
        'return' => '/wrong-page',
    ])->assertStatus(303)->assertRedirect('/acceptance-test/account?tab=billing')
        ->assertSessionMissing('acceptance_test_saved_change');
    $this->get('/acceptance-test/account?tab=billing')->assertOk()->assertSee($notice)
        ->assertDontSee('You can close this page.')
        ->assertSessionMissing('acceptance_test_saved_change');
    expect(DocumentAcceptance::query()->sole()->acceptor_id)->toBe($user->getKey());

    // Only a fresh, explicit submission executes the protected handler.
    $this->post('/acceptance-test/account', ['change' => 'New address'])->assertOk()
        ->assertSee('Account updated')->assertSessionHas('acceptance_test_saved_change', 'New address');
});
