<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private bool $addedDocumentPublicationIdColumn = false;

    private bool $addedDocumentHashColumn = false;

    private bool $addedDocumentPublicationIndex = false;

    private bool $addedAcceptorSubjectIndex = false;

    public function up(): void
    {
        if (! TableName::existsAndIsOwned('legal_acceptances', basename(__FILE__, '.php'))) {
            Schema::create(TableName::resolve('legal_acceptances'), function (Blueprint $table): void {
                $table->id();
                $table->nullableMorphs('acceptor');
                $table->nullableMorphs('subject');
                $table->string('document_key')->index();
                $table->string('document_version');
                $table->foreignId('document_publication_id')->nullable()->constrained(TableName::resolve('document_lifecycle_publications'))->nullOnDelete();
                $table->string('document_hash', 64)->nullable();
                $table->string('legal_bundle_version')->nullable();
                $table->string('legal_bundle_hash', 64)->nullable();
                $table->json('legal_document_versions')->nullable();
                $table->dateTime('accepted_at')->index();
                $table->string('context')->nullable()->index();
                $table->string('ip_hash', 64)->nullable();
                $table->string('user_agent_hash', 64)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['document_key', 'document_version']);
                $table->index(['document_key', 'document_publication_id'], TableName::namedIndex('legal_acceptances', 'legal_acceptances_doc_publication_lookup'));
                $table->index(['acceptor_type', 'acceptor_id', 'subject_type', 'subject_id'], TableName::namedIndex('legal_acceptances', 'legal_acceptances_acceptor_subject_lookup'));
            });

            return;
        }

        $needsDocumentPublicationIdColumn = ! Schema::hasColumn(TableName::resolve('legal_acceptances'), 'document_publication_id');
        $needsDocumentHashColumn = ! Schema::hasColumn(TableName::resolve('legal_acceptances'), 'document_hash');

        Schema::table(TableName::resolve('legal_acceptances'), function (Blueprint $table): void {
            if (! Schema::hasColumn(TableName::resolve('legal_acceptances'), 'document_publication_id')) {
                $table->foreignId('document_publication_id')
                    ->nullable()
                    ->after('document_version')
                    ->constrained(TableName::resolve('document_lifecycle_publications'))
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn(TableName::resolve('legal_acceptances'), 'document_hash')) {
                $table->string('document_hash', 64)->nullable()->after('document_publication_id');
            }
        });

        $this->addedDocumentPublicationIdColumn = $needsDocumentPublicationIdColumn;
        $this->addedDocumentHashColumn = $needsDocumentHashColumn;

        if (! Schema::hasIndex(TableName::resolve('legal_acceptances'), ['document_key', 'document_publication_id'])) {
            Schema::table(TableName::resolve('legal_acceptances'), function (Blueprint $table): void {
                $table->index(['document_key', 'document_publication_id'], TableName::namedIndex('legal_acceptances', 'legal_acceptances_doc_publication_lookup'));
            });

            $this->addedDocumentPublicationIndex = true;
        }

        if (! Schema::hasIndex(TableName::resolve('legal_acceptances'), ['acceptor_type', 'acceptor_id', 'subject_type', 'subject_id'])) {
            Schema::table(TableName::resolve('legal_acceptances'), function (Blueprint $table): void {
                $table->index(['acceptor_type', 'acceptor_id', 'subject_type', 'subject_id'], TableName::namedIndex('legal_acceptances', 'legal_acceptances_acceptor_subject_lookup'));
            });

            $this->addedAcceptorSubjectIndex = true;
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(TableName::resolve('legal_acceptances'))) {
            return;
        }

        $hasDocumentPublicationForeignKey = $this->hasDocumentPublicationForeignKey();
        $shouldDropDocumentPublicationIdColumn = $this->addedDocumentPublicationIdColumn || $hasDocumentPublicationForeignKey;
        $shouldDropDocumentHashColumn = $this->addedDocumentHashColumn || $hasDocumentPublicationForeignKey;

        if (
            Schema::hasIndex(TableName::resolve('legal_acceptances'), TableName::namedIndex('legal_acceptances', 'legal_acceptances_doc_publication_lookup'))
            && ($this->addedDocumentPublicationIndex || $shouldDropDocumentPublicationIdColumn)
        ) {
            Schema::table(TableName::resolve('legal_acceptances'), function (Blueprint $table): void {
                $table->dropIndex(TableName::namedIndex('legal_acceptances', 'legal_acceptances_doc_publication_lookup'));
            });
        }

        if (
            Schema::hasIndex(TableName::resolve('legal_acceptances'), TableName::namedIndex('legal_acceptances', 'legal_acceptances_acceptor_subject_lookup'))
            && $this->addedAcceptorSubjectIndex
        ) {
            Schema::table(TableName::resolve('legal_acceptances'), function (Blueprint $table): void {
                $table->dropIndex(TableName::namedIndex('legal_acceptances', 'legal_acceptances_acceptor_subject_lookup'));
            });
        }

        if (
            $hasDocumentPublicationForeignKey
            || $shouldDropDocumentPublicationIdColumn
            || $shouldDropDocumentHashColumn
        ) {
            Schema::table(TableName::resolve('legal_acceptances'), function (Blueprint $table) use (
                $hasDocumentPublicationForeignKey,
                $shouldDropDocumentPublicationIdColumn,
                $shouldDropDocumentHashColumn,
            ): void {
                if ($hasDocumentPublicationForeignKey) {
                    // A later migration replaces the conventionally named key with
                    // a restricting one, so drop every key on the column by the
                    // name the schema reports (SQLite has no names: drop by column).
                    foreach ($this->documentPublicationForeignKeyNames() as $foreignKeyName) {
                        $table->dropForeign($foreignKeyName ?? ['document_publication_id']);
                    }
                }

                if (
                    $shouldDropDocumentPublicationIdColumn
                    && Schema::hasColumn(TableName::resolve('legal_acceptances'), 'document_publication_id')
                ) {
                    $table->dropColumn('document_publication_id');
                }

                if (
                    $shouldDropDocumentHashColumn
                    && Schema::hasColumn(TableName::resolve('legal_acceptances'), 'document_hash')
                ) {
                    $table->dropColumn('document_hash');
                }
            });
        }
    }

    private function hasDocumentPublicationForeignKey(): bool
    {
        return $this->documentPublicationForeignKeyNames() !== [];
    }

    /**
     * @return list<string|null>
     */
    private function documentPublicationForeignKeyNames(): array
    {
        if (! Schema::hasColumn(TableName::resolve('legal_acceptances'), 'document_publication_id')) {
            return [];
        }

        $names = [];

        foreach (Schema::getForeignKeys(TableName::resolve('legal_acceptances')) as $foreignKey) {
            if (
                ($foreignKey['columns'] ?? []) === ['document_publication_id']
                && $foreignKey['foreign_table'] === TableName::resolve('document_lifecycle_publications')
            ) {
                $name = $foreignKey['name'] ?? null;
                $names[] = is_string($name) && $name !== '' ? $name : null;
            }
        }

        // SQLite reports no names; one drop by column removes every key on it.
        return in_array(null, $names, true) ? [null] : $names;
    }
};
