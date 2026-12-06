<?php

namespace App\Observers;

use App\Models\Campaign;
use App\Models\CampaignBusinessDetails;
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
 *
 * PB-67: an SME request is scored on its business snapshot (CampaignBusinessDetails), so a
 * change there (an approved KYC update refreshing it) rescores it too.
 */
class RescoreOnChange
{
    /**
     * The request's own fields that feed the model (RiskFeatures).
     */
    public const CAMPAIGN_FIELDS = ['amount_requested', 'tenure_months', 'purpose'];

    /**
     * PB-67: the business snapshot's fields that feed the business-loan model (RiskFeatures::forSme).
     */
    public const BUSINESS_FIELDS = ['sector', 'years_trading', 'employees', 'is_franchise'];

    public function __construct(private readonly RiskScorer $scorer) {}

    public function updated(Campaign|CampaignFinancials|CampaignBusinessDetails $model): void
    {
        if ($model instanceof Campaign) {
            if ($model->wasChanged(self::CAMPAIGN_FIELDS)) {
                $this->scorer->refreshIfChanged($model);
            }

            return;
        }

        if ($model instanceof CampaignBusinessDetails) {
            $campaign = $model->campaign;
            if ($campaign !== null && $model->wasChanged(self::BUSINESS_FIELDS)) {
                $campaign->setRelation('businessDetails', $model);
                $this->scorer->refreshIfChanged($campaign);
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
