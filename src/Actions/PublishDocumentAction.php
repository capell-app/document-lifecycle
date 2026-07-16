<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Capell\DocumentLifecycle\Data\DocumentPublicationMetadataData;
use Capell\DocumentLifecycle\Enums\DocumentStatusEnum;
use Capell\DocumentLifecycle\Exceptions\DocumentContentConflictException;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Capell\PublishingStudio\Models\PublishingRevision;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static DocumentPublication run(Document $document, array<string, mixed>|string|Model $content, ?PublishingRevision $publishedRevision = null, ?string $versionLabel = null, ?Model $publishedActor = null, ?CarbonInterface $publishedAt = null, array<string, mixed> $metadata = [])
 */
final class PublishDocumentAction
{
    use AsFake;
    use AsObject;

    /**
     * @param  array<string, mixed>|string|Model  $content
     * @param  array<string, mixed>  $metadata
     */
    public function handle(
        Document $document,
        array|string|Model $content,
        ?PublishingRevision $publishedRevision = null,
        ?string $versionLabel = null,
        ?Model $publishedActor = null,
        ?CarbonInterface $publishedAt = null,
        array $metadata = [],
    ): DocumentPublication {
        $publishedAt ??= now();
        $versionLabel ??= $this->versionLabel($publishedRevision, $publishedAt);
        $contentHash = ComputeDocumentContentHashAction::run($content);
        if (! is_string($contentHash)) {
            throw new LogicException('Document content hashing must return a string.');
        }
        $publicationMetadata = $this->publicationMetadata($content, $metadata);

        return DB::transaction(function () use ($document, $publishedRevision, $versionLabel, $publishedActor, $publishedAt, $publicationMetadata, $contentHash): DocumentPublication {
            $lockedDocument = Document::query()
                ->whereKey($document->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $publication = $lockedDocument->publications()
                ->where('version_label', $versionLabel)
                ->first();

            if ($publication instanceof DocumentPublication) {
                $this->assertSameContentHash($lockedDocument, $publication, $contentHash);
                $this->activateDocument($lockedDocument);

                return $publication;
            }

            try {
                $publication = $lockedDocument->publications()->create([
                    'published_revision_id' => $publishedRevision?->getKey(),
                    'version_label' => $versionLabel,
                    'content_hash' => $contentHash,
                    'published_actor_type' => $this->morphType($publishedActor),
                    'published_actor_id' => $publishedActor?->getKey(),
                    'published_at' => $publishedAt,
                    'metadata' => $publicationMetadata,
                ]);
            } catch (QueryException $exception) {
                if (! $this->isUniqueConstraintViolation($exception)) {
                    throw $exception;
                }

                $publication = $lockedDocument->publications()
                    ->where('version_label', $versionLabel)
                    ->firstOrFail();

                $this->assertSameContentHash($lockedDocument, $publication, $contentHash);
            }

            $this->activateDocument($lockedDocument);

            return $publication;
        });
    }

    private function assertSameContentHash(Document $document, DocumentPublication $publication, string $contentHash): void
    {
        if (hash_equals($publication->content_hash, $contentHash)) {
            return;
        }

        throw DocumentContentConflictException::forPublication($document, $publication);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');

        return in_array($sqlState, ['23000', '23505'], true)
            || str_contains($exception->getMessage(), 'document_lifecycle_publications_document_id_version_label_unique');
    }

    private function activateDocument(Document $document): void
    {
        if ($document->status === DocumentStatusEnum::Active) {
            return;
        }

        $document->forceFill(['status' => DocumentStatusEnum::Active])->save();
    }

    private function versionLabel(?PublishingRevision $revision, CarbonInterface $publishedAt): string
    {
        if ($revision instanceof PublishingRevision) {
            return 'r' . $revision->version;
        }

        return $publishedAt->format('Y-m-d.His');
    }

    private function morphType(?Model $model): ?string
    {
        if (! $model instanceof Model) {
            return null;
        }

        $alias = array_search($model::class, Relation::morphMap(), true);

        return is_string($alias) ? $alias : $model::class;
    }

    /**
     * @param  array<string, mixed>|string|Model  $content
     * @param  array<string, mixed>  $metadata
     */
    private function publicationMetadata(array|string|Model $content, array $metadata): DocumentPublicationMetadataData
    {
        return DocumentPublicationMetadataData::withContentSnapshot(
            metadata: $metadata,
            snapshot: $this->snapshot($content),
            format: is_string($content) ? 'text' : 'json',
        );
    }

    /**
     * @param  array<string, mixed>|string|Model  $content
     */
    private function snapshot(array|string|Model $content): string
    {
        if (is_string($content)) {
            return $content;
        }

        $payload = $content instanceof Model ? $content->getAttributes() : $content;

        return json_encode(
            $this->normalise($payload),
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    private function normalise(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map($this->normalise(...), $value);
    }
}
