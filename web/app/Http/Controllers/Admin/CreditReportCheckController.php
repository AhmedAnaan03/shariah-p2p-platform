<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CreditReportCheck;
use App\Services\CreditReportChecks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * PB-69: an administrator's "Re-run checks" on a credit report (after the risk service was down,
 * or once the application it is compared with has changed). Admin routes only.
 */
class CreditReportCheckController extends Controller
{
    public function recheck(Request $request, CreditReportCheck $check, CreditReportChecks $checks): RedirectResponse
    {
        $checks->recheck($check, $request->user());

        return back()->with('status', 'The credit report checks are running again. This page shows the result when they finish.');
    }
}
