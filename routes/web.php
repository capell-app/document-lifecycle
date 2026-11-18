<?php

declare(strict_types=1);

use Capell\DocumentLifecycle\Http\Controllers\AcceptDocumentController;
use Capell\DocumentLifecycle\Http\Controllers\ShowDocumentAcceptanceController;
use Illuminate\Support\Facades\Route;

// Acceptance links are temporary signed URLs; the signature is checked before any controller runs.
Route::middleware(['web', 'signed', 'throttle:capell-document-lifecycle-acceptance'])
    ->prefix('document-acceptance')
    ->as('capell-document-lifecycle.acceptance.')
    ->group(function (): void {
        Route::get('/', ShowDocumentAcceptanceController::class)->name('show');
        Route::post('/', AcceptDocumentController::class)->name('store');
    });
