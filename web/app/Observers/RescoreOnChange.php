<?php

namespace App\Observers;

use App\Models\Campaign;
use App\Models\CampaignFinancials;
use App\Services\RiskScorer;

/**
 * PB-25: a request whose scored figures change before an administrator has decided it is
 * scored again, so the grade on the review page always belongs to the figures on it.
 *
 * There is no edit page yet; this watches the models instead of a controller, so any future
 * edit path (a borrower edit page, an admin correction, tinker) is covered without remembering
 * to call anything. Only updates count: a new request is scored by CampaignSubmissionService.
 * RiskScorer::refreshIfChanged compares the features themselves, so saving an unrelated field
 * (the title, the description) never starts a new score.
 */
class RescoreOnChange
{
    /**
     * The request's own fields that feed the model (RiskFeatures).
     */
    public const CAMPAIGN_FIELDS = ['amount_requested', 'tenure_months', 'purpose'];

    public function __construct(private readonly RiskScorer $scorer) {}

    public function updated(Campaign|CampaignFinancials $model): void
    {
        if ($model instanceof Campaign) {
            if ($model->wasChanged(self::CAMPAIGN_FIELDS)) {
                $this->scorer->refreshIfChanged($model);
            }

            return;
        }

        $campaign = $model->campaign;
        if ($campaign !== null) {
            $campaign->setRelation('financials', $model);
            $this->scorer->refreshIfChanged($campaign);
        }
    }
}
