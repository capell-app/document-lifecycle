<?php

declare(strict_types=1);

use Capell\Tests\Support\PrefixedIndexRenameScenario;
use Capell\Tests\Support\RequestedServerDatabase;
use Illuminate\Support\Facades\DB;

/** @return list<array{string, list<string>, string}> base table, columns, index type of each long name under capell_ */
function documentLifecycleLongIndexNames(): array
{
    return [
        ['document_lifecycle_publications', ['published_revision_id'], 'index'],
        ['document_lifecycle_publications', ['document_id', 'version_label'], 'unique'],
        ['document_lifecycle_publications', ['document_id', 'published_at'], 'index'],
        ['document_lifecycle_publications', ['document_id', 'content_hash'], 'index'],
    ];
}

function runDocumentLifecycleShortenIndexNamesMigration(): void
{
    $migration = require dirname(__DIR__, 2) . '/database/migrations/2026_12_06_000001_shorten_prefixed_document_lifecycle_index_names.php';
    $migration->up();
}

afterEach(function (): void {
    RequestedServerDatabase::restore(static fn () => PrefixedIndexRenameScenario::drop(documentLifecycleLongIndexNames()));
});

it('renames the long document lifecycle index names a prefixed install holds to the names a fresh install gets, once', function (bool $truncated): void {
    $driver = RequestedServerDatabase::use();
    $expected = PrefixedIndexRenameScenario::create(documentLifecycleLongIndexNames(), $truncated);

    // Every name fits once truncated to 63; whole names over 64 cannot exist on MySQL or MariaDB. SQLite keeps no
    // foreign-key names, so a package whose long names are all foreign keys is proven on the other databases.
    expect($truncated && ($driver !== 'sqlite' || array_diff(array_column(documentLifecycleLongIndexNames(), 2), ['foreign']) !== []) ? array_merge(...array_values($expected['indexes']), ...array_values($expected['foreign'])) : [true])->not->toBeEmpty();

    runDocumentLifecycleShortenIndexNamesMigration();
    $renamed = PrefixedIndexRenameScenario::names(documentLifecycleLongIndexNames());
    runDocumentLifecycleShortenIndexNamesMigration();

    expect($driver)->toBe(in_array(getenv('DB_CONNECTION'), ['mysql', 'mariadb'], true) ? getenv('DB_CONNECTION') : 'sqlite')
        ->and($renamed)->toBe($expected)
        ->and(PrefixedIndexRenameScenario::names(documentLifecycleLongIndexNames()))->toBe($renamed);
})->with([
    'whole names, as SQLite keeps them and MySQL keeps those of 64 characters' => false,
    'names PostgreSQL truncated to 63 characters' => true,
]);

it('changes no schema on an install without a table prefix', function (): void {
    config(['capell.database.table_prefix' => '']);
    DB::enableQueryLog();

    runDocumentLifecycleShortenIndexNamesMigration();

    expect(array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => preg_match('/^\s*(alter|create|drop)\b/i', $query) === 1))->toBe([]);
});
