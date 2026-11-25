<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Bridges\CustomerPortal;

use Capell\Core\Facades\CapellCore;
use Capell\CustomerPortal\Contracts\PortalSelfServiceItemProvider;
use Capell\CustomerPortal\Data\PortalSelfServiceItemData;
use Capell\CustomerPortal\Enums\PortalSelfServiceItemType;
use Capell\CustomerPortal\Models\PortalAccount;
use Capell\CustomerPortal\Support\PortalSelfServiceItemRegistry;
use Capell\DocumentLifecycle\Actions\CreateDocumentAcceptanceUrlAction;
use Capell\DocumentLifecycle\Actions\RequiresDocumentReAcceptanceAction;
use Capell\DocumentLifecycle\Enums\DocumentStatusEnum;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder;

final class DocumentLifecyclePortalSelfServiceItemProvider implements PortalSelfServiceItemProvider
{
    /** Lists this package in the Customer Portal self-service area, only when Customer Portal is installed. */
    public static function register(Application $app): void
    {
        if (! CapellCore::isPackageAvailable('capell-app/customer-portal')) {
            return;
        }

        $app->make(PortalSelfServiceItemRegistry::class)->register('document-lifecycle.acceptances', self::class);
    }

    /**
     * @return iterable<PortalSelfServiceItemData>
     */
    public function selfServiceItemsFor(PortalAccount $portalAccount): iterable
    {
        return [
            ...$this->reAcceptanceItems($portalAccount),
            ...$this->acceptedItems($portalAccount),
        ];
    }

    /**
     * Documents the account accepted before that now have a newer version, each with
     * the account's own signed link to read and accept it.
     *
     * @return list<PortalSelfServiceItemData>
     */
    private function reAcceptanceItems(PortalAccount $portalAccount): array
    {
        // Only acceptances the account gave for itself count; one given on behalf of
        // another subject is that subject's agreement, not the account's.
        $documentKeys = DocumentAcceptance::query()
            ->where(function (Builder $query) use ($portalAccount): void {
                $query
                    ->where(function (Builder $query) use ($portalAccount): void {
                        $query
                            ->whereIn('subject_type', $this->portalAccountMorphTypes())
                            ->where('subject_id', $portalAccount->getKey());
                    })
                    ->orWhere(function (Builder $query) use ($portalAccount): void {
                        $query
                            ->whereNull('subject_type')
                            ->whereIn('acceptor_type', $this->portalAccountMorphTypes())
                            ->where('acceptor_id', $portalAccount->getKey());
                    });
            })
            ->distinct()
            ->pluck('document_key');

        return array_values(Document::query()
            ->whereIn('key', $documentKeys)
            ->where('status', DocumentStatusEnum::Active)
            ->orderBy('title')
            ->get()
            ->filter(fn (Document $document): bool => RequiresDocumentReAcceptanceAction::run($document, $portalAccount))
            ->map(fn (Document $document): PortalSelfServiceItemData => new PortalSelfServiceItemData(
                key: 'document-lifecycle.re-acceptance.' . $document->key,
                type: PortalSelfServiceItemType::Document,
                label: $document->title,
                description: __('capell-document-lifecycle::navigation.portal.re_acceptance_description'),
                status: __('capell-document-lifecycle::navigation.portal.re_acceptance_status'),
                actionUrl: CreateDocumentAcceptanceUrlAction::run($document, $portalAccount, siteId: $portalAccount->site_id),
                actionLabel: __('capell-document-lifecycle::navigation.portal.review_and_accept'),
            ))
            ->all());
    }

    /**
     * @return list<PortalSelfServiceItemData>
     */
    private function acceptedItems(PortalAccount $portalAccount): array
    {
        return array_values($this->forAccount(DocumentAcceptance::query(), $portalAccount)
            ->with(['publication.document'])
            ->latest('accepted_at')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (DocumentAcceptance $acceptance): PortalSelfServiceItemData => new PortalSelfServiceItemData(
                key: 'document-lifecycle.acceptance.' . $acceptance->getKey(),
                type: PortalSelfServiceItemType::Document,
                label: $acceptance->publication?->document?->title ?? $acceptance->document_key,
                description: __('capell-document-lifecycle::navigation.portal.acceptance_description', [
                    'version' => $acceptance->document_version,
                ]),
                status: __('capell-document-lifecycle::navigation.portal.accepted_status'),
                occurredAt: $acceptance->accepted_at,
                meta: [
                    'acceptance_id' => (int) $acceptance->getKey(),
                    'document_key' => $acceptance->document_key,
                    'document_version' => $acceptance->document_version,
                    'document_publication_id' => $acceptance->document_publication_id,
                ],
            ))
            ->all());
    }

    /**
     * @param  Builder<DocumentAcceptance>  $query
     * @return Builder<DocumentAcceptance>
     */
    private function forAccount(Builder $query, PortalAccount $portalAccount): Builder
    {
        return $query->where(function (Builder $query) use ($portalAccount): void {
            $query
                ->where(function (Builder $query) use ($portalAccount): void {
                    $query
                        ->whereIn('acceptor_type', $this->portalAccountMorphTypes())
                        ->where('acceptor_id', $portalAccount->getKey());
                })
                ->orWhere(function (Builder $query) use ($portalAccount): void {
                    $query
                        ->whereIn('subject_type', $this->portalAccountMorphTypes())
                        ->where('subject_id', $portalAccount->getKey());
                });
        });
    }

    /**
     * @return list<string>
     */
    private function portalAccountMorphTypes(): array
    {
        return [
            'portal_account',
            PortalAccount::class,
        ];
    }
}
