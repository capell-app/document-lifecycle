<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Actions;

use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/** @method static bool run(Document|string $document, ?Model $subject) */
final class RequiresDocumentReAcceptanceAction
{
    use AsFake;
    use AsObject;

    public function handle(Document|string $document, ?Model $subject): bool
    {
        if (! $subject instanceof Model) {
            return false;
        }

        $resolvedDocument = is_string($document)
            ? Document::query()->where('key', $document)->first()
            : $document;

        if (! $resolvedDocument instanceof Document) {
            return false;
        }

        $latestPublication = $resolvedDocument->latestPublication();

        if (! $latestPublication instanceof DocumentPublication) {
            return false;
        }

        $types = array_values(array_unique([$subject->getMorphClass(), $subject::class]));

        // An acceptance about the subject counts, and so does one the subject gave for
        // itself without naming a separate subject (for example at sign-up).
        $latestAcceptance = DocumentAcceptance::query()
            ->where('document_key', $resolvedDocument->key)
            ->where(function (Builder $query) use ($subject, $types): void {
                $query
                    ->where(function (Builder $query) use ($subject, $types): void {
                        $query->whereIn('subject_type', $types)->where('subject_id', $subject->getKey());
                    })
                    ->orWhere(function (Builder $query) use ($subject, $types): void {
                        $query
                            ->whereNull('subject_type')
                            ->whereIn('acceptor_type', $types)
                            ->where('acceptor_id', $subject->getKey());
                    });
            })
            ->latest('accepted_at')
            ->latest('id')
            ->first();

        if (! $latestAcceptance instanceof DocumentAcceptance) {
            return true;
        }

        return $latestAcceptance->document_publication_id !== $this->modelKey($latestPublication)
            || $latestAcceptance->document_hash !== $latestPublication->content_hash;
    }

    private function modelKey(Model $model): int
    {
        $key = $model->getKey();

        return is_int($key) ? $key : 0;
    }
}
