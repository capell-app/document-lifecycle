<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Capell\Core\Support\Permissions\SiteAccess;
use Capell\DocumentLifecycle\Data\DocumentAcceptanceContinuationData;
use Capell\DocumentLifecycle\Data\DocumentAcceptanceLinkData;
use Capell\DocumentLifecycle\Enums\DocumentStatusEnum;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Issues a signed, expiring link that lets one person read the latest published
 * version of a document and record their own acceptance of it.
 *
 * A staff issuer must be allowed to update the document and to work on the
 * link's site; an unscoped link needs a global actor. Without an issuer the
 * caller is trusted code acting for the person themselves (for example the
 * customer portal listing the account's own documents).
 *
 * @method static string run(Document $document, Model $acceptor, ?Model $subject = null, ?CarbonImmutable $expiresAt = null, ?int $siteId = null, ?Authenticatable $issuer = null, ?string $returnPath = null, ?string $authenticatedGuard = null, bool $interruptedWrite = false)
 */
final class CreateDocumentAcceptanceUrlAction
{
    use AsFake;
    use AsObject;

    public const string ROUTE = 'capell-document-lifecycle.acceptance.show';

    public const int DEFAULT_LIFETIME_DAYS = 14;

    public function handle(
        Document $document,
        Model $acceptor,
        ?Model $subject = null,
        ?CarbonImmutable $expiresAt = null,
        ?int $siteId = null,
        ?Authenticatable $issuer = null,
        ?string $returnPath = null,
        ?string $authenticatedGuard = null,
        bool $interruptedWrite = false,
    ): string {
        if ($issuer instanceof Authenticatable) {
            $this->authorizeIssuer($document, $siteId, $issuer);
        }

        throw_unless(
            Document::query()->whereKey($document->getKey())->where('status', DocumentStatusEnum::Active)->exists()
                && ResolveLatestDocumentPublicationAction::make()->forDocument($document) instanceof DocumentPublication,
            AuthorizationException::class,
            __('capell-document-lifecycle::acceptance.errors.no_publication'),
        );

        $subject ??= $acceptor;

        throw_unless(
            $this->belongsToSite($acceptor, $siteId) && $this->belongsToSite($subject, $siteId),
            AuthorizationException::class,
            __('capell-document-lifecycle::acceptance.errors.site_mismatch'),
        );

        $expiresAt ??= CarbonImmutable::now()->addDays(self::DEFAULT_LIFETIME_DAYS);

        $link = new DocumentAcceptanceLinkData(
            documentKey: $document->key,
            acceptorType: $acceptor->getMorphClass(),
            acceptorId: $this->key($acceptor),
            subjectType: $subject->getMorphClass(),
            subjectId: $this->key($subject),
            siteId: $siteId,
            expiresAt: $expiresAt->getTimestamp(),
            authenticatedGuard: $authenticatedGuard,
        );

        return URL::temporarySignedRoute(
            self::ROUTE,
            $expiresAt,
            array_filter([
                'link' => Crypt::encryptString($link->toJson()),
                'return' => DocumentAcceptanceContinuationData::forPath($returnPath)->path,
                'interrupted' => $interruptedWrite ? '1' : null,
            ], static fn (?string $value): bool => $value !== null),
        );
    }

    private function authorizeIssuer(Document $document, ?int $siteId, Authenticatable $issuer): void
    {
        throw_unless(Gate::forUser($issuer)->allows('update', $document), AuthorizationException::class);

        $access = SiteAccess::forActor($issuer);
        $allowed = $siteId === null ? $access->isGlobal() : $access->canSiteId($siteId);

        throw_unless($allowed, AuthorizationException::class);
    }

    /**
     * A person that records a site belongs to that site only; a link for another
     * site, or an unscoped link for a site-bound person, is refused.
     */
    private function belongsToSite(Model $model, ?int $siteId): bool
    {
        if (! $model->hasAttribute('site_id')) {
            return true;
        }

        $modelSiteId = $model->getAttribute('site_id');

        return $modelSiteId === null || ($siteId !== null && is_numeric($modelSiteId) && (int) $modelSiteId === $siteId);
    }

    private function key(Model $model): int|string
    {
        $key = $model->getKey();

        throw_unless(is_int($key) || is_string($key), AuthorizationException::class);

        return $key;
    }
}
