<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Actions\BuildDocumentAcceptanceEvidenceCsvAction;
use Capell\DocumentLifecycle\Actions\BuildOutstandingDocumentAcceptancesCsvAction;
use Capell\DocumentLifecycle\Models\Document;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Models\DocumentPublication;

it('encodes managed titles versions and contexts in both document CSV reports', function (): void {
    $document = Document::factory()->create(['title' => ' =1+1']);
    $publication = DocumentPublication::factory()->document($document)->create(['version_label' => '@version']);
    DocumentAcceptance::factory()->create([
        'document_key' => $document->key, 'document_version' => '+old',
        'context' => '-formula', 'subject_type' => 'user', 'subject_id' => 1,
    ]);

    foreach ([BuildDocumentAcceptanceEvidenceCsvAction::run($document), BuildOutstandingDocumentAcceptancesCsvAction::run($document)] as $csv) {
        $rows = array_map(static fn (string $line): array => str_getcsv($line, escape: ''), explode("\n", trim($csv)));
        $headers = array_map(static function (?string $column): string {
            throw_if($column === null, RuntimeException::class, 'CSV header must not be empty.');

            return $column;
        }, $rows[0]);
        $row = array_combine($headers, $rows[1]);
        expect($row['document_title'])->toBe("' =1+1")
            ->and($row['context'])->toBe("'-formula");
    }
    expect($document->refresh()->title)->toBe(' =1+1')
        ->and($publication->refresh()->version_label)->toBe('@version');
});
