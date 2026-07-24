<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string SUBJECT_LOOKUP_INDEX = 'legal_acceptances_acceptor_subject_lookup';

    /** @contract-migration-approved Widens subject identifiers without discarding existing values. */
    public function up(): void
    {
        if (! Schema::hasTable('legal_acceptances') || ! Schema::hasColumn('legal_acceptances', 'subject_id')) {
            return;
        }

        if (Schema::hasIndex('legal_acceptances', self::SUBJECT_LOOKUP_INDEX)) {
            Schema::table('legal_acceptances', function (Blueprint $table): void {
                $table->dropIndex(self::SUBJECT_LOOKUP_INDEX);
            });
        }

        Schema::table('legal_acceptances', function (Blueprint $table): void {
            $table->string('subject_id', 64)->nullable()->change();
            $table->index(
                ['acceptor_type', 'acceptor_id', 'subject_type', 'subject_id'],
                self::SUBJECT_LOOKUP_INDEX,
            );
        });
    }

    public function down(): void
    {
        // String subject identifiers cannot be narrowed safely after ULID or UUID
        // acceptances have been recorded.
    }
};
