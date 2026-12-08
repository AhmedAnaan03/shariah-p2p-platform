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
 * Every contract in every state it can be in:
 *  - waiting for review, rejected, live (two closing within 3 days), suspended;
 *  - funded and paid out (a campaign is paid out the moment its last pledge funds it, so
 *    "funded" shows as repaying, with its funded date), repaying on time and overdue, paid off
 *    early, completed;
 *  - refunded after missing its target;
 *  - Mudarabah reports approved, waiting for review and a genuine loss that a later profit
 *    restores, and a planned date passed with no report yet.
 * There are no drafts: the request form submits straight away, so the app has no draft state.
 */
final class Story
{
    /** Investors who fill the rest of each campaign, in turn. Imran (overdue) and Zeena (Shariah-only) only pledge where named. */
    private const CROWD = ['naail', 'shirufa', 'lamya', 'raufa', 'hassan', 'azim', 'sana'];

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
        $this->history();
        $this->notFunded();
        $this->live();
        $this->waitingAndDecided();

        // PB-62: an update waiting in the admin's KYC queue: the Shariah investor has moved house.
        $this->t->at($this->t->daysAgo(2, '19:30'), 'KYC update', fn () => KycDemo::movedHouse($this->cast->get('zeena'), 'hulhumale'));
    }

    /**
     * PB-65: once the story has played, borrowers who don't invest have Shariah mode on when their
     * most recent request is a Murabahah or Mudarabah, as if they had turned it on with the toggle
     * before applying (the same starting point the migration gave existing accounts).
     */
    public static function borrowerModes(): void
    {
        User::whereNull('investing_enabled_at')->whereHas('campaigns')->get()->each(function (User $user) {
            $latest = $user->campaigns()->latest('id')->value('contract_type');
            $user->forceFill(['shariah_mode' => Campaign::isShariahContract($latest)])->save();
        });
    }

    /**
     * Investors top up the day after joining; the presenter's investor tops up again later.
     */
    private function wallets(): void
    {
        $amounts = ['ibrahim' => 150_000, 'zeena' => 80_000];
        foreach (Cast::investorKeys() as $key) {
            $mvr = $amounts[$key] ?? 400_000;
            $this->t->at($this->t->daysAgo(Cast::joinedDaysAgo($key) - 1, '19:00'), "top up {$key}", fn () => app(WalletLedger::class)->topUp($this->cast->get($key), $mvr * 100));
        }
        $this->t->at($this->t->daysAgo(100, '18:30'), 'top up ibrahim again', fn () => app(WalletLedger::class)->topUp($this->cast->get('ibrahim'), 50_000_00));

        // ACCOUNTS-2: a borrower who also invests tops up the day after starting to invest.
        foreach (Cast::twoSided() as $key => $since) {
            $this->t->at($this->t->daysAgo($since - 1, '19:15'), "top up {$key} to invest", fn () => app(WalletLedger::class)->topUp($this->cast->get($key), 10_000_00));
        }
    }

    /**
     * PB-32: two rule changes after version 1, so requests show different versions and the
     * history page has entries. Version 2 prohibits "Other services" for six weeks; version 3
     * allows it again.
     */
    private function shariahRules(): void
    {
        $this->t->at($this->t->daysAgo(40, '14:00'), 'Shariah rules v2', function () {
            $current = ShariahRuleVersion::current();
            app(ShariahRules::class)->update($this->cast->get('admin'), [...$current->prohibited_sectors, 'other_services'], $current->allowed_contracts,
                'Other services prohibited for Murabahah and Mudarabah while the screening list for service businesses is reviewed.');
        });
        $this->t->at($this->t->daysAgo(14, '10:30'), 'Shariah rules v3', function () {
            $current = ShariahRuleVersion::current();
            app(ShariahRules::class)->update($this->cast->get('admin'), array_values(array_diff($current->prohibited_sectors, ['other_services'])), $current->allowed_contracts,
                'Other services allowed again: the screening review is finished, and the administrator checks each service business’s activities at review.');
        });
    }

    /**
     * Campaigns funded and paid out months ago: repaying, overdue, paid off early, completed.
     */
    private function history(): void
    {
        // Murabahah, eight instalments paid, the fifth four days late. ACCOUNTS-2: Ahmed Shiyam, a
        // borrower who also invests, pledges here, so his one wallet holds his pledge, the
        // distributions it pays and his own financing's payments.
        $this->funded('slicer', 'nuha', $this->t->monthsAgo(8, 10, '15:20'), $this->murabahah(
            'Bread slicer and display fridge', 'growth', 30_000, 2_400, 12, 'Commercial bread slicer and a two-door display fridge',
            'A bread slicer and a display fridge for the shop front, so sliced loaves and cakes can be sold chilled all day. The supplier in Malé quoted MVR 30,000 delivered and installed.',
            'Hulhumalé Bakes has baked bread and short eats in Hulhumalé since 2016 and supplies four cafes in Phase 1.',
        ), ['ibrahim' => 4_000, 'shiyam' => 2_000], repay: ['late' => [5 => 4]]);

        // Conventional, six months, all paid: completed.
        $this->funded('pos', 'shareef', $this->t->monthsAgo(7, 15, '11:05'), $this->conventional(
            'Point-of-sale system for three shops', 'growth', 25_000, 8.5, 6,
            'Barcode scanners, receipt printers and a shared stock system for our three shops in Kulhudhuffushi, so stock is counted once and reordered on time.',
            'Atoll Mart runs three grocery and hardware shops in Kulhudhuffushi and has traded since 2015.',
        ), ['ibrahim' => 5_000, 'imran' => 5_000]);

        // Murabahah paid off early, after five instalments.
        $this->funded('pharmacy', 'raniya', $this->t->monthsAgo(7, 2, '10:45'), $this->murabahah(
            'Pharmacy refrigerator and shelving', 'growth', 50_000, 4_000, 24, 'Medical-grade refrigerator and pharmacy shelving',
            'A medical-grade refrigerator for vaccines and insulin, and new shelving for the dispensary, so we can stock what the island clinic prescribes instead of ordering from Malé.',
            'Thinadhoo Family Pharmacy has served Thinadhoo since 2017 and is the only pharmacy open late on the island.',
        ), ['ibrahim' => 5_000, 'zeena' => 5_000], repay: ['payoffAfter' => 5, 'payoffAt' => $this->t->monthsAgo(1, 20, '16:30')]);

        // Mudarabah, six periods all in profit: capital settled.
        $this->funded('kayak', 'fayaz', $this->t->monthsAgo(8, 5, '13:30'), $this->mudarabah(
            'Kayaks and snorkel gear for guest house visitors', 'growth', 36_000, 60, 6,
            'Twelve sit-on-top kayaks and snorkel sets to rent to visitors staying at Maafushi guest houses. Rentals are booked through four guest houses that already send us their guests.',
            'Maafushi Kayak and Snorkel Hire has rented boards and gear on Maafushi’s bikini beach since 2020.',
        ), ['zeena' => 6_000, 'ibrahim' => 4_000], reports: [
            [14_500, 11_200], [16_800, 12_100], [12_400, 10_900], [9_800, 8_700], [13_600, 10_400], [15_200, 11_300],
        ]);

        // Mudarabah: profit, a genuine loss, a profit that restores it, and a report waiting.
        $this->funded('truck', 'shiyam', $this->t->monthsAgo(4, 20, '12:40'), $this->mudarabah(
            'Food truck for Malé evenings', 'growth', 30_000, 60, 6,
            'A second-hand food truck, fitted out to sell grilled fish wraps and fresh juice by the Artificial Beach in the evenings. The truck is bought; the money pays for the kitchen fit-out and the first month of stock.',
            null,
        ), ['ibrahim' => 10_000, 'zeena' => 5_000, 'imran' => 5_000], reports: [
            [9_800, 7_600],
            [3_200, 3_800, 'loss' => 'Two weeks of closures for road works on Boduthakurufaanu Magu: a genuine business loss, not negligence.'],
            [9_400, 6_900],
            [8_900, 6_600, 'pending' => true],
        ]);

        // Murabahah, the fourth instalment unpaid: overdue.
        $this->funded('pickup', 'nihad', $this->t->monthsAgo(4, 4, '10:10'), $this->murabahah(
            'Delivery pickup truck', 'growth', 240_000, 26_400, 48, 'Two-tonne pickup truck',
            'A two-tonne pickup to deliver building materials from the Malé harbour to sites in Hulhumalé, so we no longer hire a truck for every job.',
            'Island Movers has delivered goods around Malé and Hulhumalé since 2017 with two vans.',
        ), ['ibrahim' => 15_000], repay: ['unpaidFrom' => 4]);

        // Conventional, the third instalment unpaid: overdue for longer.
        $this->funded('coldroom', 'naseer', $this->t->monthsAgo(3, 18, '14:55'), $this->conventional(
            'Cold room for the fish market', 'growth', 85_000, 8.0, 24,
            'A walk-in cold room at the Hithadhoo fish market, so the day’s catch can be kept overnight and sold to resorts the next morning instead of at the closing price.',
            'Addu Fresh Catch buys from six local boats and sells to guest houses and two resorts in Addu.',
        ), ['ibrahim' => 10_000, 'imran' => 10_000], repay: ['unpaidFrom' => 3]);

        // Conventional, from a sector the Shariah rules prohibit, repaying on time.
        $this->funded('office', 'waheed', $this->t->monthsAgo(3, 8, '11:25'), $this->conventional(
            'Office fit-out for the insurance brokerage', 'growth', 60_000, 9.0, 24,
            'Partitions, furniture and a meeting room for our new office in Malé, so clients can meet us in person instead of over the phone.',
            'Atoll Cover Brokers arranges vehicle, marine and property insurance for families and small businesses.',
        ), []);

        // Murabahah for a personal purpose, a strong profile: repaying on time.
        $this->funded('furniture', 'saaid', $this->t->monthsAgo(2, 15, '20:15'), $this->murabahah(
            'Furniture for a new flat in Villimalé', 'personal', 18_000, 1_350, 36, 'Bedroom and living room furniture set',
            'A bed, wardrobe, sofa and dining table for the flat my family moved into this year, bought from a furniture shop in Malé and repaid from my salary.',
            null,
        ), ['ibrahim' => 5_000]);

        // Murabahah repaying on time (the presenter's SME).
        $this->funded('laundry', 'zoona', $this->t->monthsAgo(2, 25, '09:50'), $this->murabahah(
            'Laundry machines for the guest house', 'growth', 20_000, 1_600, 12, 'Two commercial washing machines and a dryer',
            'Two commercial washing machines and a dryer, so we wash our own sheets and towels instead of sending them to Malé on the ferry.',
            'Reef Breeze has run in Fuvahmulah since 2018, with mostly diving guests.',
        ), ['ibrahim' => 5_000, 'zeena' => 3_000]);

        // Mudarabah whose first planned date has passed without a report.
        $this->funded('kiosk', 'shiyam', $this->t->monthsAgo(1, 9, '17:35'), $this->mudarabah(
            'Juice kiosk at the ferry terminal', 'growth', 48_000, 55, 12,
            'A juice and coffee kiosk at the Hulhumalé ferry terminal, open from the first ferry to the last. The terminal has agreed a two-year space licence.',
            null,
        ), ['zeena' => 6_000], reports: []);
    }

    /**
     * Two campaigns that missed their target: every pledge was refunded at the deadline.
     */
    private function notFunded(): void
    {
        $this->missed('coconut', 'arif', 52, $this->mudarabah(
            'Coconut oil press', 'growth', 60_000, 55, 18,
            'A cold press and bottling line for virgin coconut oil from Kaashidhoo’s own palms, to sell to resort spas and shops in Malé.',
            'Kaashidhoo Coconut Co. has bought coconuts from island farmers and sold them in Malé since 2023.',
        ), ['ibrahim' => 5_000], crowd: 17_000);

        $this->missed('engine', 'abdulla', 44, $this->conventional(
            'Dhoni engine overhaul', 'growth', 70_000, 10.0, 24,
            'A full overhaul of the engine of my fishing dhoni, which has lost power and burns too much diesel on the trips to the tuna grounds.',
            null,
        ), ['imran' => 4_000], crowd: 22_000);
    }

    /**
     * Open campaigns, approved between 2 and 28 days ago, so their deadlines fall from 2 to 28
     * days from now. The bakery's oven has only MVR 3,000 left, for a tester to fund it.
     */
    private function live(): void
    {
        $this->open('dive', 'hawwa', 27, $this->murabahah('Dive compressor and tanks', 'growth', 95_000, 7_125, 48, 'Dive compressor and 20 aluminium tanks',
            'A new dive compressor and twenty tanks, so we can fill tanks for the guest houses on Maafushi and Guraidhoo every morning instead of turning divers away.',
            'Reef Dive Supplies sells and services dive gear on Maafushi and fills tanks for three dive schools.'), ['ibrahim' => 10_000], crowd: 50_000);
        $this->open('tutor', 'leena', 28, $this->conventional('Tutoring centre classroom fit-out', 'growth', 40_000, 9.0, 12,
            'Desks, a whiteboard wall and air conditioning for a second classroom, so we can run O-level revision classes in the evenings.',
            'Bright Minds Tutoring has taught maths and English to secondary students in Villimalé since 2021.'), [], crowd: 31_000);
        $this->open('guesthouse', 'rameez', 18, $this->mudarabah('Guest house fit-out in Maafushi', 'start_up', 300_000, 60, 60,
            'Fitting out a leased four-room building as a guest house on Maafushi: beds, air conditioning, bathrooms and a booking website. The lease is signed for ten years.',
            null), [], crowd: 85_000);
        $this->open('hydro', 'faisal', 21, $this->mudarabah('Hydroponic greenhouse', 'start_up', 150_000, 55, 36,
            'A hydroponic greenhouse for lettuce, herbs and tomatoes, sold to resorts in Lhaviyani that now fly their salad greens in from abroad.',
            'Green Atoll Farms grows chillies and papaya on a leased plot in Naifaru.'), ['ibrahim' => 5_000, 'zeena' => 4_000], crowd: 55_000);
        $this->open('ultrasound', 'rishfa', 19, $this->murabahah('Clinic ultrasound machine', 'growth', 160_000, 12_000, 36, 'Portable ultrasound machine with two probes',
            'A portable ultrasound machine, so expecting mothers in Addu can have their scans at our clinic instead of travelling to the regional hospital.',
            'Care Plus Clinic is a family practice in Hithadhoo with two doctors and a nurse.'), ['zeena' => 8_000], crowd: 90_000);
        $this->open('boatyard', 'zahir', 13, $this->mudarabah('Boatyard welding equipment', 'growth', 600_000, 50, 60,
            'Welding sets, a plasma cutter and a slipway winch, so we can build and repair aluminium boats as well as fibreglass ones.',
            'Thinadhoo Marine Works has built and repaired fishing and passenger boats in Thinadhoo since 2011.'), [], crowd: 140_000);
        // PB-32: a business in a prohibited sector can still raise conventional financing.
        $this->open('cellarvan', 'cellar', 11, $this->conventional('Refrigerated delivery van', 'growth', 75_000, 9.5, 36,
            'A refrigerated van to deliver to resort supply boats at the Malé harbour, replacing the hired van we use now.',
            'Resort Cellar Supplies imports and delivers beverages to resorts under licence.'), [], crowd: 18_000, submittedTime: '15:00');
        $this->open('masters', 'imad', 10, $this->murabahah('Laptop and course fees for a master’s degree', 'education', 15_000, 1_200, 36, 'Laptop and the first semester’s course fees',
            'The first semester of a part-time master’s in public health at a college in Malé, with the laptop it needs, paid back from my salary at the health centre.',
            null), ['ibrahim' => 2_000], crowd: 6_000);
        $this->open('oven', 'nuha', 8, $this->murabahah('Bakery deck oven and mixer', 'growth', 45_000, 3_600, 12, 'Deck oven and spiral mixer',
            'A three-deck oven and a spiral mixer, so we can bake for a fifth cafe and the school canteen without starting at three in the morning.',
            'Hulhumalé Bakes supplies bread to four cafes and has repaid an earlier Amanah P2P campaign on schedule.'), [], crowd: 42_000);
        $this->open('appliances', 'nadha', 6, $this->murabahah('Household appliances for a new flat', 'personal', 20_000, 1_500, 36, 'Fridge, washing machine and cooker',
            'A fridge, a washing machine and a cooker for the flat we have just moved into in Hulhumalé, bought from the appliance shop in Phase 2.',
            null), ['zeena' => 2_000], crowd: 6_000);
        $this->open('hood', 'nizar', 5, $this->murabahah('Commercial kitchen extractor hood', 'growth', 40_000, 3_000, 36, 'Stainless steel extractor hood and fan',
            'A stainless steel extractor hood and fan for the kitchen, which the city council inspection asked us to upgrade before we add a second cooking line.',
            'Maldives Spice Kitchen is a restaurant and catering business in Hulhumalé that has traded since 2016.'), ['ibrahim' => 3_000], crowd: 12_000);
        $this->open('solar', 'shifa', 4, $this->conventional('Solar panels for the guest house', 'growth', 220_000, 7.5, 36,
            'Solar panels and batteries for our twelve-room inn, to cut the diesel bill for the island’s power by about a third.',
            'Sunset View Inn has welcomed guests in Eydhafushi since 2017.'), ['ibrahim' => 5_000], crowd: 25_000);
        $this->open('diploma', 'shaufa', 2, $this->conventional('Diploma course fees', 'education', 30_000, 10.5, 36,
            'Course fees for a two-year diploma in early childhood education, paid to the college each semester while I keep working as a teaching assistant.',
            null), [], crowd: 3_000);
    }

    /**
     * Requests waiting for review, rejected, and a campaign suspended after approval.
     */
    private function waitingAndDecided(): void
    {
        $this->submit('wing', 'zoona', $this->t->daysAgo(3, '21:10'), $this->mudarabah('A second wing for the guest house', 'growth', 450_000, 55, 36,
            'Four more rooms on the second floor, to take bookings we turn away in the high season from December to April.',
            'Reef Breeze has run in Fuvahmulah since 2018, with mostly diving guests.'));
        $this->submit('course', 'shiyam', $this->t->daysAgo(10, '20:40'), $this->murabahah('Laptop and course fees for an accounting diploma', 'education', 36_000, 2_880, 24, 'Laptop and the first year of course fees',
            'A part-time accounting diploma at a college in Malé, with the laptop it needs, paid back from my salary.', null), creditReport: 'overdue');
        $this->submit('repairs', 'zaha', $this->t->daysAgo(1, '19:25'), $this->murabahah('Roof and kitchen repairs after the monsoon', 'personal', 15_000, 1_100, 36, 'Roofing sheets, timber and kitchen cabinets',
            'New roofing sheets and kitchen cabinets after the south-west monsoon flooded our kitchen, bought from a hardware shop in Naifaru.', null), creditReport: 'name-mismatch');
        $this->submit('produce', 'shazna', $this->t->daysAgo(2, '13:15'), $this->murabahah('Delivery tricycles and crates', 'growth', 120_000, 14_400, 48, 'Three electric cargo tricycles and 200 crates',
            'Three electric cargo tricycles and crates to deliver vegetables from Fuvahmulah farms to shops and cafes each morning.',
            'Fuvahmulah Fresh Produce started last year, buying from farmers and selling at the market.'), creditReport: 'undeclared-debt');

        $this->submit('dhoni', 'naseer', $this->t->daysAgo(26, '18:05'), $this->conventional('Second fishing dhoni', 'start_up', 400_000, 11.0, 60,
            'A second fishing dhoni with crew quarters, so we can fish the outer reefs and supply the resorts every day of the week.',
            'Addu Fresh Catch buys from six local boats and sells to guest houses and two resorts in Addu.'));
        $this->decide('dhoni', 'reject', $this->t->daysAgo(24, '11:40'), 'The MMA credit report shows two late payments in the last two years that the verified financial profile doesn’t list. Update your details in Update KYC, then apply again.');

        $this->submit('boat', 'zoona', $this->t->daysAgo(64, '20:50'), $this->mudarabah('Speedboat for airport transfers', 'growth', 380_000, 60, 60,
            'A twelve-seat speedboat to bring guests from the Fuvahmulah airport and run snorkelling trips, instead of hiring boats by the trip.',
            'Reef Breeze has run in Fuvahmulah since 2018, with mostly diving guests.'));
        $this->decide('boat', 'reject', $this->t->daysAgo(61, '10:05'), 'The quote is for a twelve-seat boat, but the guest house has eight rooms and most guests arrive by the public ferry. A smaller boat, or a shared transfer with other guest houses, would be easier to support.');

        $this->submit('car', 'riza', $this->t->daysAgo(12, '22:10'), $this->murabahah('Family car', 'personal', 180_000, 21_600, 60, 'Five-seat family car',
            'A five-seat car for the family, for school runs and getting to work in Hithadhoo.', null));
        $this->decide('car', 'reject', $this->t->daysAgo(9, '10:20'), 'The monthly payment would take more than half of the declared income after existing repayments. A smaller amount or a used car may be possible.');

        $this->submit('events', 'inaan', $this->t->daysAgo(8, '16:45'), $this->mudarabah('Sound and lighting equipment for events', 'growth', 90_000, 60, 24,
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
    private function submit(string $key, string $who, Carbon $at, array $data, string $creditReport = 'clean'): void
    {
        $this->t->at($at, "submit {$key}", function () use ($key, $who, $data, $creditReport) {
            $borrower = $this->cast->get($who)->fresh();
            // PB-69: a request uses the credit report on the profile, generated in the last 90
            // days; a borrower whose report is older gives a new one first, as a real one would.
            // A variant gives the request a report whose checks need manual review. Overdue goes to
            // a borrower who declares repayments: one who declares none has no facility to be
            // overdue on, so the variant's added facility would also fail Declared commitments.
            DemoData::freshCreditReport($borrower, $creditReport);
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
            $this->t->at($at, "pledge {$investor} to {$key}", fn () => app(PledgeService::class)->pledge($this->cast->get($investor)->fresh(), $this->campaign($key), $mvr * 100));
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
