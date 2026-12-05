<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminSearch;
use App\Support\ListFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The search box in the administrator's header (PB-68). One match with a page of its own opens
 * that page straight away; anything else (several people, a transfer or audit entry with no page
 * yet, or nothing) shows the results. Administrators only: the route is in the admin group.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $query = $request->query('q');
        $query = is_string($query) ? Str::limit(trim($query), ListFilters::MAX_SEARCH_LENGTH, '') : '';
        $results = AdminSearch::find($query);

        if (count($results) === 1 && $results[0]['url'] !== null) {
            return redirect()->to($results[0]['url']);
        }

        return Inertia::render('Admin/Search', [
            'query' => $query,
            'results' => $results,
        ]);
    }
}
