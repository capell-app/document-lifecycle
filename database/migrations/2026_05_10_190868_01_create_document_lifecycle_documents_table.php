<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (TableName::existsAndIsOwned('document_lifecycle_documents', basename(__FILE__, '.php'))) {
            return;
        }

        Schema::create(TableName::resolve('document_lifecycle_documents'), function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('title');
            $table->string('status', 32)->default('draft')->index();
            $table->nullableMorphs('documentable', TableName::namedIndex('document_lifecycle_documents', 'document_lifecycle_docs_documentable_idx'));
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('document_lifecycle_documents'));
    }
};
