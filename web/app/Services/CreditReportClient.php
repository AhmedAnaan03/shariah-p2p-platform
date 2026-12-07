<?php

namespace App\Services;

use App\Exceptions\RiskServiceUnavailable;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * PB-69: asks the Flask risk service to read an uploaded credit report (POST /credit-report/parse)
 * and checks the answer has the shape the checker expects.
 *
 * Server to server, with the same shared key, URL and timeouts as scoring (RiskServiceClient).
 * The decrypted PDF is sent as the request body and only lives in memory here and in Flask:
 * neither side writes it to disk or a log. Every failure to get an answer is
 * RiskServiceUnavailable, which the job retries; an answer that the report can't be read is a
 * result, not a failure.
 */
class CreditReportClient
{
    public const PATH = '/credit-report/parse';

    public const FORMAT_PATH = '/credit-report/format';

    /** The reasons Flask gives for a report it can't read. */
    public const UNREADABLE_REASONS = ['image_only', 'unrecognised', 'invalid'];

    /**
     * @return array{readable: true, report: array<string, mixed>}|array{readable: false, reason: string}
     */
    public function parse(string $pdf): array
    {
        $body = $this->post(self::PATH, $pdf);

        if (($body['readable'] ?? null) === false) {
            if (! in_array($body['reason'] ?? null, self::UNREADABLE_REASONS, true)) {
                throw new RiskServiceUnavailable('The risk service answered, but not with a reason the report could not be read.');
            }

            return ['readable' => false, 'reason' => $body['reason']];
        }

        $report = $body['report'] ?? null;
        if (($body['readable'] ?? null) !== true || ! is_array($report) || ! self::isReport($report)) {
            throw new RiskServiceUnavailable('The risk service answered, but not with a credit report.');
        }

        return ['readable' => true, 'report' => $report];
    }

    /**
     * Which sections and fields the service found, and the PDF type: names and true/false only,
     * never a value from the report (for `credit-report:check-format`).
     *
     * @return array<string, mixed>
     */
    public function format(string $pdf): array
    {
        return $this->post(self::FORMAT_PATH, $pdf);
    }

    /** @return array<string, mixed> */
    private function post(string $path, string $pdf): array
    {
        $config = config('services.risk');
        if (blank($config['key'] ?? null)) {
            throw new RiskServiceUnavailable('RISK_SERVICE_KEY is not set in .env, so the risk service cannot be called.');
        }

        try {
            $response = Http::baseUrl($config['url'])
                ->withHeaders([RiskServiceClient::KEY_HEADER => $config['key']])
                ->acceptJson()
                ->connectTimeout(2)
                ->timeout(max((int) $config['timeout'], 20)) // a long report takes a few seconds to read
                ->withBody($pdf, 'application/pdf')
                ->post($path);
        } catch (Throwable $e) {
            throw new RiskServiceUnavailable('The risk service could not be reached: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            // Only the status: the body could echo something about the request.
            throw new RiskServiceUnavailable("The risk service answered HTTP {$response->status()} to {$path}.");
        }

        return (array) $response->json();
    }

    /** @param  array<string, mixed>  $report */
    private static function isReport(array $report): bool
    {
        foreach (['report_number', 'generated_on', 'name', 'date_of_birth', 'national_id'] as $field) {
            if (array_key_exists($field, $report) && $report[$field] !== null && ! is_string($report[$field])) {
                return false;
            }
        }

        return is_array($report['overview'] ?? null)
            && is_array($report['open_accounts'] ?? null)
            && is_array($report['closed_accounts'] ?? null);
    }
}
