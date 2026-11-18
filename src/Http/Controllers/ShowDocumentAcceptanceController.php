<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Http\Controllers;

use Capell\DocumentLifecycle\Actions\AcceptDocumentFromLinkAction;
use Capell\DocumentLifecycle\Actions\ResolveDocumentAcceptanceLinkAction;
use Capell\DocumentLifecycle\Data\DocumentAcceptanceContinuationData;
use Capell\DocumentLifecycle\Models\DocumentAcceptance;
use Capell\DocumentLifecycle\Support\DocumentPublicationSnapshots;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ShowDocumentAcceptanceController
{
    public function __invoke(Request $request, DocumentPublicationSnapshots $snapshots): Response
    {
        // Only the signed query string is trusted; a body value could swap in another payload.
        $resolved = ResolveDocumentAcceptanceLinkAction::run($request->query->getString('link'));
        $content = $snapshots->content($resolved->publication);

        // The page is personal to the link holder: never store it in a shared or browser cache.
        return response()->view('capell-document-lifecycle::acceptance.show', [
            'title' => $resolved->document->title,
            'versionLabel' => $resolved->publication->version_label,
            'publishedAt' => $resolved->publication->published_at,
            // Text and JSON snapshots alike are shown as escaped plain lines, never as Markdown or HTML.
            'lines' => $content === null ? [] : (preg_split('/\R/', $content) ?: []),
            'contentHash' => $resolved->publication->content_hash,
            'alreadyAccepted' => AcceptDocumentFromLinkAction::make()->existingAcceptance($resolved) instanceof DocumentAcceptance,
            'canAccept' => $content !== null,
            'formAction' => $request->fullUrl(),
            'returnPath' => DocumentAcceptanceContinuationData::forPath($request->query->getString('return'))->path,
            'interruptedWrite' => $request->query->getString('interrupted') === '1',
        ])->header('Cache-Control', 'no-store, private');
    }
}
