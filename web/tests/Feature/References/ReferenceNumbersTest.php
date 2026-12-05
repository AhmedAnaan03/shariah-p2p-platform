<?php

namespace Tests\Feature\References;

use App\Models\AuditLog;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\Concerns\HasReference;
use App\Models\KycUpdate;
use App\Models\Pledge;
use App\Models\RepaymentSchedule;
use App\Models\RiskNote;
use App\Models\User;
use App\Models\VerificationDecision;
use App\Models\WalletTransaction;
use App\Services\BusinessReportService;
use App\Services\WalletLedger;
use App\Support\Reference;
use App\Support\ReferenceBackfill;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesWallets;
use Tests\TestCase;

/**
 * PB-68: every record a person might quote has a reference number, PREFIX-XXXXXX, with six
 * random Crockford base 32 characters, unique per table, given on creation and backfilled.
 */
class ReferenceNumbersTest extends TestCase
{
    use MakesWallets, RefreshDatabase;

    protected function tearDown(): void
    {
        Reference::seed(null);
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function prefixes(): array
    {
        return array_combine(
            array_map(fn ($p) => "TC-68-01 {$p}", array_keys(Reference::TYPES)),
            array_map(fn ($p) => [$p], array_keys(Reference::TYPES)),
        );
    }

    #[DataProvider('prefixes')]
    public function test_a_reference_is_the_prefix_and_six_crockford_characters(string $prefix): void
    {
        foreach (range(1, 200) as $_) {
            $ref = Reference::generate($prefix, fn () => false);
            $this->assertMatchesRegularExpression('/^'.$prefix.'-[0-9A-HJKMNP-TV-Z]{6}$/', $ref);
            $this->assertDoesNotMatchRegularExpression('/[ILOU]/', substr($ref, 4));
            $this->assertTrue(Reference::isValid($ref));
        }
    }

    public function test_tc_68_02_invalid_input_is_not_a_reference(): void
    {
        foreach (['', 'CMP-12345', 'CMP-1234567', 'XYZ-123456', 'CMP-12345U', 'cmp_123456', 'CMP 123456 extra'] as $input) {
            $this->assertFalse(Reference::isValid($input), $input);
        }
        $this->expectException(\InvalidArgumentException::class);
        Reference::generate('ABC');
    }

    public function test_tc_68_03_typed_references_are_tidied_the_crockford_way(): void
    {
        $this->assertSame('CMP-7K2Q9D', Reference::normalise('  cmp-7k2q9d '));
        $this->assertSame('CMP-7K2Q9D', Reference::normalise('CMP 7K2Q9D'));
        $this->assertSame('PLG-001111', Reference::normalise('plg-OO1IL1'), 'O reads as 0, I and L as 1');
        $this->assertNull(Reference::normalise('aishath@example.com'));
        $this->assertNull(Reference::normalise('CMP-7K2Q9U'), 'U is never used');
    }

    public function test_tc_68_04_every_record_gets_its_reference_on_creation(): void
    {
        [$campaign, $investors] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000]);
        $admin = User::factory()->admin()->create();
        $note = new RiskNote;
        $note->body = 'Checked.';
        $note->campaign()->associate($campaign);
        $note->author()->associate($admin);
        $note->save();
        KycUpdate::factory()->create();

        $expect = [
            'USR' => User::pluck('ref'),
            'CMP' => Campaign::pluck('ref'),
            'PLG' => Pledge::pluck('ref'),
            'INS' => RepaymentSchedule::pluck('ref'),
            'NTE' => RiskNote::pluck('ref'),
            'KYC' => KycUpdate::pluck('ref'),
            'AUD' => AuditLog::pluck('ref'),
            'TXN' => WalletTransaction::pluck('transfer_ref'),
        ];
        foreach ($expect as $prefix => $refs) {
            $this->assertNotEmpty($refs, $prefix);
            foreach ($refs as $ref) {
                $this->assertStringStartsWith("{$prefix}-", $ref);
                $this->assertTrue(Reference::isValid($ref), $ref);
            }
        }

        // A transfer's debit and credit share one TXN reference; no two transfers do.
        $legs = WalletTransaction::selectRaw('transfer_ref, count(*) as n')->groupBy('transfer_ref')->pluck('n');
        $this->assertSame([2], $legs->unique()->values()->all());
        // An audit entry names its subject's reference.
        $this->assertSame($campaign->ref, AuditLog::where('subject_type', Campaign::class)->where('subject_id', $campaign->id)->value('subject_ref'));
    }

    public function test_tc_68_05_every_model_with_a_reference_declares_a_known_prefix_for_its_own_table(): void
    {
        $models = [User::class, Campaign::class, Pledge::class, RepaymentSchedule::class, BusinessReport::class, KycUpdate::class, VerificationDecision::class, RiskNote::class, AuditLog::class];
        foreach ($models as $model) {
            $this->assertContains(HasReference::class, class_uses($model), $model);
            [$table, $column] = Reference::TYPES[$model::REFERENCE_PREFIX];
            $this->assertSame([(new $model)->getTable(), 'ref'], [$table, $column], $model);
        }
        $this->assertSame(['wallet_transactions', 'transfer_ref'], array_slice(Reference::TYPES['TXN'], 0, 2));
    }

    public function test_tc_68_06_a_clash_is_drawn_again_and_the_database_refuses_a_duplicate(): void
    {
        $tries = 0;
        $ref = Reference::generate('CMP', function () use (&$tries) {
            return ++$tries < 3; // the first two draws are "taken"
        });
        $this->assertSame(3, $tries);
        $this->assertTrue(Reference::isValid($ref));

        $first = Campaign::factory()->create();
        $second = Campaign::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('campaigns')->where('id', $second->id)->update(['ref' => $first->ref]);
    }

    public function test_tc_68_07_references_are_random_not_sequential(): void
    {
        $refs = User::factory()->count(40)->create()->pluck('ref');

        $this->assertCount(40, $refs->unique());
        // In creation order, the references are not in sorted order (sequential ones would be).
        $this->assertNotSame($refs->sort()->values()->all(), $refs->values()->all());
    }

    public function test_tc_68_08_a_seeded_generator_repeats_exactly_and_the_secure_one_returns_after(): void
    {
        $draw = fn () => array_map(fn () => Reference::generate('USR', fn () => false), range(1, 5));

        Reference::seed(46);
        $first = $draw();
        // A seeder that calls another seeds again: the sequence carries on, never repeats.
        Reference::seed(46);
        $this->assertSame([], array_intersect($first, $draw()));

        // A new seeding run (demo:reset) starts the same sequence again.
        Reference::seed(null);
        Reference::seed(46);
        $this->assertSame($first, $draw());

        Reference::seed(null);
        $this->assertNotSame($first, $draw());
    }

    public function test_tc_68_09_the_backfill_fills_what_is_missing_and_a_second_run_changes_nothing(): void
    {
        Carbon::setTestNow('2026-11-26 10:00:00');
        [$campaign] = $this->paidOutCampaign('murabahah', 10_000, 3, [6_000, 4_000]);
        // At least one row in every table that carries a reference: a Mudarabah's report too.
        [$business] = $this->paidOutCampaign('mudarabah', 10_000, 3, [6_000, 4_000]);
        app(WalletLedger::class)->topUp($business->borrower, 2_000_00);
        Carbon::setTestNow('2026-12-26 10:00:00');
        app(BusinessReportService::class)->submit($business->borrower, $business, ['revenue' => 5_000_00, 'costs' => 3_000_00, 'capital_returned' => 3_333_33]);
        KycUpdate::factory()->create();
        $note = new RiskNote;
        $note->body = 'Statements checked.';
        $note->campaign()->associate($campaign);
        $note->author()->associate(User::factory()->admin()->create());
        $note->save();
        $applicant = User::factory()->investor()->create();
        $admin = User::factory()->admin()->create();
        // A verification decided before PB-68: only its audit entry exists.
        $entry = AuditLog::record('user.verified', $applicant, ['reason' => null], $admin);

        // Wipe the references as rows from before PB-68 would have none (placeholders that
        // aren't references, as the columns are required), including a transfer's.
        $plain = ['users', 'campaigns', 'pledges', 'repayment_schedules', 'business_reports', 'kyc_updates', 'risk_notes', 'audit_logs'];
        foreach ($plain as $table) {
            DB::table($table)->update(['ref' => DB::raw("CONCAT('X', LPAD(id, 9, '0'))")]);
        }
        DB::table('audit_logs')->update(['subject_ref' => null]);
        $transfer = WalletTransaction::value('transfer_ref');
        $legs = WalletTransaction::where('transfer_ref', $transfer)->pluck('id');
        DB::table('wallet_transactions')->where('transfer_ref', $transfer)->update(['transfer_ref' => 'T000000001']);
        DB::table('audit_logs')->where('id', $entry->id)->update(['details' => json_encode(['reason' => null, 'transfer_ref' => 'T000000001'])]);

        $filled = ReferenceBackfill::run();

        $this->assertGreaterThan(0, $filled['USR']);
        $this->assertSame(1, $filled['TXN']);
        $this->assertSame(1, $filled['VER']);
        foreach ([...$plain, 'verification_decisions'] as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), "{$table} has a row to check");
            foreach (DB::table($table)->pluck('ref') as $ref) {
                $this->assertTrue(Reference::isValid($ref), "{$table}: {$ref}");
            }
        }
        $legRefs = WalletTransaction::whereKey($legs)->pluck('transfer_ref')->unique();
        $this->assertCount(1, $legRefs, 'both legs share the new reference');
        $this->assertTrue(Reference::isValid($legRefs->first()));
        $this->assertSame($legRefs->first(), AuditLog::find($entry->id)->details['transfer_ref'], 'the audit detail follows the transfer');
        $decision = VerificationDecision::sole();
        $this->assertSame([$applicant->id, $admin->id, 'approved', $entry->id], [$decision->user_id, $decision->admin_id, $decision->decision, $decision->audit_log_id]);
        $this->assertSame($campaign->fresh()->ref, AuditLog::where('subject_type', Campaign::class)->where('subject_id', $campaign->id)->value('subject_ref'));

        $snapshot = $this->allReferences();
        $second = ReferenceBackfill::run();

        $this->assertSame(0, array_sum($second), 'a second run fills nothing');
        $this->assertSame($snapshot, $this->allReferences(), 'and changes nothing');
        $this->artisan('refs:backfill')->expectsOutput('Every row already has a reference.')->assertSuccessful();
    }

    public function test_tc_68_10_reading_a_reference_that_was_not_loaded_fails_loudly(): void
    {
        Campaign::factory()->create();

        // A database the PB-68 migration hasn't reached looks like this: no ref column loaded.
        $partial = Campaign::query()->select('id', 'title')->first();
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('run php artisan migrate');
        $partial->ref;
    }

    /**
     * @return array<string, list<string|null>>
     */
    private function allReferences(): array
    {
        $all = [];
        foreach (Reference::TYPES as [$table, $column]) {
            $all[$table] = DB::table($table)->orderBy('id')->pluck($column)->all();
        }
        $all['subject_ref'] = DB::table('audit_logs')->orderBy('id')->pluck('subject_ref')->all();
        $all['payouts'] = DB::table('investor_payouts')->orderBy('id')->pluck('transfer_ref')->all();

        return $all;
    }
}
