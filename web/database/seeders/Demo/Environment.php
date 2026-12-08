<?php

namespace Database\Seeders\Demo;

use App\Services\RiskServiceClient;
use App\Support\Reference;
use RuntimeException;

/**
 * How the demo seeders run (PB-46).
 *
 *  - The sync queue: each request's queued risk score runs straight after it is submitted, at
 *    the moment the Timeline is playing, as the queue worker would have run it then.
 *  - The array mailer: the services still send every email and in-app notification they would
 *    have, but the emails don't fill the log with hundreds of messages nobody will read.
 *  - The risk service must be up: every request is scored by the real model.
 */
final class Environment
{
    /** PB-69: a Flask started before the credit report endpoints existed can't check the demo's reports. */
    public const RISK_SERVICE_OLD = 'The risk service running is an older version that can’t read credit reports. Stop `composer run dev` and start it again, then reset.';

    public const RISK_SERVICE_DOWN = 'The risk service is not running, so the demo requests can’t be scored. Start it with `composer run dev` (or risk-service/bin/serve) and check http://127.0.0.1:5001/health, then seed again.';

    public static function prepare(): void
    {
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        fake()->seed(46);
        // PB-68: the same reference numbers on every demo:reset (production draws securely).
        Reference::seed(46);

        if (app(RiskServiceClient::class)->health() === null) {
            throw new RuntimeException(self::RISK_SERVICE_DOWN);
        }
    }
}
