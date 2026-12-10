<?php

namespace Database\Seeders\Demo;

use App\Http\Requests\Campaign\StoreCampaignRequest;
use App\Models\BusinessReport;
use App\Models\Campaign;
use App\Models\RepaymentSchedule;
use App\Models\RiskScore;
use App\Models\ShariahRuleVersion;
use App\Models\User;
use App\Services\BusinessReportService;
use App\Services\CampaignReviewService;
use App\Services\CampaignSubmissionService;
use App\Services\PledgeService;
use App\Services\RepaymentService;
use App\Services\RiskScorer;
use App\Services\SettlementService;
use App\Services\ShariahRules;
use App\Services\WalletLedger;
use App\Support\Money;
use App\Support\MudarabahCapital;
use Database\Seeders\DemoData;
use Database\Seeders\KycDemo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Everything that has happened on the demo platform (PB-46), told through the real services:
 * requests are submitted (CampaignSubmissionService), scored by the real risk model (RiskScorer,
 * so Flask must be running), approved, rejected or suspended (CampaignReviewService), pledged to
 * (PledgeService, which funds and pays out), settled at their deadline (SettlementService), repaid
 * (RepaymentService) and reported on (BusinessReportService). Nothing writes a status, a score or
 * a ledger entry directly, so `wallet:reconcile` passes and every page shows what the services
 * would have produced.
 *
 * PB-70: 60 requests, 30 for each risk model. The amounts, purposes and people are chosen (scored
 * in Python first) so that each model's grades form a bell: 3 A, 6 B, 10 C, 8 D and 3 E, with every
 * grade among the requests waiting, live and completed. The comment above each group lists its
 * grades; risk-service/tests/test_demo_grades.py checks them against the real models.
 *
 * Every contract in every state it can be in:
 *  - waiting for review, rejected, live (two closing within 3 days), suspended;
 *  - funded and paid out (a campaign is paid out the moment its last pledge funds it, so
 *    "funded" shows as repaying, with its funded date), repaying on time, one overdue, paid off
 *    early, completed;
 *  - refunded after missing its target;
 *  - Mudarabah reports approved, waiting for review and a genuine loss that a later profit
 *    restores, and a planned date passed with no report yet (the SME testers').
 * There are no drafts: the request form submits straight away, so the app has no draft state.
 */
final class Story
{
    /** Investors who fill the rest of each campaign, in turn. Imran (overdue) and Zeena (Shariah-only) only pledge where named. */
    private const CROWD = ['naail', 'shirufa', 'lamya', 'raufa', 'hassan', 'azim', 'sana', 'khadheeja', 'vishan'];

    /** Shares of a campaign's amount a crowd pledge takes, in turn, so pledges vary like real ones. */
    private const CROWD_SHARES = [0.16, 0.11, 0.21, 0.08, 0.14, 0.18, 0.09, 0.12];

    /** Times of day pledges are made, in turn. */
    private const PLEDGE_TIMES = ['09:40', '12:15', '20:30', '17:05', '21:45', '08:20', '13:50', '19:10'];

    /** @var array<string, Campaign> */
    private array $campaigns = [];

    private int $crowdTurn = 0;

    public function __construct(private readonly Timeline $t, private readonly Cast $cast) {}

    public function campaign(string $key): Campaign
    {
        return ($this->campaigns[$key] ?? throw new RuntimeException("No demo campaign \"{$key}\" yet."))->fresh();
    }

    /**
     * Queue the whole story on the Timeline (Timeline::run plays it).
     */
    public function tell(): void
    {
        $this->wallets();
        $this->shariahRules();
        $this->completed();
        $this->repaying();
        $this->notFunded();
        $this->live();
        $this->waiting();
        $this->decided();

        // PB-62: an update waiting in the admin's KYC queue: the Shariah investor has moved house.
        $this->t->at($this->t->daysAgo(2, '19:30'), 'KYC update', fn () => KycDemo::movedHouse($this->cast->get('zeena'), 'hulhumale'));
    }

    /**
     * PB-65: once the story has played, borrowers who don't invest have Shariah mode on when their
     * most recent request is a Murabahah or Mudarabah, as if they had turned it on with the toggle
     * before applying (the same starting point the migration gave existing accounts). UAT testers
     * start with it off, so every contract is there to try.
     */
    public static function borrowerModes(): void
    {
        User::whereNull('investing_enabled_at')->whereHas('campaigns')->where('email', 'not like', '%@amanah.test')->get()->each(function (User $user) {
            $latest = $user->campaigns()->latest('id')->value('contract_type');
            $user->forceFill(['shariah_mode' => Campaign::isShariahContract($latest)])->save();
        });
    }

    /**
     * Investors top up soon after joining, the crowd again later; people who borrow and invest top
     * up when they start investing; the testers get what their tasks need.
     */
    private function wallets(): void
    {
        $topUp = fn (string $key, int $daysAgo, int $mvr) => $this->t->at($this->t->daysAgo($daysAgo, '19:00'), "top up {$key}", fn () => app(WalletLedger::class)->topUp($this->cast->get($key), $mvr * 100));

        foreach (People::INVESTORS as $key => $person) {
            $topUp($key, $person['joined'] - 5, ['ibrahim' => 150_000, 'zeena' => 90_000, 'imran' => 100_000][$key] ?? 450_000);
        }
        foreach (self::CROWD as $key) {
            $topUp($key, 120, 350_000);
        }
        $topUp('ibrahim', 100, 100_000);

        foreach (People::INDIVIDUALS as $key => $person) {
            if (isset($person['invests'])) {
                $topUp($key, $person['invests'] - 1, 10_000);
            }
        }

        foreach (array_keys(Testers::INVESTORS) as $key) {
            $topUp($key, 4, Testers::INVESTOR_MVR);
        }
        $topUp('returning', 4, Testers::INVESTOR_MVR);
        foreach (array_keys(Testers::BORROWERS) as $key) {
            $topUp($key, 199, 10_000);
            $topUp($key, 4, 40_000);
        }
        // Enough to pay investors their capital and profit when the next report is approved.
        foreach (array_keys(Testers::SMES) as $key) {
            $topUp($key, 4, 40_000);
        }
    }

    /**
     * PB-32: two rule changes after version 1, so requests show different versions and the
     * history page has entries. Version 2 prohibits "Other services" for a month; version 3
     * allows it again.
     */
    private function shariahRules(): void
    {
        // Version 1 comes from its migration, stamped with the moment the database was built.
        // In the demo the platform opened 500 days ago, the day the administrators joined (Cast),
        // so the rules were in force before the first request. The model refuses any change to a
        // saved version, which is right for the app; the seed sets the history directly.
        $this->t->at($this->t->daysAgo(500, '08:00'), 'Shariah rules v1', function () {
            DB::table('shariah_rule_versions')->where('version', 1)->update(['created_at' => now()]);
        });
        $this->t->at($this->t->daysAgo(40, '14:00'), 'Shariah rules v2', function () {
            $current = ShariahRuleVersion::current();
            app(ShariahRules::class)->update($this->cast->get('shariah'), [...$current->prohibited_sectors, 'other_services'], $current->allowed_contracts,
                'Other services prohibited for Murabahah and Mudarabah while the screening list for service businesses is reviewed.');
        });
        $this->t->at($this->t->daysAgo(14, '10:30'), 'Shariah rules v3', function () {
            $current = ShariahRuleVersion::current();
            app(ShariahRules::class)->update($this->cast->get('shariah'), array_values(array_diff($current->prohibited_sectors, ['other_services'])), $current->allowed_contracts,
                'Other services allowed again: the screening review is finished, and the administrator checks each service business’s activities at review.');
        });
    }

    /**
     * Financing paid back in full. Most borrowers cleared it early; two ran to the end.
     */
    private function completed(): void
    {
        // ---- Individuals: A B C C D D E ----
        $this->funded('flat', 'saaid', $this->t->monthsAgo(13, 10, '20:15'), $this->murabahah('Furniture for a new flat in Villimalé', 'personal', 18_000, 1_350, 12, 'Bedroom and living room furniture set',
            'A bed, wardrobe, sofa and dining table for the flat my family moved into, bought from a furniture shop in Malé and repaid from my salary.', null), ['ibrahim' => 4_000]);
        $this->funded('certificate', 'borrower1', $this->t->monthsAgo(10, 12, '15:20'), $this->murabahah('Project management certificate', 'education', 15_000, 1_100, 12, 'Course, study materials and exam fees',
            'The course, books and exam fee for a project management certificate, which my employer asks for before a promotion.', null), ['ibrahim' => 3_000],
            repay: ['payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(5, 3, '20:10')]);
        $this->funded('bike', 'borrower3', $this->t->monthsAgo(10, 4, '18:40'), $this->murabahah('Motorbike for getting to work', 'personal', 40_000, 3_200, 12, 'A new 125cc motorbike',
            'A motorbike to get to work in Hithadhoo, instead of paying for taxis twice a day.', null), ['imran' => 4_000],
            repay: ['late' => [3 => 2], 'payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(4, 25, '19:30')]);
        $this->funded('car', 'shiyam', $this->t->monthsAgo(8, 20, '12:40'), $this->conventional('Second-hand family car', 'personal', 60_000, 9.0, 12,
            'A second-hand hatchback from a dealer in Hulhumalé, to take the children to school now that we have moved out of Malé.', null), ['ibrahim' => 5_000],
            repay: ['late' => [2 => 4], 'payoffAfter' => 6, 'payoffAt' => $this->t->monthsAgo(2, 8, '18:15')]);
        $this->funded('accounts', 'borrower2', $this->t->monthsAgo(10, 8, '11:30'), $this->murabahah('Evening accounting course', 'education', 15_000, 1_200, 12, 'Course fees and textbooks',
            'A one-year evening course in accounting, so I can move from the front desk to the finance team at work.', null), ['zeena' => 3_000],
            repay: ['payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(4, 28, '21:05')]);
        $this->funded('nursing', 'borrower4', $this->t->monthsAgo(10, 15, '13:10'), $this->murabahah('Nursing certificate fees', 'education', 15_000, 1_350, 12, 'Course fees and uniform',
            'A certificate in community nursing, taught at weekends in Fuvahmulah, with the uniform and books it needs.', null), ['zeena' => 2_000],
            repay: ['late' => [2 => 5], 'payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(5, 5, '17:20')]);
        $this->funded('licence', 'abdulla', $this->t->monthsAgo(11, 10, '16:25'), $this->conventional('Captain’s licence course', 'education', 15_000, 12.0, 12,
            'The course and exam for a captain’s licence, so I can skipper the ferry I have worked on as crew for ten years.', null), ['imran' => 2_000],
            repay: ['late' => [4 => 6], 'payoffAfter' => 8, 'payoffAt' => $this->t->monthsAgo(3, 2, '20:45')]);

        // ---- Businesses: A B C C D D E ----
        $this->funded('pharmacy', 'raniya', $this->t->monthsAgo(8, 2, '10:45'), $this->murabahah('Pharmacy refrigerators and shelving', 'growth', 140_000, 10_500, 24, 'Two medical-grade refrigerators and pharmacy shelving',
            'Medical-grade refrigerators for vaccines and insulin, and new shelving for the dispensary, so we can stock what the island clinic prescribes instead of ordering from Malé.',
            'Thinadhoo Family Pharmacy has served Thinadhoo since 2018 and is the only pharmacy open late on the island.'), ['ibrahim' => 5_000, 'zeena' => 5_000],
            repay: ['payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(2, 20, '16:30')]);
        $this->funded('espresso', 'sme1', $this->t->monthsAgo(9, 14, '15:20'), $this->murabahah('Espresso machines and outdoor seating', 'growth', 180_000, 14_400, 12, 'Two espresso machines, tables and chairs',
            'Two espresso machines and seating for the terrace, so we can serve breakfast to the offices that opened across the road.',
            'Lagoon Bites Cafe has run in Hulhumalé since 2018, with six staff.'), ['ibrahim' => 5_000],
            repay: ['payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(4, 5, '14:00')]);
        $this->funded('freezer', 'sme2', $this->t->monthsAgo(9, 10, '09:50'), $this->murabahah('Blast freezer for the landing site', 'growth', 165_000, 13_200, 12, 'A two-tonne blast freezer',
            'A blast freezer at the Eydhafushi landing site, so the afternoon catch can be frozen the same day and sent to resorts in the morning.',
            'Baa Atoll Reef Fish buys from nine local boats and has supplied resorts in Baa since 2020.'), ['zeena' => 4_000],
            repay: ['late' => [3 => 3], 'payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(4, 2, '11:40')]);
        $this->funded('term', 'sme3', $this->t->monthsAgo(9, 6, '17:15'), $this->conventional('School-term stock', 'growth', 140_000, 9.5, 12,
            'Uniforms, books and bags bought before the school year starts, when the suppliers in Malé give the best price for a full order.',
            'Faru Stationery sells school and office supplies in Villimalé and has traded since 2021.'), ['ibrahim' => 4_000, 'imran' => 5_000],
            repay: ['payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(3, 28, '10:20')]);
        $this->funded('engines', 'sme4', $this->t->monthsAgo(9, 18, '13:45'), $this->murabahah('Outboard engines for the second boat', 'growth', 190_000, 17_100, 12, 'Two 200 hp outboard engines',
            'Two new outboard engines for our second speedboat, which has been out of service since its engines failed in the high season.',
            'Addu Speedboat Transfers carries airport passengers and resort staff around Addu.'), ['zeena' => 5_000],
            repay: ['payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(4, 8, '09:30')]);
        $this->funded('mixer', 'naseer', $this->t->monthsAgo(8, 5, '13:30'), $this->mudarabah('Block-making machine and concrete mixer', 'growth', 380_000, 60, 6,
            'A block-making machine and a mixer, to make the blocks for six house contracts we have signed on Fonadhoo and Gan instead of shipping them in.',
            'Fonadhoo Builders has built houses and public works in Laamu since 2020.'), ['ibrahim' => 8_000, 'zeena' => 6_000], reports: [
                [98_000, 81_000], [112_000, 90_500], [87_000, 76_000], [104_000, 85_000], [121_000, 96_500], [109_000, 88_000],
            ]);
        $this->funded('wholesale', 'shareef', $this->t->monthsAgo(9, 2, '11:05'), $this->conventional('Wholesale stock and cold shelves', 'growth', 360_000, 11.0, 24,
            'A full container of stock bought direct from the importer, and cold shelves to sell fresh fruit and dairy for the first time.',
            'Atoll Mart is a grocery and hardware shop in Kulhudhuffushi that has traded since 2016.'), ['ibrahim' => 6_000, 'imran' => 6_000],
            repay: ['late' => [2 => 3, 5 => 6], 'payoffAfter' => 6, 'payoffAt' => $this->t->monthsAgo(2, 20, '15:10')]);
    }

    /**
     * Financing being paid back: on time, one overdue, and Mudarabahs at every point of reporting.
     */
    private function repaying(): void
    {
        // ---- Individuals: B B C C D D ----
        $this->funded('diploma', 'borrower1', $this->t->monthsAgo(3, 20, '20:20'), $this->murabahah('Postgraduate diploma in management', 'education', 30_000, 2_400, 24, 'Course fees for the first year',
            'The first year of a part-time postgraduate diploma at a college in Malé, paid back from my salary.', null), ['ibrahim' => 4_000]);
        $this->funded('aircon', 'borrower2', $this->t->monthsAgo(3, 18, '12:50'), $this->murabahah('Air conditioners for the house', 'personal', 40_000, 3_200, 24, 'Three split air conditioners, installed',
            'Three air conditioners for my parents’ house in Villimalé, where my father is recovering from surgery.', null), ['zeena' => 4_000]);
        $this->funded('kitchen', 'borrower3', $this->t->monthsAgo(3, 16, '16:05'), $this->murabahah('A new kitchen', 'personal', 60_000, 4_800, 24, 'Kitchen cabinets, worktop and cooker',
            'New cabinets, a worktop and a cooker, after the old kitchen was damaged by damp.', null), [],
            repay: ['late' => [2 => 2]]);
        $this->funded('roof', 'waheeda', $this->t->monthsAgo(3, 15, '10:35'), $this->murabahah('Roof repairs before the rains', 'personal', 60_000, 5_100, 24, 'Roofing sheets, timber and labour',
            'New roofing sheets and timber for the house I share with my mother in Thinadhoo, which leaked all through the last monsoon.', null), ['borrower2' => 2_000],
            repay: ['late' => [2 => 3]]);
        $this->funded('extension', 'borrower4', $this->t->monthsAgo(3, 12, '19:15'), $this->murabahah('Home extension for my parents', 'personal', 90_000, 7_200, 24, 'Building materials for one room and a bathroom',
            'Building materials for a room and a bathroom on the ground floor, so my parents can move in with me.', null), [],
            repay: ['late' => [2 => 4]]);
        // Four instalments due, the fourth unpaid: the one overdue campaign.
        $this->funded('van', 'rameez', $this->t->monthsAgo(4, 4, '10:10'), $this->conventional('Used minivan', 'personal', 150_000, 10.0, 36,
            'A used seven-seat minivan for the family, bought from a dealer in Malé and shipped to Maafushi.', null), ['ibrahim' => 6_000, 'imran' => 6_000],
            repay: ['late' => [3 => 5], 'unpaidFrom' => 4]);

        // ---- Businesses: B B C C D D ----
        $this->funded('laundry', 'zoona', $this->t->monthsAgo(4, 12, '09:50'), $this->murabahah('Laundry and solar water heating', 'growth', 180_000, 14_400, 24, 'Commercial laundry machines and solar water heaters',
            'Laundry machines and solar water heaters, so we wash our own sheets instead of sending them to Malé on the ferry, and stop heating water with diesel power.',
            'Reef Breeze has run in Fuvahmulah since 2019, with mostly diving guests.'), ['ibrahim' => 5_000, 'zeena' => 3_000, 'borrower1' => 3_000, 'borrower4' => 2_000, 'shiyam' => 2_000]);
        // Profit, a genuine loss, a profit that restores it, and a report waiting for review.
        $this->funded('truck', 'grill', $this->t->monthsAgo(4, 6, '12:40'), $this->mudarabah('Food truck for Malé evenings', 'growth', 300_000, 60, 24,
            'A food truck with a full kitchen, to sell grilled fish wraps and fresh juice at evening events around Malé when the beach is quiet.',
            'Artificial Beach Grill has served grilled fish by the Artificial Beach in Malé since 2022.'), ['ibrahim' => 10_000, 'zeena' => 6_000, 'imran' => 5_000, 'saaid' => 3_000, 'borrower3' => 3_000], reports: [
                [64_000, 49_500],
                [31_000, 35_500, 'loss' => 'Two weeks of closures for road works on Boduthakurufaanu Magu: a genuine business loss, not negligence.'],
                [66_500, 50_000],
                [61_000, 47_000, 'pending' => true],
            ]);

        // The SME testers: two reports approved, the third due five days ago and not sent yet.
        $this->funded('kitchen2', 'sme1', $this->t->monthsAgo(3, 5, '14:30'), $this->mudarabah('Catering kitchen', 'growth', 250_000, 60, 24,
            'A second kitchen to cook for office lunches and school events, which we turn down now because the cafe kitchen is full.',
            'Lagoon Bites Cafe has run in Hulhumalé since 2018, with six staff.'), ['ibrahim' => 6_000], reports: [[62_000, 48_000], [58_000, 45_500]]);
        $this->funded('processing', 'sme2', $this->t->monthsAgo(3, 5, '10:55'), $this->mudarabah('Fish processing tables and scales', 'growth', 200_000, 60, 24,
            'Steel tables, scales and a packing line, so we can sell cleaned and packed fillets to resorts instead of whole fish.',
            'Baa Atoll Reef Fish buys from nine local boats and has supplied resorts in Baa since 2020.'), ['zeena' => 5_000], reports: [[51_000, 40_500], [47_500, 38_000]]);
        $this->funded('printing', 'sme3', $this->t->monthsAgo(3, 5, '17:25'), $this->mudarabah('Printing and copying service', 'growth', 340_000, 60, 36,
            'A digital press, two copiers and a cutter, to print exam papers, menus and signs that shops in Villimalé now order from Malé.',
            'Faru Stationery sells school and office supplies in Villimalé and has traded since 2021.'), ['ibrahim' => 5_000], reports: [[49_000, 39_000], [52_500, 41_000]]);
        $this->funded('speedboat', 'sme4', $this->t->monthsAgo(3, 5, '12:10'), $this->mudarabah('Third transfer speedboat', 'growth', 270_000, 60, 36,
            'A third speedboat for the new resort contract, which needs a boat at Gan airport for every flight.',
            'Addu Speedboat Transfers carries airport passengers and resort staff around Addu.'), ['zeena' => 5_000], reports: [[57_000, 45_000], [60_500, 47_500]]);
    }

    /**
     * Two campaigns that missed their target: every pledge was refunded at the deadline.
     */
    private function notFunded(): void
    {
        $this->missed('coconut', 'arif', 52, $this->mudarabah('Coconut oil press', 'growth', 60_000, 55, 18,
            'A cold press and bottling line for virgin coconut oil from Kaashidhoo’s own palms, to sell to resort spas and shops in Malé.',
            'Kaashidhoo Coconut Co. has bought coconuts from island farmers and sold them in Malé since 2023.'), ['ibrahim' => 5_000], crowd: 17_000);
        $this->missed('sewing', 'shaufa', 44, $this->murabahah('Sewing machine and overlocker', 'personal', 18_000, 1_600, 24, 'Sewing machine and overlocker',
            'A sewing machine and an overlocker, to make my children’s school uniforms and my own clothes at home.', null), ['imran' => 2_000], crowd: 5_000);
    }

    /**
     * Open campaigns, approved between 2 and 28 days ago, so their deadlines fall from 2 to 28
     * days from now.
     */
    private function live(): void
    {
        // ---- Individuals: A B C C C D D E ----
        $this->open('appliances', 'borrower1', 9, $this->murabahah('Washing machine and fridge', 'personal', 25_000, 1_900, 36, 'Front-loading washing machine and fridge',
            'A washing machine and a fridge for our flat in Hulhumalé, to replace the ones that came with it.', null), [], crowd: 8_000);
        $this->open('masters', 'imad', 16, $this->murabahah('Master’s degree in public health', 'education', 30_000, 2_400, 24, 'Laptop and the first year of course fees',
            'The first year of a part-time master’s in public health at a college in Malé, with the laptop it needs, paid back from my salary at the health centre.', null), ['ibrahim' => 2_000], crowd: 12_000);
        $this->open('laptop', 'borrower2', 8, $this->murabahah('Laptop and home office', 'personal', 25_000, 2_000, 36, 'Laptop, desk and chair',
            'A laptop, a desk and a proper chair, now that my new job in the finance team lets me work from home two days a week.', null), [], crowd: 6_000);
        $this->open('renovation', 'looza', 12, $this->conventional('Flat renovation in Malé', 'personal', 150_000, 8.5, 36,
            'New wiring, plumbing and two bathrooms for the flat I inherited in Malé, so my sister’s family can move in.', null), ['ibrahim' => 5_000], crowd: 38_000);
        $this->open('scooter', 'nafha', 5, $this->murabahah('Electric scooter and solar charger', 'personal', 40_000, 5_000, 60, 'Electric scooter and a rooftop solar charger',
            'An electric scooter and a small solar charger on our roof, so I stop buying petrol to get around Hulhumalé.', null), ['nadha' => 1_500], crowd: 7_000);
        $this->open('nursery', 'shaufa', 2, $this->conventional('Moving into our first home', 'personal', 60_000, 10.5, 36,
            'A deposit, beds, a cooker and a fridge for the first home my husband and I have rented on our own.', null), [], crowd: 4_000);
        $this->open('furniture', 'borrower3', 7, $this->murabahah('Bedroom furniture', 'personal', 30_000, 2_700, 36, 'Beds, wardrobes and mattresses',
            'Beds, wardrobes and mattresses for the two rooms my brothers are moving into.', null), [], crowd: 5_000);
        $this->open('degree', 'borrower4', 6, $this->murabahah('Nursing degree, first year', 'education', 30_000, 3_600, 36, 'Course fees for the first year',
            'The first year of a nursing degree at the Fuvahmulah campus, following the certificate I finished this year.', null), [], crowd: 3_000);

        // ---- Businesses: A B C C C D D E ----
        // The SME testers' (one each): MVR 3,000 left, for their investor tester to fund.
        $this->open('jetty', 'sme4', 6, $this->murabahah('Passenger jetty and ticket office', 'growth', 140_000, 10_500, 36, 'Floating jetty and a ticket office cabin',
            'A floating jetty and a small ticket office at our berth, so passengers no longer climb down the harbour wall.',
            'Addu Speedboat Transfers carries airport passengers and resort staff around Addu.'), [], crowd: 140_000 - Testers::LEFT_TO_FUND_MVR);
        $this->open('cafe', 'sme1', 9, $this->murabahah('Second cafe in Hulhumalé Phase 2', 'growth', 300_000, 25_500, 36, 'Counter, kitchen equipment and furniture',
            'Fitting out a second cafe in Phase 2, where four apartment towers have just opened with nowhere to eat nearby.',
            'Lagoon Bites Cafe has run in Hulhumalé since 2018, with six staff.'), [], crowd: 300_000 - Testers::LEFT_TO_FUND_MVR);
        $this->open('ice', 'sme2', 8, $this->murabahah('Ice plant for the landing site', 'growth', 260_000, 20_800, 36, 'Flake ice machine and an insulated store',
            'A flake ice machine and an insulated store, so boats can load ice here instead of sailing to Dharavandhoo for it.',
            'Baa Atoll Reef Fish buys from nine local boats and has supplied resorts in Baa since 2020.'), [], crowd: 260_000 - Testers::LEFT_TO_FUND_MVR);
        $this->open('bookshop', 'sme3', 7, $this->murabahah('Bookshop and reading corner', 'growth', 180_000, 15_300, 36, 'Shelving, books and reading corner furniture',
            'Shelving and stock for a bookshop on our first floor, with a reading corner for children after school.',
            'Faru Stationery sells school and office supplies in Villimalé and has traded since 2021.'), [], crowd: 180_000 - Testers::LEFT_TO_FUND_MVR);

        $this->open('dive', 'hawwa', 27, $this->murabahah('Dive compressor and tanks', 'growth', 200_000, 15_000, 48, 'Dive compressor and 40 aluminium tanks',
            'A new dive compressor and forty tanks, so we can fill tanks for the guest houses on Maafushi and Guraidhoo every morning instead of turning divers away.',
            'Reef Dive Supplies sells and services dive gear on Maafushi and fills tanks for three dive schools.'), ['ibrahim' => 8_000, 'imad' => 2_000], crowd: 120_000);
        // A pooled sector: scored without its sector, and marked "Indicative only".
        $this->open('hydro', 'faisal', 28, $this->mudarabah('Hydroponic greenhouse', 'growth', 190_000, 55, 36,
            'A hydroponic greenhouse for lettuce, herbs and tomatoes, sold to resorts in Lhaviyani that now fly their salad greens in from abroad.',
            'Green Atoll Farms grows chillies and papaya on a leased plot in Naifaru.'), ['ibrahim' => 5_000, 'zeena' => 4_000], crowd: 110_000);
        $this->open('minimart', 'shifa', 18, $this->conventional('Move to a bigger shop', 'growth', 350_000, 12.0, 60,
            'Fitting out and stocking a bigger shop by the Eydhafushi harbour, three times the size of the one we rent now.',
            'Handhuvaree Mini Mart has sold groceries in Eydhafushi since 2023.'), ['ibrahim' => 3_000], crowd: 55_000);
        // PB-32: a business in a prohibited sector can still raise conventional financing. Below
        // MVR 123,360, so its grade is "Indicative only".
        $this->open('cellarvan', 'cellar', 11, $this->conventional('Refrigerated delivery van', 'growth', 75_000, 9.5, 36,
            'A refrigerated van to deliver to resort supply boats at the Malé harbour, replacing the hired van we use now.',
            'Resort Cellar Supplies imports and delivers beverages to resorts under licence.'), [], crowd: 18_000, submittedTime: '15:00');
    }

    /**
     * Requests waiting for review. Three have a credit report that needs a look (People 'report').
     */
    private function waiting(): void
    {
        // ---- Individuals: A B C C D E ----
        $this->submit('repairs', 'zaha', $this->t->daysAgo(1, '19:25'), $this->murabahah('Roof and kitchen repairs after the monsoon', 'personal', 15_000, 1_100, 36, 'Roofing sheets, timber and kitchen cabinets',
            'New roofing sheets and kitchen cabinets after the south-west monsoon flooded our kitchen, bought from a hardware shop in Naifaru.', null));
        $this->submit('household', 'shakir', $this->t->daysAgo(2, '20:15'), $this->murabahah('Household appliances', 'personal', 50_000, 4_000, 24, 'Fridge, washing machine, cooker and two air conditioners',
            'Appliances for the house I have just finished building in Kulhudhuffushi, bought together from one shop for a better price.', null));
        $this->submit('wedding', 'riza', $this->t->daysAgo(4, '21:40'), $this->conventional('Wedding and first home', 'personal', 40_000, 10.0, 24,
            'A small wedding in Hithadhoo, and the furniture for the flat we will rent afterwards.', null));
        $this->submit('dental', 'adam', $this->t->daysAgo(1, '12:30'), $this->conventional('Dental surgery abroad', 'personal', 75_000, 9.0, 12,
            'Dental surgery and two weeks’ stay in Colombo, for treatment I can’t have in Fuvahmulah.', null));
        $this->submit('course', 'shiyam', $this->t->daysAgo(10, '20:40'), $this->murabahah('Laptop and course fees for an accounting diploma', 'education', 36_000, 2_880, 24, 'Laptop and the first year of course fees',
            'A part-time accounting diploma at a college in Malé, with the laptop it needs, paid back from my salary.', null));
        $this->submit('bakery', 'hamdhan', $this->t->daysAgo(3, '18:20'), $this->murabahah('Starting a home bakery', 'start_up', 60_000, 6_600, 36, 'Oven, mixer and display fridge',
            'An oven, a mixer and a display fridge, to start selling the cakes I make for friends in Villimalé as a small business.', null));

        // ---- Businesses: A B C C D E ----
        $this->submit('ultrasound', 'rishfa', $this->t->daysAgo(2, '11:50'), $this->murabahah('Clinic ultrasound machine', 'growth', 160_000, 12_000, 36, 'Portable ultrasound machine with two probes',
            'A portable ultrasound machine, so expecting mothers in Addu can have their scans at our clinic instead of travelling to the regional hospital.',
            'Care Plus Clinic is a family practice in Hithadhoo with two doctors and a team of ten.'));
        $this->submit('produce', 'shazna', $this->t->daysAgo(2, '13:15'), $this->murabahah('Delivery tricycles and crates', 'growth', 120_000, 14_400, 48, 'Three electric cargo tricycles and 200 crates',
            'Three electric cargo tricycles and crates to deliver vegetables from Fuvahmulah farms to shops and cafes each morning.',
            'Fuvahmulah Fresh Produce started in 2024, buying from farmers and selling at the market.'));
        $this->submit('wing', 'zoona', $this->t->daysAgo(3, '21:10'), $this->mudarabah('A second wing for the guest house', 'growth', 450_000, 55, 36,
            'Four more rooms on the second floor, to take bookings we turn away in the high season from December to April.',
            'Reef Breeze has run in Fuvahmulah since 2019, with mostly diving guests.'));
        $this->submit('boatyard', 'zahir', $this->t->daysAgo(5, '16:00'), $this->mudarabah('Boatyard welding equipment', 'growth', 600_000, 50, 60,
            'Welding sets, a plasma cutter and a slipway winch, so we can build and repair aluminium boats as well as fibreglass ones.',
            'Thinadhoo Marine Works has built and repaired fishing and passenger boats in Thinadhoo since 2011.'));
        $this->submit('classroom', 'leena', $this->t->daysAgo(4, '14:35'), $this->conventional('Second tutoring centre', 'growth', 190_000, 10.0, 36,
            'Rent, desks, whiteboards and air conditioning for a second centre in Hulhumalé, where a third of our students now live.',
            'Bright Minds Tutoring has taught maths and English to secondary students in Villimalé since 2021.'));
        $this->submit('franchise', 'nuha', $this->t->daysAgo(1, '15:45'), $this->murabahah('Second franchise coffee shop', 'growth', 340_000, 32_300, 48, 'Coffee machines, counter and shop fittings',
            'A second Atoll Roast shop at the Hulhumalé ferry terminal. The franchise provides the recipes, training and supplier prices.',
            'Atoll Roast Coffee opened its first franchise shop in Hulhumalé in 2024.'));
    }

    /**
     * Requests rejected, and a campaign suspended after approval.
     */
    private function decided(): void
    {
        $this->submit('marine', 'saaid', $this->t->daysAgo(34, '20:20'), $this->murabahah('Marine engineering course', 'education', 30_000, 2_100, 24, 'Course fees and tools',
            'A one-year marine engineering course in Malé, with the tools it asks students to bring.', null));
        $this->decide('marine', 'reject', $this->t->daysAgo(32, '11:15'), 'The course in the request isn’t on the college’s published list for next year. Send a letter of offer from the college with a new request.');

        $this->submit('suv', 'nadha', $this->t->daysAgo(45, '22:10'), $this->conventional('Family car', 'personal', 120_000, 9.5, 60,
            'A five-seat car for the family, for school runs and getting to work in Hulhumalé.', null));
        $this->decide('suv', 'reject', $this->t->daysAgo(42, '10:20'), 'The dealer’s quote has expired and the new price isn’t known, so the amount can’t be checked. Apply again with a quote that is still valid.');

        $this->submit('boat', 'zoona', $this->t->daysAgo(64, '20:50'), $this->mudarabah('Speedboat for airport transfers', 'growth', 540_000, 60, 60,
            'A twelve-seat speedboat to bring guests from the Fuvahmulah airport and run snorkelling trips, instead of hiring boats by the trip.',
            'Reef Breeze has run in Fuvahmulah since 2019, with mostly diving guests.'));
        $this->decide('boat', 'reject', $this->t->daysAgo(61, '10:05'), 'The quote is for a twelve-seat boat, but the guest house has eight rooms and most guests arrive by the public ferry. A smaller boat, or a shared transfer with other guest houses, would be easier to support.');

        $this->submit('events', 'inaan', $this->t->daysAgo(8, '16:45'), $this->mudarabah('Sound and lighting equipment for events', 'growth', 260_000, 60, 36,
            'A sound system, stage lighting and a generator for weddings and resort events, so we stop renting equipment from Malé for every booking.',
            'Island Events and Sound runs weddings and corporate events in Malé and on nearby resorts.'));
        $this->decide('events', 'approve', $this->t->daysAgo(5, '12:00'));
        $this->decide('events', 'suspend', $this->t->daysAgo(2, '15:30'), 'The supplier’s quote for the sound system could not be confirmed with the supplier. The campaign is paused until a new quote is checked.');
    }

    // ------------------------------------------------------------------------------------------
    // The building blocks. Each queues events on the Timeline; nothing runs until Timeline::run.
    // ------------------------------------------------------------------------------------------

    /**
     * Submitted 18 days before $fundedAt, approved 3 days later, pledged by $named and the crowd,
     * and funded (so paid out) by the last pledge at $fundedAt. Then the borrower spends the
     * money on the asset, and the schedule is repaid ($repay) or reported on ($reports).
     *
     * @param  array<string, int>  $named  investor key => MVR
     * @param  array{late?: array<int, int>, unpaidFrom?: int, payoffAfter?: int, payoffAt?: Carbon}  $repay
     * @param  list<array<int|string, mixed>>|null  $reports
     */
    private function funded(string $key, string $who, Carbon $fundedAt, array $data, array $named, array $repay = [], ?array $reports = null): void
    {
        $approvedAt = $fundedAt->copy()->subDays(15)->setTime(5, 30); // 10:30 in Malé
        $this->submit($key, $who, $fundedAt->copy()->subDays(18)->setTime(14, 20), $data);
        $this->decide($key, 'approve', $approvedAt);
        $this->pledges($key, $approvedAt->copy()->addDay(), $fundedAt, [...$this->named($named), ...$this->crowd($data['amount_requested'] - array_sum($named), $data['amount_requested'])]);

        $this->t->at($fundedAt->copy()->addSecond(), "paid out {$key}", function () use ($key) {
            if ($this->campaign($key)->status !== Campaign::STATUS_REPAYING) {
                throw new RuntimeException("\"{$key}\" was not paid out by its last pledge.");
            }
        });
        // The borrower spends the money on what it was raised for.
        $this->t->at($fundedAt->copy()->addDay(), "spent {$key}", fn () => app(WalletLedger::class)->withdraw($this->cast->get($who), (int) $data['amount_requested'] * 100));

        $this->t->at($fundedAt->copy()->addDay()->addSecond(), "plan {$key}", $reports === null
            ? fn () => $this->planRepayments($key, $who, $repay)
            : fn () => $this->planReports($key, $who, $reports));
    }

    /**
     * Submitted, approved, part-pledged, then settled at its deadline: every pledge refunded.
     *
     * @param  array<string, int>  $named
     */
    private function missed(string $key, string $who, int $submittedDaysAgo, array $data, array $named, int $crowd): void
    {
        $approvedAt = $this->t->daysAgo($submittedDaysAgo - 3, '10:30');
        $deadline = Campaign::fundingDeadlineFrom($approvedAt);
        $this->submit($key, $who, $this->t->daysAgo($submittedDaysAgo, '15:40'), $data);
        $this->decide($key, 'approve', $approvedAt);
        $this->pledges($key, $approvedAt->copy()->addDay(), $deadline->copy()->subDays(6), [...$this->named($named), ...$this->crowd($crowd, $data['amount_requested'])]);
        // The deadline job runs every minute; this is its run just after the deadline.
        $this->t->at($deadline->copy()->addMinute(), "settle {$key}", fn () => app(SettlementService::class)->settle($this->campaign($key)->id));
    }

    /**
     * Approved $approvedDaysAgo days ago (so its deadline is 30 − that many days away) and
     * part-pledged until yesterday.
     *
     * @param  array<string, int>  $named
     */
    private function open(string $key, string $who, int $approvedDaysAgo, array $data, array $named, int $crowd, string $submittedTime = '14:10'): void
    {
        $approvedAt = $this->t->daysAgo($approvedDaysAgo, '10:30');
        $this->submit($key, $who, $this->t->daysAgo($approvedDaysAgo + 3, $submittedTime), $data);
        $this->decide($key, 'approve', $approvedAt);
        $pledges = [...$this->named($named), ...$this->crowd($crowd, $data['amount_requested'])];
        if (array_sum(array_column($pledges, 1)) >= $data['amount_requested']) {
            throw new RuntimeException("Open campaign \"{$key}\" would be fully funded.");
        }
        $this->pledges($key, $approvedAt->copy()->addHours(2), $this->t->daysAgo(1, '21:30'), $pledges);
    }

    /**
     * A request submitted through the real form rules and service, then scored by the real risk
     * model. If the score doesn't come back, the seed stops: the demo is never left unscored.
     */
    private function submit(string $key, string $who, Carbon $at, array $data): void
    {
        $this->t->at($at, "submit {$key}", function () use ($key, $who, $data) {
            $borrower = $this->cast->get($who);
            // Verified, KYC current, and a credit report generated in the last 90 days (Cast).
            Gate::forUser($borrower)->authorize('create', Campaign::class);

            // The same rules as the request form, so the demo data is data a borrower could type.
            $form = new StoreCampaignRequest;
            $form->setUserResolver(fn () => $borrower);
            Validator::make($data, $form->rules(), $form->messages())->validate();

            $campaign = app(CampaignSubmissionService::class)->submit($borrower, $data);
            $this->campaigns[$key] = $campaign;

            // The queued score ran straight after the commit (the seeder uses the sync queue).
            $score = $campaign->latestRiskScore()->firstOrFail();
            if ($score->status === RiskScore::STATUS_PENDING) {
                $score = app(RiskScorer::class)->attempt($score);
            }
            if ($score->status !== RiskScore::STATUS_SCORED) {
                throw new RuntimeException("\"{$data['title']}\" could not be scored: {$score->error_message}");
            }
        });
    }

    private function decide(string $key, string $decision, Carbon $at, ?string $reason = null): void
    {
        $this->t->at($at, "{$decision} {$key}", function () use ($key, $decision, $reason) {
            $review = app(CampaignReviewService::class);
            $admin = $this->cast->get('admin');
            match ($decision) {
                'approve' => $review->approve($this->campaign($key), $admin),
                'reject' => $review->reject($this->campaign($key), $admin, $reason),
                'suspend' => $review->suspend($this->campaign($key), $admin, $reason),
            };
        });
    }

    /**
     * Pledges spread over the days from $from to $to at different times of day, the last one at
     * exactly $to (for a funded campaign, the pledge that funds it).
     *
     * @param  list<array{0: string, 1: int}>  $pledges  [investor key, MVR]
     */
    private function pledges(string $key, Carbon $from, Carbon $to, array $pledges): void
    {
        $count = count($pledges);
        $days = max(1, (int) $from->diffInDays($to));
        foreach ($pledges as $i => [$investor, $mvr]) {
            if ($i === $count - 1) {
                $at = $to->copy();
            } else {
                $day = $from->copy()->setTimezone(Campaign::LOCAL_TIMEZONE)->addDays(intdiv($days * ($i + 1), $count))->toDateString();
                $at = $this->t->onDate($day, self::PLEDGE_TIMES[($i + $this->crowdTurn) % count(self::PLEDGE_TIMES)]);
                if ($at->lessThanOrEqualTo($from)) {
                    $at = $from->copy()->addMinutes($i + 1);
                }
                if ($at->greaterThanOrEqualTo($to)) {
                    $at = $to->copy()->subMinutes($count - $i);
                }
            }
            $this->t->at($at, "pledge {$investor} to {$key}", fn () => app(PledgeService::class)->pledge($this->cast->get($investor), $this->campaign($key), $mvr * 100));
        }
    }

    /**
     * @param  array<string, int>  $named
     * @return list<array{0: string, 1: int}>
     */
    private function named(array $named): array
    {
        return array_map(null, array_keys($named), array_values($named));
    }

    /**
     * $total MVR from the crowd, in pledges of varying size, from the crowd investors in turn.
     *
     * @return list<array{0: string, 1: int}>
     */
    private function crowd(int $total, int $amount): array
    {
        $pieces = [];
        $left = $total;
        while ($left > 0) {
            $share = self::CROWD_SHARES[$this->crowdTurn % count(self::CROWD_SHARES)];
            $size = min($left, max(500, (int) round($amount * $share / 500) * 500));
            if ($left - $size < 500) {
                $size = $left; // no tiny last pledge
            }
            $pieces[] = [self::CROWD[$this->crowdTurn % count(self::CROWD)], $size];
            $left -= $size;
            $this->crowdTurn++;
        }

        return $pieces;
    }

    /**
     * Queue each instalment that has fallen due: paid the evening before its due date, or
     * $repay['late'][n] days late; nothing from $repay['unpaidFrom'] on (overdue); or, after
     * $repay['payoffAfter'] instalments, the rest paid off at once at $repay['payoffAt'].
     * The borrower tops up exactly what each payment needs just before paying it.
     *
     * @param  array{late?: array<int, int>, unpaidFrom?: int, payoffAfter?: int, payoffAt?: Carbon}  $repay
     */
    private function planRepayments(string $key, string $who, array $repay): void
    {
        $rows = RepaymentSchedule::where('campaign_id', $this->campaign($key)->id)->orderBy('instalment_no')->get();
        foreach ($rows as $row) {
            $no = $row->instalment_no;
            if (isset($repay['unpaidFrom']) && $no >= $repay['unpaidFrom']) {
                return;
            }
            if (isset($repay['payoffAfter']) && $no > $repay['payoffAfter']) {
                $this->t->at($repay['payoffAt'], "pay off {$key}", function () use ($key, $who) {
                    $campaign = $this->campaign($key);
                    $total = RepaymentService::quote($campaign)['total'];
                    app(WalletLedger::class)->topUp($this->cast->get($who), $total);
                    app(RepaymentService::class)->payOff($this->cast->get($who), $campaign, $total);
                });

                return;
            }

            $due = $row->due_date->toDateString();
            $late = $repay['late'][$no] ?? null;
            $at = $late === null
                ? $this->t->onDate($due, '19:00')->subDay()
                : $this->t->onDate($due, '11:15')->addDays($late);
            if (! $this->t->isPast($at)) {
                return; // not due yet
            }

            $this->t->at($at, "instalment {$no} of {$key}", function () use ($key, $who, $row) {
                app(WalletLedger::class)->topUp($this->cast->get($who), Money::fromDatabase($row->capital_due) + Money::fromDatabase($row->return_due));
                app(RepaymentService::class)->payNext($this->cast->get($who), $this->campaign($key), $row->id);
            });
        }
    }

    /**
     * Queue a Mudarabah's business reports, one per planned date that has passed: submitted two
     * days after the date, approved two days after that (a loss as a genuine business loss with
     * its reason), or left waiting for review ('pending'). Each returns the period's planned
     * capital, and the last one all the capital still invested. The business tops up what it
     * pays the investors just before reporting.
     *
     * @param  list<array<int|string, mixed>>  $reports  [revenue, costs, 'loss' => reason, 'pending' => true]
     */
    private function planReports(string $key, string $who, array $reports): void
    {
        $rows = RepaymentSchedule::where('campaign_id', $this->campaign($key)->id)->orderBy('instalment_no')->get()->values();
        foreach ($reports as $i => $report) {
            $row = $rows[$i];
            $submitAt = $this->t->onDate($row->due_date->toDateString(), '15:00')->addDays(2);
            $approveAt = $this->t->onDate($row->due_date->toDateString(), '11:00')->addDays(4);
            if (! $this->t->isPast($submitAt) || (empty($report['pending']) && ! $this->t->isPast($approveAt))) {
                throw new RuntimeException("Report {$row->instalment_no} of \"{$key}\" would be in the future.");
            }

            $this->t->at($submitAt, "report {$row->instalment_no} of {$key}", function () use ($key, $who, $row, $rows, $report) {
                $campaign = $this->campaign($key);
                $final = $row->instalment_no === $rows->last()->instalment_no;
                $capital = $final
                    ? array_sum(array_column(MudarabahCapital::accounts($campaign), 'outstanding'))
                    : Money::fromDatabase($row->capital_due);
                $profit = ($report[0] - $report[1]) * 100;
                $business = $this->cast->get($who);
                app(WalletLedger::class)->topUp($business, $capital + max(0, $profit));
                $document = UploadedFile::fake()->createWithContent("business-report-{$row->instalment_no}.pdf", DemoData::pdf("Business report, period {$row->instalment_no} - {$campaign->title}"));
                app(BusinessReportService::class)->submit($business, $campaign, ['revenue' => $report[0] * 100, 'costs' => $report[1] * 100, 'capital_returned' => $capital], $document);
            });

            if (empty($report['pending'])) {
                $this->t->at($approveAt, "approve report {$row->instalment_no} of {$key}", function () use ($key, $report) {
                    $submitted = BusinessReport::where('campaign_id', $this->campaign($key)->id)->where('status', BusinessReport::STATUS_SUBMITTED)->sole();
                    $loss = $report['loss'] ?? null;
                    app(BusinessReportService::class)->approve($this->cast->get('admin'), $submitted, $loss === null ? null : BusinessReport::CAUSE_BUSINESS, $loss);
                });
            }
        }
    }

    // ------------------------------------------------------------------------------------------
    // Request data, in the request form's own field names.
    // ------------------------------------------------------------------------------------------

    private function base(string $title, string $purpose, int $amount, int $tenure, string $description, ?string $background): array
    {
        return [
            'title' => $title, 'purpose' => $purpose, 'description' => $description, 'business_background' => $background,
            'amount_requested' => $amount, 'tenure_months' => $tenure,
        ];
    }

    private function murabahah(string $title, string $purpose, int $amount, int $markup, int $tenure, string $asset, string $description, ?string $background): array
    {
        return [...$this->base($title, $purpose, $amount, $tenure, $description, $background), 'contract_type' => Campaign::CONTRACT_MURABAHAH, 'markup_amount' => $markup, 'asset_description' => $asset];
    }

    private function mudarabah(string $title, string $purpose, int $amount, int $share, int $tenure, string $description, ?string $background): array
    {
        return [...$this->base($title, $purpose, $amount, $tenure, $description, $background), 'contract_type' => Campaign::CONTRACT_MUDARABAH, 'investor_profit_share_percent' => $share];
    }

    private function conventional(string $title, string $purpose, int $amount, float $rate, int $tenure, string $description, ?string $background): array
    {
        return [...$this->base($title, $purpose, $amount, $tenure, $description, $background), 'contract_type' => Campaign::CONTRACT_CONVENTIONAL, 'interest_rate_percent' => $rate];
    }
}
