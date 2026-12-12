<?php

namespace Tests\Unit;

use App\Services\CreditReportChecker;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PB-69: each automatic credit report check on its own, with blank, invalid and valid inputs.
 * No database or HTTP: the checker is plain functions of the report and the application.
 */
class CreditReportCheckerTest extends TestCase
{
    /** @return array<string, array{?string, ?string, bool}> */
    public static function names(): array
    {
        return [
            'TC-69-U01 same name, different case' => ['Aisha Mohamed Ibrahim', 'AISHA MOHAMED IBRAHIM', true],
            'TC-69-U02 extra spaces and punctuation' => ['  Aisha  Mohamed-Ibrahim. ', 'AISHA MOHAMED IBRAHIM', true],
            'TC-69-U03 a part missing on the report' => ['Aisha Mohamed Ibrahim', 'AISHA IBRAHIM', false],
            'TC-69-U04 an extra part on the report' => ['Aisha Ibrahim', 'AISHA MOHAMED IBRAHIM', false],
            'TC-69-U05 a different spelling' => ['Aisha Mohammed Ibrahim', 'AISHA MOHAMED IBRAHIM', false],
            'TC-69-U06 the parts in another order' => ['Ibrahim Aisha Mohamed', 'AISHA MOHAMED IBRAHIM', false],
            'TC-69-U07 no name read from the report' => ['Aisha Mohamed Ibrahim', null, false],
            'TC-69-U08 blank on the application' => ['', 'AISHA MOHAMED IBRAHIM', false],
        ];
    }

    #[DataProvider('names')]
    public function test_the_name_is_compared_by_its_parts(?string $application, ?string $report, bool $passed): void
    {
        $check = CreditReportChecker::name($application, $report);

        $this->assertSame($passed, $check['passed']);
        if (! $passed && $report !== null && $application !== '') {
            $this->assertSame("Name: application {$application}, report {$report}", $check['detail']);
        }
    }

    /** @return array<string, array{?string, string, bool, string}> */
    public static function freshness(): array
    {
        return [
            'TC-69-U09 uploaded the day it was generated' => ['2026-11-30', '2026-11-30', true, 'Generated 30-Nov-2026, 0 days before it was uploaded on 30-Nov-2026.'],
            'TC-69-U10 30 days old (the limit)' => ['2026-11-01', '2026-12-01', true, 'Generated 01-Nov-2026, 30 days before it was uploaded on 01-Dec-2026.'],
            'TC-69-U11 31 days old' => ['2026-10-31', '2026-12-01', false, 'Generated 31-Oct-2026, 31 days before it was uploaded on 01-Dec-2026 (the limit is 30 days).'],
            'TC-69-U12 generated after the upload' => ['2026-12-05', '2026-12-01', false, 'Generated 05-Dec-2026, after it was uploaded on 01-Dec-2026.'],
            'TC-69-U13 no generated date read' => [null, '2026-12-01', false, 'The report’s generated date couldn’t be read.'],
        ];
    }

    #[DataProvider('freshness')]
    public function test_a_report_must_be_generated_at_most_30_days_before_it_was_uploaded(?string $generated, string $uploaded, bool $passed, string $detail): void
    {
        $check = CreditReportChecker::fresh($generated, CarbonImmutable::parse($uploaded));

        $this->assertSame([$passed, $detail], [$check['passed'], $check['detail']]);
    }

    /**
     * [declared a month, instalments on the report, passed]. Allowed difference: the larger of
     * MVR 500 and 10% of the report's total.
     *
     * @return array<string, array{?string, list<array<string, mixed>>, bool}>
     */
    public static function commitments(): array
    {
        $loan = fn (float $instalment, string $product = 'Personal Loan') => ['product' => $product, 'instalment' => $instalment];

        return [
            'TC-69-U14 the same' => ['3000.00', [$loan(1500), $loan(1500)], true],
            'TC-69-U15 MVR 500 less (the floor)' => ['2500.00', [$loan(3000)], true],
            'TC-69-U16 MVR 501 less' => ['2499.00', [$loan(3000)], false],
            'TC-69-U17 10% of a large total' => ['9000.00', [$loan(10000)], true],
            'TC-69-U18 just over 10%' => ['8999.00', [$loan(10000)], false],
            'TC-69-U19 a home loan isn’t counted' => ['3000.00', [$loan(3000), $loan(12000, 'Home Loan')], true],
            'TC-69-U20 declared more than the report' => ['6000.00', [$loan(3000)], false],
            'TC-69-U21 none declared, none on the report' => ['0.00', [], true],
            'TC-69-U22 nothing declared on the application' => [null, [$loan(3000)], false],
        ];
    }

    #[DataProvider('commitments')]
    public function test_declared_commitments_are_compared_with_the_reports_instalments(?string $declared, array $accounts, bool $passed): void
    {
        $this->assertSame($passed, CreditReportChecker::commitments($declared, $accounts)['passed']);
    }

    public function test_tc_69_u23_a_commitments_mismatch_names_both_amounts_and_the_limit(): void
    {
        $check = CreditReportChecker::commitments('3000.00', [['product' => 'Personal Loan', 'instalment' => 5400], ['product' => 'Home Loan', 'instalment' => 9000]]);

        $this->assertSame('Declared commitments: application MVR 3,000.00 a month, report MVR 5,400.00 a month (home loans not counted). The difference, MVR 2,400.00, is more than MVR 540.00.', $check['detail']);
    }

    /** @return array<string, array{array<string, mixed>, bool, string}> */
    public static function findings(): array
    {
        $ok = array_fill(0, 24, 'OK');
        $account = ['product' => 'Personal Loan', 'instalment' => 1500, 'overdue' => null, 'classification' => 'Pass', 'restructured_on' => null, 'days_past_due' => $ok];
        $report = ['open_accounts' => [$account], 'closed_accounts' => [['classification_at_closure' => 'Pass', 'written_off' => null]], 'suits' => 0, 'dishonours' => 0, 'overview' => ['max_days_overdue_12m' => 0]];

        return [
            'TC-69-U24 nothing found' => [$report, true, 'No overdue amounts, late payments, suits or dishonoured cheques.'],
            'TC-69-U25 no data in the history (ND)' => [[...$report, 'open_accounts' => [[...$account, 'days_past_due' => array_fill(0, 24, null)]]], true, 'No overdue amounts, late payments, suits or dishonoured cheques.'],
            'TC-69-U26 overdue now and late' => [[...$report, 'open_accounts' => [[...$account, 'overdue' => 3000, 'classification' => 'Special Mention', 'days_past_due' => ['OK', 'OK', 45, 75, ...array_fill(0, 20, 'OK')]]]], false,
                'Overdue now: MVR 3,000.00 on 1 facility; late in the last 24 months: up to 75 days past due; 1 facility classified Special Mention.'],
            'TC-69-U27 restructured' => [[...$report, 'open_accounts' => [[...$account, 'restructured_on' => '2026-01-12']]], false, 'Restructured on 12-Jan-2026.'],
            'TC-69-U28 written off when closed' => [[...$report, 'closed_accounts' => [['classification_at_closure' => 'Loss', 'written_off' => 8000]]], false, 'Written off on a closed facility: MVR 8,000.00.'],
            'TC-69-U29 a suit and two dishonoured cheques' => [[...$report, 'suits' => 1, 'dishonours' => 2], false, '1 suit filed; 2 dishonoured cheques.'],
            'TC-69-U30 late only in the overview' => [[...$report, 'overview' => ['max_days_overdue_12m' => 30]], false, 'Late in the last 24 months: up to 30 days past due.'],
        ];
    }

    #[DataProvider('findings')]
    public function test_credit_findings_list_everything_an_administrator_should_look_at(array $report, bool $passed, string $detail): void
    {
        $check = CreditReportChecker::findings($report);

        $this->assertSame([$passed, $detail], [$check['passed'], $check['detail']]);
    }

    public function test_tc_69_u31_the_identity_checks_ignore_case_spaces_and_punctuation_only(): void
    {
        $report = ['report_number' => 'W-1/2026', 'generated_on' => '2026-11-30', 'name' => 'AISHA IBRAHIM', 'date_of_birth' => '1990-03-21', 'national_id' => 'a 990-001',
            'open_accounts' => [], 'closed_accounts' => [], 'overview' => [], 'suits' => 0, 'dishonours' => 0];
        $application = ['name' => 'Aisha Ibrahim', 'date_of_birth' => '1990-03-12', 'national_id' => 'A990001', 'monthly_debt_repayments' => '0.00'];

        $checks = collect(CreditReportChecker::run($report, $application, CarbonImmutable::parse('2026-12-01'), null))->keyBy('key');

        $this->assertSame(array_keys(CreditReportChecker::LABELS), $checks->keys()->all());
        $this->assertTrue($checks['national_id']['passed']);
        $this->assertTrue($checks['name']['passed']);
        $this->assertFalse($checks['date_of_birth']['passed']);
        $this->assertSame('Date of birth: application 12-Mar-1990, report 21-Mar-1990', $checks['date_of_birth']['detail']);
    }

    public function test_tc_69_u32_a_report_number_another_account_uploaded_is_flagged(): void
    {
        $this->assertTrue(CreditReportChecker::unique('W-1/2026', null)['passed']);
        $this->assertSame(['passed' => false, 'detail' => 'Report W-1/2026 was also uploaded by account USR-7K2M9Q.'],
            array_intersect_key(CreditReportChecker::unique('W-1/2026', 'USR-7K2M9Q'), ['passed' => 1, 'detail' => 1]));
        $this->assertFalse(CreditReportChecker::unique(null, null)['passed']);
    }

    public function test_tc_69_u33_an_unreadable_report_fails_only_the_readable_check_and_says_why(): void
    {
        $checks = CreditReportChecker::unreadable('image_only');

        $this->assertCount(1, $checks);
        $this->assertSame(['readable', false], [$checks[0]['key'], $checks[0]['passed']]);
        $this->assertStringContainsString('scan or photo', $checks[0]['detail']);
        $this->assertStringContainsString('Couldn’t check automatically', CreditReportChecker::unreadable('unavailable')[0]['detail']);
    }

    public function test_tc_69_u34_no_check_wording_says_interest_or_guaranteed(): void
    {
        foreach ([...CreditReportChecker::LABELS, ...CreditReportChecker::UNREADABLE] as $text) {
            $this->assertDoesNotMatchRegularExpression('/interest|guarantee/i', $text);
        }
    }

    /**
     * TC-69-U35 (found while capturing the report screenshots): a passing identity check read
     * "The Date of birth matches the application." No detail puts a check's label after "The".
     */
    public function test_tc_69_u35_passing_check_details_are_written_in_sentence_case(): void
    {
        $report = ['report_number' => 'W-1/2026', 'generated_on' => '2026-11-30', 'name' => 'AISHA IBRAHIM', 'date_of_birth' => '1990-03-12', 'national_id' => 'A990001',
            'open_accounts' => [], 'closed_accounts' => [], 'overview' => [], 'suits' => 0, 'dishonours' => 0];
        $application = ['name' => 'Aisha Ibrahim', 'date_of_birth' => '1990-03-12', 'national_id' => 'A990001', 'monthly_debt_repayments' => '0.00'];

        $checks = collect(CreditReportChecker::run($report, $application, CarbonImmutable::parse('2026-12-01'), null))->keyBy('key');

        $this->assertSame('Date of birth matches the application.', $checks['date_of_birth']['detail']);
        $this->assertSame('National ID matches the application.', $checks['national_id']['detail']);
        foreach ($checks as $key => $check) {
            $this->assertTrue($check['passed'], $key);
            $this->assertDoesNotMatchRegularExpression('/\bThe [A-Z]/', $check['detail'], $key);
        }
    }
}
