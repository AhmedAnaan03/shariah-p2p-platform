<?php

namespace Tests\Concerns;

use App\Services\KycDocumentStore;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\SampleRiskClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Seeds the demo platform (PB-46) in a test. CI has no risk service, so Flask's /health and
 * /score are faked over HTTP, the real RiskServiceClient doing the calls, with the sample rule's
 * grades (SampleRiskClient). Uploaded files go to a fake disk.
 */
trait SeedsDemo
{
    protected function fakeRiskService(bool $up = true): void
    {
        Http::fake($up ? [
            '*/health' => Http::response(['status' => 'ok', 'service' => 'risk-service', 'model_version' => '1.0.0']),
            '*/score' => fn (Request $request) => Http::response(SampleRiskClient::responseFor($request['features'])),
            '*/score/sme' => fn (Request $request) => Http::response(SampleRiskClient::smeResponseFor($request['features'])),
        ] : [
            '*' => Http::failedConnection(),
        ]);
    }

    protected function seedDemo(): void
    {
        config(['services.risk.key' => 'test-key']);
        Storage::fake(KycDocumentStore::DISK);
        $this->fakeRiskService();
        $this->seed(DatabaseSeeder::class);
    }
}
