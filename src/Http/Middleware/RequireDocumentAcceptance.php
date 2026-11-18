<?php

declare(strict_types=1);

namespace Capell\DocumentLifecycle\Http\Middleware;

use Capell\DocumentLifecycle\Actions\CreateDocumentAcceptanceUrlAction;
use Capell\DocumentLifecycle\Actions\ResolveRequiredDocumentAcceptanceAction;
use Capell\DocumentLifecycle\Data\DocumentReAcceptanceSettingsData;
use Capell\DocumentLifecycle\Models\Document;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class RequireDocumentAcceptance
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $settings = DocumentReAcceptanceSettingsData::configured();

        if (! $settings->enabled
            || $request->routeIs('capell-document-lifecycle.acceptance.*')
            || (! $request->routeIs(...$settings->routes) && ! $request->is(...$settings->paths))) {
            return $next($request);
        }

        $user = $request->user($settings->guard);

        // Guest acceptance remains an explicit, person-bound signed-link flow.
        if (! $user instanceof Model) {
            return $next($request);
        }

        $document = ResolveRequiredDocumentAcceptanceAction::run($user, $settings->documents);

        if (! $document instanceof Document) {
            return $next($request);
        }

        $siteId = $user->hasAttribute('site_id') ? $user->getAttribute('site_id') : null;
        $url = CreateDocumentAcceptanceUrlAction::run(
            document: $document,
            acceptor: $user,
            siteId: is_numeric($siteId) ? (int) $siteId : null,
            returnPath: $request->getRequestUri(),
            authenticatedGuard: $settings->guard ?? Auth::getDefaultDriver(),
            // Writes must be submitted again explicitly; never replay request bodies.
            interruptedWrite: ! $request->isMethod('GET')
                || ($request->hasSession() && $request->session()->get('capell_document_acceptance_interrupted') === true),
        );

        return redirect()->to($url, 303)->header('Cache-Control', 'no-store, private');
    }
}
