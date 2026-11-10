<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/../DocumentLifecycleTestCase.php';

function documentLifecycleRestrictEvidenceMigration(): object
{
    return require dirname(__DIR__, 2)
        . '/database/migrations/2026_11_03_130000_restrict_document_deletion_with_publications.php';
}

function documentLifecycleRunEvidenceMigration(object $migration, string $direction): void
{
    new ReflectionMethod($migration, $direction)->invoke($migration);
}

function documentLifecycleEvidenceForeignKeyRule(string $table, string $column): ?string
{
    foreach (Schema::getForeignKeys($table) as $foreignKey) {
        if (($foreignKey['columns'] ?? null) === [$column]) {
            return strtolower((string) $foreignKey['on_delete']);
        }
    }

    return null;
}

/**
 * Puts a table back in the state the migration finds on an existing install: the
 * original cascading (or nulling) key, named by the database's own convention.
 */
function documentLifecycleRestoreOriginalForeignKey(string $table, string $column, string $referencedTable, string $onDelete): void
{
    $names = collect(Schema::getForeignKeys($table))
        ->filter(fn (array $foreignKey): bool => ($foreignKey['columns'] ?? null) === [$column])
        ->pluck('name')
        ->all();

    Schema::table($table, function (Blueprint $blueprint) use ($names, $column): void {
        foreach ($names as $name) {
            $blueprint->dropForeign(is_string($name) && $name !== '' ? $name : [$column]);
        }
    });

    Schema::table($table, function (Blueprint $blueprint) use ($column, $referencedTable, $onDelete): void {
        $blueprint->foreign($column)->references('id')->on($referencedTable)->onDelete($onDelete);
    });
}

it('restricts both evidence foreign keys and keeps them when rolled back', function (): void {
    expect(documentLifecycleEvidenceForeignKeyRule('document_lifecycle_publications', 'document_id'))->toBeIn(['restrict', 'no action'])
        ->and(documentLifecycleEvidenceForeignKeyRule('legal_acceptances', 'document_publication_id'))->toBeIn(['restrict', 'no action']);

    documentLifecycleRunEvidenceMigration(documentLifecycleRestrictEvidenceMigration(), 'down');

    expect(documentLifecycleEvidenceForeignKeyRule('document_lifecycle_publications', 'document_id'))->toBeIn(['restrict', 'no action'])
        ->and(documentLifecycleEvidenceForeignKeyRule('legal_acceptances', 'document_publication_id'))->toBeIn(['restrict', 'no action']);
});

it('replaces the original cascading keys whatever the database named them', function (): void {
    documentLifecycleRestoreOriginalForeignKey('document_lifecycle_publications', 'document_id', 'document_lifecycle_documents', 'cascade');
    documentLifecycleRestoreOriginalForeignKey('legal_acceptances', 'document_publication_id', 'document_lifecycle_publications', 'set null');

    expect(documentLifecycleEvidenceForeignKeyRule('document_lifecycle_publications', 'document_id'))->toBe('cascade')
        ->and(documentLifecycleEvidenceForeignKeyRule('legal_acceptances', 'document_publication_id'))->toBe('set null');

    $migration = documentLifecycleRestrictEvidenceMigration();
    documentLifecycleRunEvidenceMigration($migration, 'up');
    // Running it again on a restricted schema changes nothing.
    documentLifecycleRunEvidenceMigration($migration, 'up');

    foreach ([['document_lifecycle_publications', 'document_id'], ['legal_acceptances', 'document_publication_id']] as [$table, $column]) {
        $keys = collect(Schema::getForeignKeys($table))->filter(fn (array $foreignKey): bool => ($foreignKey['columns'] ?? null) === [$column]);

        expect($keys)->toHaveCount(1)
            ->and(strtolower((string) $keys->first()['on_delete']))->toBe('restrict');
    }
});

it('fails before touching the existing key when orphaned rows would break the new one', function (): void {
    documentLifecycleRestoreOriginalForeignKey('document_lifecycle_publications', 'document_id', 'document_lifecycle_documents', 'cascade');

    // An orphan can only exist where the key was missing or checks were off.
    // SQLite ignores PRAGMA foreign_keys inside the test transaction, so defer
    // the check there instead; the transaction is rolled back, never committed.
    DB::getDriverName() === 'sqlite'
        ? DB::statement('PRAGMA defer_foreign_keys = ON')
        : Schema::disableForeignKeyConstraints();
    DB::table('document_lifecycle_publications')->insert([
        'document_id' => 987654,
        'version_label' => 'orphan',
        'content_hash' => str_repeat('c', 64),
        'published_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    if (DB::getDriverName() !== 'sqlite') {
        Schema::enableForeignKeyConstraints();
    }

    $migration = documentLifecycleRestrictEvidenceMigration();

    expect(fn () => documentLifecycleRunEvidenceMigration($migration, 'up'))->toThrow(RuntimeException::class, 'reference a missing [document_lifecycle_documents] row');

    expect(documentLifecycleEvidenceForeignKeyRule('document_lifecycle_publications', 'document_id'))->toBe('cascade');

    DB::table('document_lifecycle_publications')->where('document_id', 987654)->delete();
    documentLifecycleRunEvidenceMigration($migration, 'up');

    expect(documentLifecycleEvidenceForeignKeyRule('document_lifecycle_publications', 'document_id'))->toBe('restrict');
});
