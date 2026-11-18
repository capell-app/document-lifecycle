<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Support\Privacy;

use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class DocumentAcceptanceSubjectQuery
{
    /** @return Builder<DocumentAcceptance> */
    public static function for(Model $subject): Builder
    {
        $types = array_values(array_unique([$subject->getMorphClass(), $subject::class]));

        return DocumentAcceptance::query()->where(static fn (Builder $query): Builder => $query
            ->where(static fn (Builder $acceptor): Builder => $acceptor->whereIn('acceptor_type', $types)->where('acceptor_id', $subject->getKey()))
            ->orWhere(static fn (Builder $owner): Builder => $owner->whereIn('subject_type', $types)->where('subject_id', $subject->getKey())));
    }
}
