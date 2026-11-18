<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Http\Controllers;

use Capell\DocumentLifecycle\Actions\AcceptDocumentFromLinkAction;
use Capell\DocumentLifecycle\Actions\ResolveDocumentAcceptanceLinkAction;
use Capell\DocumentLifecycle\Data\DocumentAcceptanceContinuationData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AcceptDocumentController
{
    public function __invoke(Request $request): RedirectResponse
    {
        // Only the signed query string is trusted; a body value could swap in another payload.
        $resolved = ResolveDocumentAcceptanceLinkAction::run($request->query->getString('link'));

        if ($resolved->link->authenticatedGuard !== null) {
            $user = $request->user($resolved->link->authenticatedGuard);

            abort_unless(
                $user instanceof Model && $user->is($resolved->acceptor),
                403,
                __('capell-document-lifecycle::acceptance.errors.identity_changed'),
            );
        }

        $validated = $request->validate([
            'publication' => ['required', 'string', 'size:64'],
            'confirm' => ['accepted'],
        ]);

        AcceptDocumentFromLinkAction::run(
            resolved: $resolved,
            shownContentHash: (string) $validated['publication'],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        $returnPath = DocumentAcceptanceContinuationData::forPath($request->query->getString('return'))->path;
        $interruptedWrite = $request->query->getString('interrupted') === '1';
        $status = $returnPath === null
            ? __('capell-document-lifecycle::acceptance.recorded')
            : __('capell-document-lifecycle::acceptance.recorded_continue');

        if ($interruptedWrite) {
            $status .= ' ' . __('capell-document-lifecycle::acceptance.write_interrupted');
        }

        return redirect()->to($returnPath ?? $request->fullUrl(), 303)
            ->header('Cache-Control', 'no-store, private')
            ->with('capell_document_acceptance_status', $status)
            ->with('capell_document_acceptance_interrupted', $interruptedWrite);
    }
}
