<?php

namespace App\Http\Controllers\Legal;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireCurrentLegalAcceptance;
use App\Models\LegalAcceptance;
use App\Support\Legal\LegalAcceptances;
use App\Support\Legal\LegalDocuments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PB-65: "We've updated our documents". Lists each document with a newer version than the one
 * the user accepted, with links to read it, and one button that accepts them all (recorded in
 * legal_acceptances with the time, IP address and source `update`).
 */
class AcceptUpdatesController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $outdated = LegalAcceptances::outdated($request->user());
        if ($outdated === []) {
            return redirect()->intended(route($request->user()->portalRoute()));
        }

        return Inertia::render('Auth/AcceptLegalUpdates', [
            'documents' => array_map(fn (string $slug) => [
                'slug' => $slug,
                'title' => LegalDocuments::meta($slug)['title'],
                'url' => LegalDocuments::meta($slug)['path'],
                'version' => LegalDocuments::meta($slug)['version'],
                'effective' => LegalDocuments::meta($slug)['effective'],
            ], $outdated),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        LegalAcceptances::record($user, LegalAcceptances::outdated($user), LegalAcceptance::SOURCE_UPDATE, $request->ip());
        $request->session()->put(RequireCurrentLegalAcceptance::SESSION_KEY, RequireCurrentLegalAcceptance::fingerprint());

        return redirect()->intended(route($user->portalRoute()))->with('status', 'Thank you. You have accepted the updated documents.');
    }
}
