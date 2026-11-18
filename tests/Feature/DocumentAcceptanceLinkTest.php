<?php

declare(strict_types=1);

use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Theme;
use Capell\CustomerPortal\Actions\ResolvePortalSelfServiceItemsAction;
use Capell\CustomerPortal\Data\PortalSelfServiceItemData;
use Capell\CustomerPortal\Models\PortalAccount;
use Capell\DocumentLifecycle\Actions\CreateDocumentAcceptanceUrlAction;
use Capell\DocumentLifecycle\Actions\PublishDocumentAction;
use Capell\DocumentLifecycle\Actions\RecordDocumentAcceptanceAction;
use Capell\DocumentLifecycle\Actions\RegisterDocumentAction;
use Capell\DocumentLifecycle\Actions\RequiresDocumentReAcceptanceAction;
use Capell\DocumentLifecycle\Actions\ResolveDocumentAcceptanceLinkAction;
use Capell\DocumentLifecycle\Enums\DocumentStatusEnum;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

require_once dirname(__DIR__) . '/DocumentLifecycleTestCase.php';

it('lets the invited person read the latest version and record their own acceptance through a signed link', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $account = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, "Clause one.\nClause two.", versionLabel: '2026-11');

    $url = CreateDocumentAcceptanceUrlAction::run($document, $account, siteId: $siteId, issuer: acceptanceLinkUser(role: 'super_admin'));

    $this->get($url)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('Customer terms')
        ->assertSee('2026-11')
        ->assertSee('Clause two.')
        ->assertSee('name="publication"', escape: false);

    $this->post($url, ['publication' => $publication->content_hash, 'confirm' => '1'], ['User-Agent' => 'Acceptance Browser/1.0'])
        ->assertRedirect($url);

    $acceptance = DocumentAcceptance::query()->sole();

    expect($acceptance->acceptor_type)->toBe($account->getMorphClass())
        ->and($acceptance->acceptor_id)->toBe($account->getKey())
        ->and($acceptance->subject_type)->toBe($account->getMorphClass())
        ->and((int) $acceptance->subject_id)->toBe($account->getKey())
        ->and($acceptance->document_publication_id)->toBe($publication->getKey())
        ->and($acceptance->document_hash)->toBe($publication->content_hash)
        ->and($acceptance->context)->toBe('acceptance_link')
        ->and($acceptance->metadata)->toBe(['site_id' => $siteId])
        ->and($acceptance->ip_hash)->not->toBeNull()
        ->and($acceptance->user_agent_hash)->not->toBeNull()
        ->and(RequiresDocumentReAcceptanceAction::run($document, $account))->toBeFalse();

    $this->get($url)
        ->assertOk()
        ->assertSee(__('capell-document-lifecycle::acceptance.already_accepted', ['version' => '2026-11']))
        ->assertDontSee('name="publication"', escape: false);

    // Replaying the same submission never records a second acceptance.
    $this->post($url, ['publication' => $publication->content_hash, 'confirm' => '1'])->assertRedirect($url);

    expect(DocumentAcceptance::query()->count())->toBe(1);
});

it('refuses links that are unsigned, tampered with or expired', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $account = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $issuer = acceptanceLinkUser(role: 'super_admin');

    $url = CreateDocumentAcceptanceUrlAction::run($document, $account, siteId: $siteId, issuer: $issuer);
    $unsigned = Str::before($url, '&signature=');
    $tampered = str_replace('signature=', 'signature=0', $url);

    $this->get($unsigned)->assertForbidden();
    $this->get($tampered)->assertForbidden();
    $this->post($tampered, ['publication' => $publication->content_hash, 'confirm' => '1'])->assertForbidden();

    $expired = CreateDocumentAcceptanceUrlAction::run($document, $account, expiresAt: now()->addMinute()->toImmutable(), siteId: $siteId, issuer: $issuer);
    $this->travel(2)->minutes();

    $this->get($expired)->assertForbidden();

    $document->forceFill(['status' => DocumentStatusEnum::Archived])->save();

    $this->get($url)->assertNotFound();
    $this->post($url, ['publication' => $publication->content_hash, 'confirm' => '1'])->assertNotFound();
    expect(DocumentAcceptance::query()->count())->toBe(0);
});

it('requires explicit confirmation and refuses a version that was replaced after the page was opened', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $account = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $first = PublishDocumentAction::run($document, 'First text', versionLabel: 'v1', publishedAt: now()->subMinute());
    $url = CreateDocumentAcceptanceUrlAction::run($document, $account, siteId: $siteId, issuer: acceptanceLinkUser(role: 'super_admin'));

    $this->post($url, ['publication' => $first->content_hash])->assertSessionHasErrors('confirm');

    PublishDocumentAction::run($document->refresh(), 'Second text', versionLabel: 'v2');

    $this->post($url, ['publication' => $first->content_hash, 'confirm' => '1'])
        ->assertSessionHasErrors('publication');

    expect(DocumentAcceptance::query()->count())->toBe(0);

    $this->get($url)->assertOk()->assertSee('Second text')->assertDontSee('First text');
});

it('authorises the person issuing a link for the document and the site at issue time', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $otherSiteId = createDocumentAcceptanceLinkSite(default: false);
    $account = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');

    Permission::findOrCreate('Update:Document', 'web');
    $editor = acceptanceLinkUser(permission: 'Update:Document');
    $reader = acceptanceLinkUser();

    expect(fn (): string => CreateDocumentAcceptanceUrlAction::run($document, $account, siteId: $siteId, issuer: $reader))
        ->toThrow(AuthorizationException::class)
        // A site-scoped editor cannot issue an unscoped link.
        ->and(fn (): string => CreateDocumentAcceptanceUrlAction::run($document, $account, siteId: null, issuer: $editor))
        ->toThrow(AuthorizationException::class)
        // A link for another site than the person belongs to is refused.
        ->and(fn (): string => CreateDocumentAcceptanceUrlAction::run($document, $account, siteId: $otherSiteId, issuer: acceptanceLinkUser(role: 'super_admin')))
        ->toThrow(AuthorizationException::class);

    $draft = RegisterDocumentAction::run('draft-terms', 'Draft terms');

    expect(fn (): string => CreateDocumentAcceptanceUrlAction::run($draft, $account, siteId: $siteId, issuer: acceptanceLinkUser(role: 'super_admin')))
        ->toThrow(AuthorizationException::class);
});

it('offers portal customers a re-acceptance link when a document they accepted has a newer version', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $account = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    PublishDocumentAction::run($document, 'First text', versionLabel: 'v1', publishedAt: now()->subDay());

    RecordDocumentAcceptanceAction::run($document->key, acceptor: $account, context: 'customer_portal');

    expect(portalAcceptanceActionItems($account))->toBe([])
        ->and(RequiresDocumentReAcceptanceAction::run($document, $account))->toBeFalse();

    $second = PublishDocumentAction::run($document->refresh(), 'Second text', versionLabel: 'v2');

    expect(RequiresDocumentReAcceptanceAction::run($document, $account))->toBeTrue();

    $items = portalAcceptanceActionItems($account);

    expect($items)->toHaveCount(1)
        ->and($items[0]->label)->toBe('Customer terms')
        ->and($items[0]->actionLabel)->toBe(__('capell-document-lifecycle::navigation.portal.review_and_accept'));

    $actionUrl = (string) $items[0]->actionUrl;

    $this->get($actionUrl)->assertOk()->assertSee('Second text');
    $this->post($actionUrl, ['publication' => $second->content_hash, 'confirm' => '1'])->assertRedirect($actionUrl);

    expect(portalAcceptanceActionItems($account))->toBe([])
        ->and(DocumentAcceptance::query()->latest('id')->first()?->document_publication_id)->toBe($second->getKey());
});

it('limits how often one link can be submitted', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $account = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $url = CreateDocumentAcceptanceUrlAction::run($document, $account, siteId: $siteId, issuer: acceptanceLinkUser(role: 'super_admin'));

    foreach (range(1, 10) as $attempt) {
        $this->post($url, ['publication' => 0])->assertSessionHasErrors();
    }

    $this->post($url, ['publication' => 0])->assertTooManyRequests();
});

it('trusts only the signed query string, never a link payload sent in the body', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $holder = createDocumentAcceptanceLinkAccount($siteId);
    $victim = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $issuer = acceptanceLinkUser(role: 'super_admin');

    $victimUrl = CreateDocumentAcceptanceUrlAction::run($document, $victim, expiresAt: now()->addMinute()->toImmutable(), siteId: $siteId, issuer: $issuer);
    parse_str((string) parse_url($victimUrl, PHP_URL_QUERY), $victimQuery);
    $victimPayload = $victimQuery['link'] ?? null;
    throw_unless(is_string($victimPayload), RuntimeException::class, 'Expected an encrypted link payload.');
    $this->travel(2)->minutes();
    $holderUrl = CreateDocumentAcceptanceUrlAction::run($document, $holder, siteId: $siteId, issuer: $issuer);

    $this->post($holderUrl, ['link' => $victimPayload, 'publication' => $publication->content_hash, 'confirm' => '1']);

    expect(DocumentAcceptance::query()->where('acceptor_id', $victim->getKey())->exists())->toBeFalse()
        ->and(DocumentAcceptance::query()->where('acceptor_id', $holder->getKey())->count())->toBe(1);

    // The lapsed payload is refused on its own, whatever URL carries it.
    expect(fn (): mixed => ResolveDocumentAcceptanceLinkAction::run($victimPayload))
        ->toThrow(AccessDeniedHttpException::class);
});

it('shows the form to each person until that person has accepted for the subject', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $subject = createDocumentAcceptanceLinkAccount($siteId);
    $first = createDocumentAcceptanceLinkAccount($siteId);
    $second = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $issuer = acceptanceLinkUser(role: 'super_admin');

    $firstUrl = CreateDocumentAcceptanceUrlAction::run($document, $first, subject: $subject, siteId: $siteId, issuer: $issuer);
    $secondUrl = CreateDocumentAcceptanceUrlAction::run($document, $second, subject: $subject, siteId: $siteId, issuer: $issuer);

    $this->post($firstUrl, ['publication' => $publication->content_hash, 'confirm' => '1'])->assertRedirect($firstUrl);

    $this->get($secondUrl)->assertOk()->assertSee('name="publication"', escape: false);
    $this->get($firstUrl)->assertOk()->assertDontSee('name="publication"', escape: false);

    // An acceptance given on behalf of another subject does not make the portal ask the acceptor again.
    PublishDocumentAction::run($document->refresh(), 'Terms text v2', versionLabel: 'v2');

    expect(portalAcceptanceActionItems($first))->toBe([]);
});

it('lets the database refuse a second link acceptance of the same version', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $account = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    $publication = PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $url = CreateDocumentAcceptanceUrlAction::run($document, $account, siteId: $siteId, issuer: acceptanceLinkUser(role: 'super_admin'));

    $this->post($url, ['publication' => $publication->content_hash, 'confirm' => '1']);
    $key = DocumentAcceptance::query()->sole()->acceptance_key;

    expect($key)->toBeString()->toHaveLength(64)
        ->and(fn (): mixed => RecordDocumentAcceptanceAction::run($document->key, acceptor: $account, subject: $account, acceptanceKey: $key))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('does not open links for a draft document even when it has a publication', function (): void {
    $siteId = createDocumentAcceptanceLinkSite();
    $account = createDocumentAcceptanceLinkAccount($siteId);
    $document = RegisterDocumentAction::run('customer-terms', 'Customer terms');
    PublishDocumentAction::run($document, 'Terms text', versionLabel: 'v1');
    $url = CreateDocumentAcceptanceUrlAction::run($document, $account, siteId: $siteId, issuer: acceptanceLinkUser(role: 'super_admin'));

    $document->refresh()->forceFill(['status' => DocumentStatusEnum::Draft])->save();

    $this->get($url)->assertNotFound();
    expect(fn (): string => CreateDocumentAcceptanceUrlAction::run($document->refresh(), $account, siteId: $siteId, issuer: acceptanceLinkUser(role: 'super_admin')))
        ->toThrow(AuthorizationException::class);
});

/**
 * @return list<PortalSelfServiceItemData>
 */
function portalAcceptanceActionItems(PortalAccount $account): array
{
    return array_values(collect(ResolvePortalSelfServiceItemsAction::run($account))
        ->filter(fn (PortalSelfServiceItemData $item): bool => $item->actionUrl !== null)
        ->all());
}

function acceptanceLinkUser(?string $role = null, ?string $permission = null): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role);
    }

    if ($permission !== null) {
        $user->givePermissionTo($permission);
    }

    return $user;
}

function createDocumentAcceptanceLinkAccount(int $siteId): PortalAccount
{
    return PortalAccount::query()->create([
        'site_id' => $siteId,
        'email' => 'customer-' . Str::random(6) . '@example.com',
        'display_name' => 'Customer Example',
    ]);
}

function createDocumentAcceptanceLinkSite(bool $default = true): int
{
    $attributes = [
        'name' => 'Document Acceptance Site ' . Str::random(4),
        'blueprint_id' => Blueprint::factory()->site()->create()->getKey(),
        'theme_id' => Theme::factory()->create([
            'blueprint_id' => Blueprint::factory()->theme()->create()->getKey(),
        ])->getKey(),
        'language_id' => (Language::query()->first() ?? Language::factory()->english()->create())->getKey(),
        'default' => $default,
        'status' => true,
    ];

    if (Schema::hasColumn('sites', 'uuid')) {
        $attributes['uuid'] = (string) Str::uuid();
    }

    return (int) DB::table('sites')->insertGetId($attributes);
}

it('keeps visitor links usable after the browser changes accounts or signs out', function (bool $signOut): void {
    $person = User::factory()->create();
    $document = RegisterDocumentAction::run('visitor-terms', 'Visitor terms');
    $publication = PublishDocumentAction::run($document, 'Visitor terms text', versionLabel: 'v1');
    $this->actingAs($person, 'web');
    $url = CreateDocumentAcceptanceUrlAction::run($document, $person);
    $this->get($url)->assertOk();

    if ($signOut) {
        Auth::guard('web')->logout();
    } else {
        $this->actingAs(User::factory()->create(), 'web');
    }

    $this->post($url, ['publication' => $publication->content_hash, 'confirm' => '1'])
        ->assertRedirect($url)
        ->assertSessionHas('capell_document_acceptance_status', __('capell-document-lifecycle::acceptance.recorded'));
    expect(DocumentAcceptance::query()->sole()->acceptor_id)->toBe($person->getKey());
    $this->get($url)->assertOk()->assertSee('You can close this page.')
        ->assertDontSee(__('capell-document-lifecycle::acceptance.write_interrupted'));
})->with(['different signed-in user' => false, 'signed out' => true]);
