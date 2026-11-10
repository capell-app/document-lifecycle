<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Models\Builders;

use Capell\DocumentLifecycle\Exceptions\PublicationEvidenceProtectedException;
use Capell\DocumentLifecycle\Models\DocumentPublication;
use Illuminate\Database\Eloquent\Builder;
use Override;

/**
 * Query builder for published document versions. A publication is the exact
 * text someone accepted, so every bulk write that would change or remove an
 * existing row is refused here, the same as a single model save or delete.
 *
 * Writes made with the raw query builder (DB::table() or toBase()) are outside
 * the supported boundary; the database still refuses deleting a publication
 * that acceptances reference.
 *
 * @extends Builder<DocumentPublication>
 */
final class DocumentPublicationBuilder extends Builder
{
    /**
     * @param  array<array-key, mixed>  $values
     */
    #[Override]
    public function update(array $values): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<array-key, mixed>|string  $uniqueBy
     * @param  array<array-key, mixed>|null  $update
     */
    #[Override]
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    /**
     * @param  array<array-key, string>|string|null  $column
     */
    #[Override]
    public function touch($column = null): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    /**
     * @param  array<array-key, mixed>  $extra
     */
    #[Override]
    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    /**
     * @param  array<array-key, mixed>  $extra
     */
    #[Override]
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    /**
     * @param  array<array-key, mixed>  $columns
     * @param  array<array-key, mixed>  $extra
     */
    #[Override]
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    /**
     * @param  array<array-key, mixed>  $columns
     * @param  array<array-key, mixed>  $extra
     */
    #[Override]
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    #[Override]
    public function delete(): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    #[Override]
    public function forceDelete(): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    /**
     * Forwarded to the query builder by Builder::__call(), so it is refused here.
     */
    public function truncate(): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }

    /**
     * Forwarded to the query builder by Builder::__call(), so it is refused here.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>|callable  $values
     */
    public function updateOrInsert(array $attributes, array|callable $values = []): never
    {
        throw PublicationEvidenceProtectedException::publicationImmutable();
    }
}
