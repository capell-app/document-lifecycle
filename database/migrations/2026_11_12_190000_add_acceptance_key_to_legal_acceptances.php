<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An acceptance given through a signed link carries a one-way key for the
 * person, the subject and the publication they accepted. The unique index makes
 * the database refuse a second acceptance of the same version through a link,
 * even when two submissions race. Acceptances recorded any other way leave the
 * key empty, and empty keys never conflict.
 */
return new class extends Migration
{
    private const string TABLE = 'legal_acceptances';

    private const string INDEX = 'legal_acceptances_acceptance_key_unique';

    public function up(): void
    {
        if (! Schema::hasTable(TableName::resolve(self::TABLE)) || Schema::hasColumn(TableName::resolve(self::TABLE), 'acceptance_key')) {
            return;
        }

        Schema::table(TableName::resolve(self::TABLE), function (Blueprint $table): void {
            $table->string('acceptance_key', 64)->nullable();
            $table->unique('acceptance_key', TableName::namedIndex(self::TABLE, self::INDEX));
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(TableName::resolve(self::TABLE)) || ! Schema::hasColumn(TableName::resolve(self::TABLE), 'acceptance_key')) {
            return;
        }

        Schema::table(TableName::resolve(self::TABLE), function (Blueprint $table): void {
            $table->dropUnique(TableName::namedIndex(self::TABLE, self::INDEX));
            $table->dropColumn('acceptance_key');
        });
    }
};
