<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Capell\DocumentLifecycle\Data\DocumentAcceptanceLinkData;
use Capell\DocumentLifecycle\Data\ResolvedDocumentAcceptanceLinkData;
use Capell\DocumentLifecycle\Enums\DocumentStatusEnum;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Crypt;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Turns the encrypted part of a signed acceptance link back into the document,
 * its latest publication and the people it was issued for. Anything that no
 * longer resolves fails closed with a not-found response.
 *
 * @method static ResolvedDocumentAcceptanceLinkData run(string $encryptedLink)
 */
final class ResolveDocumentAcceptanceLinkAction
{
    use AsFake;
    use AsObject;

    public function handle(string $encryptedLink): ResolvedDocumentAcceptanceLinkData
    {
        try {
            $link = DocumentAcceptanceLinkData::from(json_decode(Crypt::decryptString($encryptedLink), true, flags: JSON_THROW_ON_ERROR));
        } catch (Throwable) {
            throw new NotFoundHttpException;
        }

        // The payload carries its own expiry, so it cannot outlive the link it was issued in.
        if ($link->expiresAt <= now()->getTimestamp()) {
            throw new AccessDeniedHttpException;
        }

        // Only a document in force can be accepted: draft and archived documents stop their links.
        $document = Document::query()
            ->where('key', $link->documentKey)
            ->where('status', DocumentStatusEnum::Active)
            ->first();
        $publication = $document instanceof Document
            ? ResolveLatestDocumentPublicationAction::make()->forDocument($document)
            : null;
        $acceptor = $this->model($link->acceptorType, $link->acceptorId);
        $subject = $this->model($link->subjectType, $link->subjectId);

        if (! $document instanceof Document || ! $publication instanceof DocumentPublication || ! $acceptor instanceof Model || ! $subject instanceof Model) {
            throw new NotFoundHttpException;
        }

        return new ResolvedDocumentAcceptanceLinkData(
            link: $link,
            document: $document,
            publication: $publication,
            acceptor: $acceptor,
            subject: $subject,
        );
    }

    private function model(string $type, int|string $id): ?Model
    {
        $class = Relation::getMorphedModel($type) ?? $type;

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return $class::query()->find($id);
    }
}
