<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Models\Builders;

use Capell\DocumentLifecycle\Exceptions\PublicationEvidenceProtectedException;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Query builder for recorded acceptances. What was accepted, by whom and when is
 * legal evidence, so bulk writes cannot change or remove it. The one permitted
 * write is privacy minimisation: clearing the personal request data (hashed IP
 * address, hashed user agent and free-form metadata) once its retention period
 * ends, which leaves the evidence itself intact.
 *
 * Writes made with the raw query builder (DB::table() or toBase()) are outside
 * the supported boundary.
 *
 * @template TModel of DocumentAcceptance
 *
 * @extends Builder<TModel>
 */
class DocumentAcceptanceBuilder extends Builder
{
    /** Personal request data that retention policy may clear. */
    public const array MINIMISABLE_ATTRIBUTES = ['ip_hash', 'user_agent_hash', 'metadata'];

    /**
     * True when the changed values only clear personal request data, the single
     * update an acceptance permits.
     *
     * @param  array<array-key, mixed>  $values
     */
    public static function isPrivacyMinimisation(array $values, Model $model): bool
    {
        $updatedAt = $model->usesTimestamps() ? $model->getUpdatedAtColumn() : null;

        foreach ($values as $attribute => $value) {
            if ($attribute === $updatedAt) {
                continue;
            }

            if (! in_array($attribute, self::MINIMISABLE_ATTRIBUTES, true) || $value !== null) {
                return false;
            }
        }

        return $values !== [];
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    #[Override]
    public function update(array $values): int
    {
        throw_unless(self::isPrivacyMinimisation($values, $this->getModel()), PublicationEvidenceProtectedException::acceptanceImmutable());

        return parent::update($values);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<array-key, mixed>|string  $uniqueBy
     * @param  array<array-key, mixed>|null  $update
     */
    #[Override]
    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }

    /**
     * @param  array<array-key, string>|string|null  $column
     */
    #[Override]
    public function touch($column = null): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }

    /**
     * @param  array<array-key, mixed>  $extra
     */
    #[Override]
    public function increment($column, $amount = 1, array $extra = []): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }

    /**
     * @param  array<array-key, mixed>  $extra
     */
    #[Override]
    public function decrement($column, $amount = 1, array $extra = []): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }

    /**
     * @param  array<array-key, mixed>  $columns
     * @param  array<array-key, mixed>  $extra
     */
    #[Override]
    public function incrementEach(array $columns, array $extra = []): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }

    /**
     * @param  array<array-key, mixed>  $columns
     * @param  array<array-key, mixed>  $extra
     */
    #[Override]
    public function decrementEach(array $columns, array $extra = []): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }

    #[Override]
    public function delete(): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }

    #[Override]
    public function forceDelete(): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }

    /**
     * Forwarded to the query builder by Builder::__call(), so it is refused here.
     */
    public function truncate(): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }

    /**
     * Forwarded to the query builder by Builder::__call(), so it is refused here.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>|callable  $values
     */
    public function updateOrInsert(array $attributes, array|callable $values = []): never
    {
        throw PublicationEvidenceProtectedException::acceptanceImmutable();
    }
}
