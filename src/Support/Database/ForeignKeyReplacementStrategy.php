<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Support\Database;

use Illuminate\Database\Connection;

/**
 * Owned database compatibility seam for replacing a foreign key. SQLite names
 * no constraints and rebuilds the table for any foreign key change, so there
 * the old key must be replaced within that one rebuild; other drivers can add
 * the new key before dropping the old one.
 */
final class ForeignKeyReplacementStrategy
{
    public function rebuildsTable(Connection $connection): bool
    {
        return $connection->getDriverName() === 'sqlite';
    }
}
