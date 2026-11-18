<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Capell\DocumentLifecycle\Data\ResolvedDocumentAcceptanceLinkData;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Support\DocumentPublicationSnapshots;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Records the acceptance a person gives through their own acceptance link.
 *
 * The person must accept the version they were shown, identified by its content
 * hash: if a newer version was published after the page opened, nothing is
 * recorded. Each link acceptance carries a one-way key for the person, the
 * subject and the publication, which a unique index enforces, so a replayed or
 * racing submission returns the acceptance already recorded.
 *
 * @method static DocumentAcceptance run(ResolvedDocumentAcceptanceLinkData $resolved, string $shownContentHash, ?string $ipAddress = null, ?string $userAgent = null)
 */
final class AcceptDocumentFromLinkAction
{
    use AsFake;
    use AsObject;

    public const string CONTEXT = 'acceptance_link';

    public function handle(
        ResolvedDocumentAcceptanceLinkData $resolved,
        string $shownContentHash,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): DocumentAcceptance {
        $publication = $resolved->publication;

        // Without the published text there is nothing to prove what was agreed.
        if (! is_string(resolve(DocumentPublicationSnapshots::class)->content($publication))) {
            throw $this->invalid('no_publication');
        }

        if (! hash_equals($publication->content_hash, $shownContentHash)) {
            throw $this->invalid('version_changed');
        }

        $acceptanceKey = $this->acceptanceKey($resolved);

        try {
            $acceptance = Cache::lock('capell-document-lifecycle:acceptance-link:' . $acceptanceKey, 10)
                ->block(5, fn (): DocumentAcceptance => $this->existingAcceptance($resolved)
                    ?? $this->record($resolved, $acceptanceKey, $ipAddress, $userAgent));
        } catch (LockTimeoutException) {
            throw $this->invalid('busy');
        } catch (UniqueConstraintViolationException) {
            $acceptance = $this->existingAcceptance($resolved);
        }

        throw_unless($acceptance instanceof DocumentAcceptance, $this->invalid('busy'));

        return $acceptance;
    }

    /**
     * The acceptance this link's person already gave for its subject and the
     * latest publication, if any.
     */
    public function existingAcceptance(ResolvedDocumentAcceptanceLinkData $resolved): ?DocumentAcceptance
    {
        return DocumentAcceptance::query()
            ->where('acceptance_key', $this->acceptanceKey($resolved))
            ->first();
    }

    private function record(
        ResolvedDocumentAcceptanceLinkData $resolved,
        string $acceptanceKey,
        ?string $ipAddress,
        ?string $userAgent,
    ): DocumentAcceptance {
        return DB::transaction(function () use ($resolved, $acceptanceKey, $ipAddress, $userAgent): DocumentAcceptance {
            $acceptance = RecordDocumentAcceptanceAction::run(
                documentKey: $resolved->document->key,
                acceptor: $resolved->acceptor,
                subject: $resolved->subject,
                context: self::CONTEXT,
                metadata: $resolved->link->siteId === null ? [] : ['site_id' => $resolved->link->siteId],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                acceptanceKey: $acceptanceKey,
            );

            // A version published between the check above and this write is not what the person read.
            if ($acceptance->document_publication_id !== $resolved->publication->getKey()) {
                throw $this->invalid('version_changed');
            }

            return $acceptance;
        });
    }

    private function acceptanceKey(ResolvedDocumentAcceptanceLinkData $resolved): string
    {
        return hash('sha256', implode('|', [
            self::CONTEXT,
            $resolved->link->acceptorType,
            (string) $resolved->link->acceptorId,
            $resolved->link->subjectType,
            (string) $resolved->link->subjectId,
            (string) $resolved->publication->id,
            $resolved->publication->content_hash,
        ]));
    }

    private function invalid(string $reason): ValidationException
    {
        return ValidationException::withMessages([
            'publication' => __('capell-document-lifecycle::acceptance.errors.' . $reason),
        ]);
    }
}
