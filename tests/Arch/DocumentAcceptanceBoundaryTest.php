<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Actions\AcceptDocumentFromLinkAction;
use Capell\DocumentLifecycle\Actions\ResolveRequiredDocumentAcceptanceAction;
use Capell\DocumentLifecycle\Data\DocumentAcceptanceContinuationData;
use Capell\DocumentLifecycle\Data\DocumentReAcceptanceSettingsData;
use Capell\DocumentLifecycle\Http\Controllers\AcceptDocumentController;
use Capell\DocumentLifecycle\Http\Controllers\ShowDocumentAcceptanceController;
use Capell\DocumentLifecycle\Http\Middleware\RequireDocumentAcceptance;
use Capell\Tests\Fixtures\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;

arch('public acceptance has no admin or authoring dependencies')
    ->expect([
        AcceptDocumentFromLinkAction::class,
        ResolveRequiredDocumentAcceptanceAction::class,
        DocumentAcceptanceContinuationData::class,
        DocumentReAcceptanceSettingsData::class,
        AcceptDocumentController::class,
        ShowDocumentAcceptanceController::class,
        RequireDocumentAcceptance::class,
    ])
    ->not->toUse(['Capell\Admin', 'Capell\FrontendAuthoring', 'Filament']);

it('renders the hydrated acceptance page without queries or authoring state', function (bool $signedIn): void {
    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    }

    DB::connection()->enableQueryLog();
    DB::connection()->flushQueryLog();
    try {
        $html = view('capell-document-lifecycle::acceptance.show', [
            'title' => 'Customer terms',
            'versionLabel' => 'v2',
            'publishedAt' => CarbonImmutable::parse('2026-11-13'),
            'lines' => ['Visible <script>unsafe()</script> text'],
            'contentHash' => str_repeat('a', 64),
            'alreadyAccepted' => false,
            'canAccept' => true,
            'formAction' => '/document-acceptance?link=encrypted',
            'returnPath' => '/account',
            'interruptedWrite' => true,
            'errors' => new ViewErrorBag,
        ])->render();

        expect($html)->toContain('Customer terms', 'Visible &lt;script&gt;unsafe()&lt;/script&gt; text')
            ->not->toContain('<script>')->not->toContain('wire:')->not->toContain('data-edit')->not->toContain('/admin')->not->toContain('subject_id')->not->toContain('acceptor_id')->not->toContain('document_publication_id')->not->toContain('Filament')->not->toContain('signed_editor')
            ->and(DB::connection()->getQueryLog())->toBe([]);
    } finally {
        DB::connection()->disableQueryLog();
    }
})->with(['guest' => false, 'non-staff user' => true]);
