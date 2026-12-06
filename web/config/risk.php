<?php

/*
|--------------------------------------------------------------------------
| Risk scoring constants shared with the risk service (PB-67)
|--------------------------------------------------------------------------
|
| An SME request's amount is converted from MVR to the US dollars the business-loan model was
| trained on, at a fixed rate, and a business trading for two years or less counts as new.
| Both numbers live in one file, risk-service/ml/sme/platform.json, which the Python side
| reads too, so the web app and the model can't convert with different numbers. A shared
| fixture (risk-service/tests/fixtures/sme_feature_parity.json) checks both sides build the
| same features, and the risk service's tests check the rate is the one the model recorded.
|
*/

$platform = json_decode((string) file_get_contents(base_path('../risk-service/ml/sme/platform.json')), true, flags: JSON_THROW_ON_ERROR);

return [
    'sme' => [
        'mvr_per_usd' => (float) $platform['mvr_per_usd'],
        'new_business_max_years' => (int) $platform['new_business_max_years'],
    ],
];
