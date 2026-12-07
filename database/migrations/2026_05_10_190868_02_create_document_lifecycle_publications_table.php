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
        if (TableName::existsAndIsOwned('document_lifecycle_publications', basename(__FILE__, '.php'))) {
            return;
        }

        Schema::create(TableName::resolve('document_lifecycle_publications'), function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained(TableName::resolve('document_lifecycle_documents'))->cascadeOnDelete();
            $table->unsignedBigInteger('published_revision_id')->nullable()->index(TableName::index('document_lifecycle_publications', 'published_revision_id', 'index'));
            $table->string('version_label');
            $table->string('content_hash', 64);
            $table->nullableMorphs('published_actor', TableName::namedIndex('document_lifecycle_publications', 'document_lifecycle_publications_actor_idx'));
            $table->dateTime('published_at')->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'version_label'], TableName::index('document_lifecycle_publications', ['document_id', 'version_label'], 'unique'));
            $table->index(['document_id', 'published_at'], TableName::index('document_lifecycle_publications', ['document_id', 'published_at'], 'index'));
            $table->index(['document_id', 'content_hash'], TableName::index('document_lifecycle_publications', ['document_id', 'content_hash'], 'index'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('document_lifecycle_publications'));
    }
};
