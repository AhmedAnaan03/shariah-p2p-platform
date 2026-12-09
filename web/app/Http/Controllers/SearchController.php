<?php

namespace App\Http\Controllers;

use App\Support\Search\GlobalSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The global search (PB-68, PB-71), for every signed-in user. Which records it can find comes
 * from the signed-in user alone (GlobalSearch): nothing in the request chooses a scope.
 *
 * - suggestions(): the command palette's results as you type, as JSON. A POST, so the text never
 *   sits in a URL, a Referer header or a server's access log.
 * - show(): the search page ("See all results"), a GET with ?q= like PB-68's. One match with a
 *   page of its own opens that page straight away.
 *
 * Both share the 'search' rate limit (AppServiceProvider): about 60 a minute per user, which normal
 * typing never reaches. Past it, the palette gets {throttled: true} and the page a quiet
 * "Slow down" message, never an error page. The text is never logged or stored.
 */
class SearchController extends Controller
{
    public function suggestions(Request $request): JsonResponse
    {
        return response()->json(GlobalSearch::run($request->user(), GlobalSearch::clean($request->input('q')), GlobalSearch::PALETTE));
    }

    public function show(Request $request): Response|RedirectResponse
    {
        $results = GlobalSearch::run($request->user(), GlobalSearch::clean($request->query('q')), GlobalSearch::FULL);

        $only = $results['total'] === 1 ? $results['groups'][0]['results'][0] : null;
        if ($results['query'] !== '' && $only !== null && $only['url'] !== null) {
            return redirect()->to($only['url']);
        }

        return Inertia::render('Search', [...$results, 'throttled' => false]);
    }

    /** What the 'search' rate limit answers once it is reached. */
    public static function throttled(Request $request, array $headers): \Symfony\Component\HttpFoundation\Response
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['throttled' => true], 429, $headers);
        }

        $query = GlobalSearch::clean($request->query('q'));

        return Inertia::render('Search', ['query' => $query, 'exact' => null, 'groups' => [], 'total' => 0, 'throttled' => true])
            ->toResponse($request)->withHeaders($headers);
    }
}
