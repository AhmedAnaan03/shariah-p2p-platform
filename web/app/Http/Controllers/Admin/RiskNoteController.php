<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RiskNoteRequest;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\RiskNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * PB-27: an administrator adds a note to a campaign's risk assessment, at any stage of the
 * campaign. The note and its audit entry are written together, and the note records the score it
 * was written against, so it still makes sense after the request is scored again.
 */
class RiskNoteController extends Controller
{
    public function store(RiskNoteRequest $request, Campaign $campaign): RedirectResponse
    {
        DB::transaction(function () use ($request, $campaign) {
            $note = new RiskNote;
            $note->body = $request->validated('body');
            $note->campaign()->associate($campaign);
            $note->riskScore()->associate($campaign->currentRiskScore);
            $note->author()->associate($request->user());
            $note->save();

            AuditLog::record('risk_note.added', $campaign, [
                'risk_note_id' => $note->id,
                'risk_score_id' => $note->risk_score_id,
                'grade' => $campaign->currentRiskScore?->grade,
            ]);
        });

        return back()->with('status', 'Note added. It is visible to administrators only.');
    }
}
