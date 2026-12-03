<?php

namespace Database\Seeders\Demo;

use App\Models\Campaign;
use Closure;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * The demo's history, played back in date order (PB-46).
 *
 * Every event (a request submitted, a pledge, an instalment paid, a report approved) is queued
 * with the moment it happened. run() then plays them earliest first, with the clock set to each
 * moment (Carbon::setTestNow), so the real services stamp every row, ledger entry and audit
 * entry with that date. Playing them in date order matters: each wallet's balance chain is
 * written in id order, so a wallet's history only reads correctly if its entries are written in
 * the order they happened.
 *
 * An event may queue later events while it runs (a payout queues the instalments of the
 * schedule it has just written). Nothing may be queued before the moment being played, or
 * after "now": the demo only has a past.
 *
 * Moments are Maldives dates counted back from Campaign::today(), at fixed times of day, so the
 * same seed always tells the same story, whichever day it runs.
 */
final class Timeline
{
    /** @var list<array{0: Carbon, 1: int, 2: string, 3: Closure}> */
    private array $events = [];

    private int $sequence = 0;

    private ?Carbon $playing = null;

    /** The real moment the seed started; nothing may happen after it. */
    private readonly Carbon $now;

    /** Today's date in the Maldives, which every moment is counted back from. */
    private readonly string $today;

    public function __construct()
    {
        $this->now = now()->copy();
        $this->today = Campaign::today();
    }

    /**
     * $days ago (Maldives date) at $time Maldives time, as a UTC moment.
     */
    public function daysAgo(int $days, string $time = '10:00'): Carbon
    {
        return Carbon::parse("{$this->today} {$time}", Campaign::LOCAL_TIMEZONE)->subDays($days)->utc();
    }

    /**
     * $months and $days ago, counted in calendar months (so schedules written a month after it
     * fall on exactly predictable dates), at $time Maldives time.
     */
    public function monthsAgo(int $months, int $days = 0, string $time = '10:00'): Carbon
    {
        return Carbon::parse("{$this->today} {$time}", Campaign::LOCAL_TIMEZONE)->subMonthsNoOverflow($months)->subDays($days)->utc();
    }

    /**
     * A Maldives date ("2026-12-14") at $time Maldives time, as a UTC moment.
     */
    public function onDate(string $date, string $time = '10:00'): Carbon
    {
        return Carbon::parse("{$date} {$time}", Campaign::LOCAL_TIMEZONE)->utc();
    }

    public function today(): string
    {
        return $this->today;
    }

    /**
     * Whether $moment has already happened (before the seed started).
     */
    public function isPast(Carbon $moment): bool
    {
        return $moment->lessThan($this->now);
    }

    /**
     * Queue $event to run at $moment.
     */
    public function at(Carbon $moment, string $label, Closure $event): void
    {
        if (! $this->isPast($moment)) {
            throw new LogicException("Demo event \"{$label}\" is in the future ({$moment->toIso8601String()}).");
        }
        if ($this->playing !== null && $moment->lessThan($this->playing)) {
            throw new LogicException("Demo event \"{$label}\" ({$moment->toIso8601String()}) is earlier than the event that queued it.");
        }

        $this->events[] = [$moment->copy(), $this->sequence++, $label, $event];
    }

    /**
     * Play every event in date order (ties in the order they were queued), then put the clock back.
     */
    public function run(): void
    {
        $previous = Carbon::getTestNow();

        try {
            while ($this->events !== []) {
                usort($this->events, fn (array $a, array $b) => [$a[0]->getTimestamp(), $a[1]] <=> [$b[0]->getTimestamp(), $b[1]]);
                [$moment, , $label, $event] = array_shift($this->events);

                $this->playing = $moment;
                Carbon::setTestNow($moment);
                try {
                    $event();
                } catch (\Throwable $e) {
                    throw new LogicException("Demo event \"{$label}\" at {$moment->toIso8601String()} failed: {$e->getMessage()}", previous: $e);
                }
            }
        } finally {
            $this->playing = null;
            Carbon::setTestNow($previous);
        }
    }
}
