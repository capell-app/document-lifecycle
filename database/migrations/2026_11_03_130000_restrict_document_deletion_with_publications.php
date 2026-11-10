<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Capell\DocumentLifecycle\Support\Database\ForeignKeyReplacementStrategy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Published document text and the acceptances recorded against it are legal
 * evidence. Deleting a document used to cascade away its publications, and
 * deleting a publication set its acceptances' link to NULL, so the text and hash
 * an acceptance points at could disappear. Both foreign keys now RESTRICT, so
 * the database refuses those deletes even outside the application.
 *
 * Each existing constraint is found by inspecting the schema, not by assuming
 * its conventional name, and orphaned rows are checked first: the migration
 * fails before changing anything rather than leave a table without a guard.
 * Outside SQLite the restricting key is added before the old one is dropped, so
 * the column is never unprotected.
 *
 * This migration is forward-only: rolling it back keeps the restricting keys,
 * because restoring cascading deletes would make recorded evidence deletable.
 */
return new class extends Migration
{
    private const string DOCUMENTS = 'document_lifecycle_documents';

    private const string PUBLICATIONS = 'document_lifecycle_publications';

    private const string ACCEPTANCES = 'legal_acceptances';

    public function up(): void
    {
        $this->restrictPublicationDocumentKey();
        $this->restrictAcceptancePublicationKey();
    }

    public function down(): void
    {
        // Forward-only by design: reinstating ON DELETE CASCADE / SET NULL would
        // let deleting a document or publication silently destroy the evidence
        // of what was accepted. The restricting keys stay in place.
    }

    private function restrictPublicationDocumentKey(): void
    {
        $column = 'document_id';
        $restrictName = TableName::namedIndex('document_lifecycle_publications', 'dl_publications_document_id_restrict_fk');
        $existing = $this->keysToReplace(TableName::resolve(self::PUBLICATIONS), $column, TableName::resolve(self::DOCUMENTS));

        if ($existing === null) {
            return;
        }

        if ($this->rebuildsTables()) {
            Schema::table(TableName::resolve(self::PUBLICATIONS), fn (Blueprint $blueprint) => $this->replaceInRebuild($blueprint, $column, TableName::resolve(self::DOCUMENTS), $existing));

            return;
        }

        Schema::table(TableName::resolve(self::PUBLICATIONS), fn (Blueprint $blueprint) => $this->addRestrictingKey($blueprint, $column, TableName::resolve(self::DOCUMENTS), $restrictName));

        foreach ($this->namesToDrop($existing, $restrictName) as $name) {
            Schema::table(TableName::resolve(self::PUBLICATIONS), fn (Blueprint $blueprint) => $blueprint->dropForeign($name));
        }
    }

    private function restrictAcceptancePublicationKey(): void
    {
        $column = 'document_publication_id';
        $restrictName = TableName::namedIndex('legal_acceptances', 'legal_acceptances_publication_id_restrict_fk');
        $existing = $this->keysToReplace(TableName::resolve(self::ACCEPTANCES), $column, TableName::resolve(self::PUBLICATIONS));

        if ($existing === null) {
            return;
        }

        if ($this->rebuildsTables()) {
            Schema::table(TableName::resolve(self::ACCEPTANCES), fn (Blueprint $blueprint) => $this->replaceInRebuild($blueprint, $column, TableName::resolve(self::PUBLICATIONS), $existing));

            return;
        }

        Schema::table(TableName::resolve(self::ACCEPTANCES), fn (Blueprint $blueprint) => $this->addRestrictingKey($blueprint, $column, TableName::resolve(self::PUBLICATIONS), $restrictName));

        foreach ($this->namesToDrop($existing, $restrictName) as $name) {
            Schema::table(TableName::resolve(self::ACCEPTANCES), fn (Blueprint $blueprint) => $blueprint->dropForeign($name));
        }
    }

    /**
     * The keys on the column that must be replaced, or null when there is
     * nothing to do (no table, or every key already restricts). Fails before any
     * schema change when orphaned rows would make the restricting key invalid.
     *
     * @return list<array<string, mixed>>|null
     */
    private function keysToReplace(string $table, string $column, string $referencedTable): ?array
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column) || ! Schema::hasTable($referencedTable)) {
            return null;
        }

        $existing = $this->foreignKeys($table, $column, $referencedTable);

        if ($existing !== [] && array_all($existing, fn (array $foreignKey): bool => $this->restricts($foreignKey))) {
            return null;
        }

        $orphans = DB::table($table)
            ->whereNotNull($column)
            ->whereNotExists(static fn (Builder $query): Builder => $query
                ->selectRaw('1')
                ->from($referencedTable)
                ->whereColumn($referencedTable . '.id', $table . '.' . $column))
            ->count();

        throw_if($orphans > 0, RuntimeException::class, sprintf(
            '%d row(s) in [%s] reference a missing [%s] row through [%s]. Restore or correct them before migrating; the existing foreign key was left unchanged.',
            $orphans,
            $table,
            $referencedTable,
            $column,
        ));

        return $existing;
    }

    private function rebuildsTables(): bool
    {
        return resolve(ForeignKeyReplacementStrategy::class)->rebuildsTable(Schema::getConnection());
    }

    /**
     * @param  list<array<string, mixed>>  $existing
     */
    private function replaceInRebuild(Blueprint $blueprint, string $column, string $referencedTable, array $existing): void
    {
        if ($existing !== []) {
            $blueprint->dropForeign([$column]);
        }

        $blueprint->foreign($column)->references('id')->on($referencedTable)->restrictOnDelete();
    }

    private function addRestrictingKey(Blueprint $blueprint, string $column, string $referencedTable, string $restrictName): void
    {
        $blueprint->foreign($column, $restrictName)->references('id')->on($referencedTable)->restrictOnDelete();
    }

    /**
     * @param  list<array<string, mixed>>  $existing
     * @return list<string>
     */
    private function namesToDrop(array $existing, string $restrictName): array
    {
        $names = [];

        foreach ($existing as $foreignKey) {
            $name = $foreignKey['name'] ?? null;

            if (is_string($name) && $name !== '' && $name !== $restrictName) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function foreignKeys(string $table, string $column, string $referencedTable): array
    {
        $prefixedReference = Schema::getConnection()->getTablePrefix() . $referencedTable;

        return array_values(array_filter(
            Schema::getForeignKeys($table),
            static fn (array $foreignKey): bool => ($foreignKey['columns'] ?? null) === [$column]
                && in_array($foreignKey['foreign_table'] ?? null, [$referencedTable, $prefixedReference], true),
        ));
    }

    /**
     * @param  array<string, mixed>  $foreignKey
     */
    private function restricts(array $foreignKey): bool
    {
        $onDelete = $foreignKey['on_delete'] ?? null;

        return is_string($onDelete) && in_array(strtolower($onDelete), ['restrict', 'no action'], true);
    }
};
