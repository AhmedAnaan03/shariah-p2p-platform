<?php

namespace Tests\Concerns;

use App\Services\KycDocumentStore;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\SampleRiskClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * Seeds the demo platform (PB-46) in a test. CI has no risk service, so Flask's /health and
 * /score are faked over HTTP, the real RiskServiceClient doing the calls, with the sample rule's
 * grades (SampleRiskClient). Uploaded files go to a fake disk.
 */
trait SeedsDemo
{
    protected function fakeRiskService(bool $up = true, bool $readsCreditReports = true): void
    {
        Http::fake($up ? [
            '*/health' => Http::response(['status' => 'ok', 'service' => 'risk-service', 'model_version' => '1.0.0', 'credit_report' => $readsCreditReports]),
            '*/score' => fn (Request $request) => Http::response(SampleRiskClient::responseFor($request['features'])),
            '*/score/sme' => fn (Request $request) => Http::response(SampleRiskClient::smeResponseFor($request['features'])),
            // PB-69: the fake generator's PDFs aren't real reports, so Flask can't read them.
            '*/credit-report/parse' => Http::response(['readable' => false, 'reason' => 'unrecognised']),
        ] : [
            '*' => Http::failedConnection(),
        ]);
    }

    /**
     * PB-69: CI has no Python either, so the SAMPLE credit report generator is faked too: each
     * "report" is a tiny PDF. The generator itself is tested in the risk service.
     */
    protected static function fakeCreditReportGenerator(): void
    {
        Process::fake(['*credit_report.generate*' => Process::result('%PDF-1.4 SAMPLE credit report (faked in tests)')]);
    }

    protected function seedDemo(): void
    {
        config(['services.risk.key' => 'test-key']);
        Storage::fake(KycDocumentStore::DISK);
        $this->fakeRiskService();
        self::fakeCreditReportGenerator();
        $this->seed(DatabaseSeeder::class);
    }
}
