<?php

namespace App\Http\Controllers;

use App\Support\CashFlow\CashFlowCalendar;
use App\Support\ListFilters;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The cash flow calendar (PB-63), at /borrower/cash-flow (an SME) and /individual/cash-flow (an
 * Individual, both directions in one calendar since ACCOUNTS-1). The route's `account:`
 * middleware decides who may open which; the calendar itself only ever shows the signed-in
 * user's own money.
 *
 * The month and the filters live in the URL (?month=2026-12&direction=in&kyc=hide), so a link
 * reopens the same view and the page changes month with a partial reload of `calendar`. A month
 * or filter value that isn't valid is ignored, never an error.
 */
class CashFlowController extends Controller
{
    public function show(Request $request): Response
    {
        $filters = ListFilters::from($request, [
            'direction' => [CashFlowCalendar::IN, CashFlowCalendar::OUT],
            'kyc' => ['hide'],
        ]);
        $month = $request->query('month');

        return Inertia::render('CashFlow/Show', [
            'calendar' => CashFlowCalendar::forMonth($request->user(), is_string($month) ? $month : null, $filters->toArray()),
            'filters' => $filters->toArray(),
        ]);
    }
}
