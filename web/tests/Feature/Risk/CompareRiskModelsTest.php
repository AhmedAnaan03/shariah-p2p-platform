<?php

namespace Tests\Feature\Risk;

use App\Console\Commands\CompareRiskModels;
use App\Models\BorrowerProfile;
use App\Models\Campaign;
use App\Models\RiskScore;
use App\Support\BusinessHealthInput;
use App\Support\RiskFeatures;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * PB-67 follow-up: risk:compare-models puts every SME request to both models and writes the two
 * answers to a CSV. It must write nothing to the database.
 */
class CompareRiskModelsTest extends TestCase
{
    use RefreshDatabase;

    private string $output;

    protected function setUp(): void
    {
        parent::setUp();
        $this->output = sys_get_temp_dir().'/pb67-comparison-'.uniqid().'.csv';
    }

    protected function tearDown(): void
    {
        @unlink($this->output);

        parent::tearDown();
    }

    private function fakeService(string $lendingClubGrade = 'B', string $smeGrade = 'D', array $indicative = []): void
    {
        Http::fake([
            'risk-service.test/score' => Http::response(AutoScoringTest::flaskScore([
                'grade' => $lendingClubGrade, 'probability_of_default' => 0.1234,
                'out_of_range' => [['feature' => 'term_months', 'value' => 24, 'reason' => 'The model was only trained on 36 and 60.']],
            ])),
            'risk-service.test/score/sme' => Http::response(SmeScoringTest::smeFlaskScore([
                'grade' => $smeGrade, 'probability_of_default' => 0.2073, 'indicative' => $indicative,
            ])),
        ]);
    }

    /**
     * A scored SME request, with its business snapshot (with or without the PB-67 answers).
     */
    private function smeRequest(string $status = Campaign::STATUS_LIVE, bool $answers = true, array $campaign = []): Campaign
    {
        $sme = BorrowerProfile::factory()->create(['sector' => 'retail', 'years_operating' => 6, 'employees' => 5, 'is_franchise' => false])->user;
        $request = Campaign::factory()->for($sme, 'borrower')->create(['status' => $status, 'amount_requested' => 500_000, ...$campaign]);
        $request->financials()->updateOrCreate([], $sme->borrowerProfile->financialProfile());
        $request->setRelation('borrower', $sme);
        $request->businessDetails()->create([
            ...BusinessHealthInput::snapshot($request, $sme->borrowerProfile),
            ...($answers ? [] : ['employees' => null, 'is_franchise' => null]),
        ]);
        RiskScore::factory()->for($request)->create(['model_family' => $answers ? RiskScore::FAMILY_SME : RiskScore::FAMILY_INDIVIDUAL]);

        return $request->fresh();
    }

    /**
     * @return list<array<string, string>>
     */
    private function csv(): array
    {
        $lines = array_map(fn (string $line) => str_getcsv($line, escape: ''), file($this->output, FILE_IGNORE_NEW_LINES));
        $this->assertSame(CompareRiskModels::HEADER, array_shift($lines));

        return array_map(fn (array $line) => array_combine(CompareRiskModels::HEADER, $line), $lines);
    }

    public function test_tc_67_c01_the_command_writes_nothing_to_the_database(): void
    {
        $this->fakeService();
        $this->smeRequest(Campaign::STATUS_SUBMITTED);
        $this->smeRequest(Campaign::STATUS_COMPLETED);
        $this->smeRequest(answers: false);
        $before = RiskScore::orderBy('id')->get()->toArray();
        $campaigns = Campaign::orderBy('id')->get()->toArray();

        $writes = [];
        $reads = 0;
        DB::listen(function (QueryExecuted $query) use (&$writes, &$reads) {
            if (preg_match('/^\s*select\b/i', $query->sql)) {
                $reads++;
            } else {
                $writes[] = $query->sql;
            }
        });
        $this->artisan('risk:compare-models', ['--output' => $this->output])->assertSuccessful();

        $this->assertGreaterThan(0, $reads, 'The listener saw the command read the requests.');
        $this->assertSame([], $writes, 'Every query the command ran was a select.');
        $this->assertSame($before, RiskScore::orderBy('id')->get()->toArray());
        $this->assertSame($campaigns, Campaign::orderBy('id')->get()->toArray());
        $this->assertFileExists($this->output);
    }

    public function test_tc_67_c02_each_sme_request_is_put_to_both_models_with_its_own_features(): void
    {
        $this->fakeService();
        $request = $this->smeRequest();

        $this->artisan('risk:compare-models', ['--output' => $this->output])->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->url() === 'http://risk-service.test/score'
            && array_keys($r['features']) === RiskFeatures::NAMES
            && $r['features'] == RiskFeatures::forIndividual($request));
        Http::assertSent(fn (Request $r) => $r->url() === 'http://risk-service.test/score/sme'
            && array_keys($r['features']) === RiskFeatures::SME_NAMES
            && $r['features'] == RiskFeatures::forSme($request));
    }

    public function test_tc_67_c03_the_csv_has_both_answers_and_the_indicative_flags(): void
    {
        $this->fakeService('B', 'D', [['code' => 'below_training_range', 'min_amount_mvr' => 123360]]);
        $request = $this->smeRequest(campaign: ['amount_requested' => 100_000]);

        $this->artisan('risk:compare-models', ['--output' => $this->output])->assertSuccessful();

        $this->assertSame([[
            'reference' => $request->ref,
            'sector' => 'retail',
            'amount_mvr' => '100000.00',
            'lendingclub_probability' => '0.1234',
            'lendingclub_grade' => 'B',
            'sme_probability' => '0.2073',
            'sme_grade' => 'D',
            'grade_change' => CompareRiskModels::HIGHER,
            'lendingclub_out_of_range' => 'term_months',
            'sme_below_training_range' => 'yes',
            'sme_sector_not_assessed' => 'no',
            'note' => '',
        ]], $this->csv());
    }

    public function test_tc_67_c04_individual_requests_are_left_out(): void
    {
        $this->fakeService();
        $individual = BorrowerProfile::factory()->individual()->create()->user;
        $campaign = Campaign::factory()->for($individual, 'borrower')->create();
        $campaign->financials()->updateOrCreate([], $individual->borrowerProfile->financialProfile());
        $sme = $this->smeRequest();

        $this->artisan('risk:compare-models', ['--output' => $this->output])->assertSuccessful();

        $this->assertSame([$sme->ref], array_column($this->csv(), 'reference'));
    }

    public function test_tc_67_c05_a_request_without_the_pb_67_answers_gets_the_lendingclub_answer_only(): void
    {
        $this->fakeService();
        $this->smeRequest(answers: false);

        $this->artisan('risk:compare-models', ['--output' => $this->output])->assertSuccessful();

        $row = $this->csv()[0];
        $this->assertSame('B', $row['lendingclub_grade']);
        $this->assertSame('', $row['sme_grade']);
        $this->assertSame('', $row['grade_change']);
        $this->assertStringContainsString('No employees or franchise answer', $row['note']);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/score/sme'));
    }

    public function test_tc_67_c06_the_summary_counts_grades_by_direction(): void
    {
        $rows = collect([
            ['grade_change' => CompareRiskModels::SAME],
            ['grade_change' => CompareRiskModels::HIGHER],
            ['grade_change' => CompareRiskModels::HIGHER],
            ['grade_change' => CompareRiskModels::LOWER],
            ['grade_change' => ''],
        ]);

        $this->assertSame([
            'Compared 4 of 5 SME requests.',
            'Same grade: 1; higher risk with the business model: 2; lower risk with the business model: 1.',
        ], CompareRiskModels::summary($rows));
        $this->assertSame(CompareRiskModels::LOWER, CompareRiskModels::change('C', 'A'));
        $this->assertSame(CompareRiskModels::SAME, CompareRiskModels::change('E', 'E'));
        $this->assertSame('', CompareRiskModels::change('B', ''));
    }

    public function test_tc_67_c07_with_the_service_down_it_says_so_and_still_writes_nothing(): void
    {
        Http::fake(['risk-service.test/*' => Http::response(['message' => 'down'], 503)]);
        $this->smeRequest();
        $before = RiskScore::orderBy('id')->get()->toArray();

        $this->artisan('risk:compare-models', ['--output' => $this->output])->assertFailed();

        $row = $this->csv()[0];
        $this->assertSame('', $row['lendingclub_grade']);
        $this->assertStringContainsString('Not scored by the individual model', $row['note']);
        $this->assertSame($before, RiskScore::orderBy('id')->get()->toArray());
    }

    public function test_tc_67_c08_the_default_output_is_the_report_evidence_folder(): void
    {
        $this->assertStringEndsWith('/docs/report-notes/evidence/PB-67-model-comparison.csv', CompareRiskModels::defaultOutput());
    }
}
