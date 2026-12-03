<?php

namespace App\Services;

use App\Exceptions\RiskServiceRejected;
use App\Exceptions\RiskServiceUnavailable;
use App\Models\RiskScore;
use App\Support\RiskFeatures;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Calls the Flask risk service's POST /score (PB-24) and checks the answer is a score.
 *
 * Server to server: the browser never talks to Flask. The shared secret goes in the
 * X-Risk-Service-Key header and comes from .env through config/services.php; it is never in
 * the code. Every way the call can go wrong becomes one of two exceptions, so the caller only
 * has to decide "try again later" (RiskServiceUnavailable) or "these features will never be
 * accepted" (RiskServiceRejected).
 */
class RiskServiceClient
{
    public const KEY_HEADER = 'X-Risk-Service-Key';

    /**
     * @param  array<string, int|float|string>  $features  RiskFeatures::for(), the ten features
     * @return array{probability_of_default: float, grade: string, flagged: bool, model_version: string, top_factors: list<array<string, mixed>>, out_of_range: list<array<string, mixed>>|null}
     */
    public function score(array $features): array
    {
        $config = config('services.risk');
        if (blank($config['key'] ?? null)) {
            throw new RiskServiceUnavailable('RISK_SERVICE_KEY is not set in .env, so the risk service cannot be called.');
        }

        try {
            $response = Http::baseUrl($config['url'])
                ->withHeaders([self::KEY_HEADER => $config['key']])
                ->acceptJson()
                ->connectTimeout(2)
                ->timeout($config['timeout'])
                ->post('/score', ['features' => self::inModelOrder($features)]);
        } catch (Throwable $e) {
            // Refused connection, DNS, timeout: the service isn't there right now.
            throw new RiskServiceUnavailable('The risk service could not be reached: '.$e->getMessage(), previous: $e);
        }

        if ($response->status() === 422) {
            throw new RiskServiceRejected((array) $response->json('errors', []));
        }

        if (! $response->successful()) {
            throw new RiskServiceUnavailable("The risk service answered HTTP {$response->status()}: ".($response->json('message') ?? 'no message'));
        }

        return self::checked((array) $response->json());
    }

    /**
     * PB-46: whether the service answers GET /health with "ok", and which model it runs. The
     * demo seeder checks this first, because it scores every request for real and can't build
     * the demo without the service. Never throws: anything but a healthy answer is null.
     *
     * @return array{status: string, model_version: ?string}|null
     */
    public function health(): ?array
    {
        try {
            $response = Http::baseUrl(config('services.risk.url'))->acceptJson()->connectTimeout(2)->timeout(5)->get('/health');
        } catch (Throwable) {
            return null;
        }

        return $response->successful() && $response->json('status') === 'ok'
            ? ['status' => 'ok', 'model_version' => $response->json('model_version')]
            : null;
    }

    /**
     * The features in the model's own order (RiskFeatures::NAMES). Flask reads them by name, so
     * this is for whoever reads the request in a log: the stored copy comes back from MySQL's
     * JSON column with its keys reordered.
     *
     * @param  array<string, mixed>  $features
     * @return array<string, mixed>
     */
    private static function inModelOrder(array $features): array
    {
        $ordered = array_intersect_key(array_flip(RiskFeatures::NAMES), $features);

        return array_replace($ordered, $features);
    }

    /**
     * The fields risk_scores needs, or an exception if the answer isn't a score.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private static function checked(array $body): array
    {
        $probability = $body['probability_of_default'] ?? null;
        $valid = is_numeric($probability) && $probability >= 0 && $probability <= 1
            && in_array($body['grade'] ?? null, RiskScore::GRADES, true)
            && is_bool($body['flagged'] ?? null)
            && is_string($body['model_version'] ?? null) && $body['model_version'] !== ''
            && is_array($body['top_factors'] ?? null)
            && (! isset($body['out_of_range']) || is_array($body['out_of_range']));

        if (! $valid) {
            throw new RiskServiceUnavailable('The risk service answered, but not with a score.');
        }

        return [
            'probability_of_default' => (float) $probability,
            'grade' => $body['grade'],
            'flagged' => $body['flagged'],
            'model_version' => $body['model_version'],
            'top_factors' => array_values($body['top_factors']),
            'out_of_range' => isset($body['out_of_range']) ? array_values($body['out_of_range']) : null,
        ];
    }
}
