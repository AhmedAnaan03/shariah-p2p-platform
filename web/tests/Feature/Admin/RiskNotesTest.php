<?php

namespace Tests\Feature\Admin;

use App\Exceptions\ContractRuleViolation;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\RiskNote;
use App\Models\RiskScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PB-27: an administrator's note on a campaign's risk assessment is saved with its author and
 * time, visible in the campaign review, administrators only, append-only and audit-logged.
 */
class RiskNotesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Campaign $campaign;

    private RiskScore $score;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 10:00:00');
        $this->admin = User::factory()->admin()->create(['name' => 'Aishath Admin']);
        $this->campaign = Campaign::factory()->submitted()->create();
        $this->score = RiskScore::factory()->grade('C')->for($this->campaign)->create();
    }

    private function add(mixed $body, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->from("/admin/campaigns/{$this->campaign->id}")
            ->post("/admin/campaigns/{$this->campaign->id}/risk-notes", ['body' => $body]);
    }

    public function test_tc_27_01_a_note_is_saved_with_its_author_time_and_score_and_audit_logged(): void
    {
        $this->add("Checked the bank statements: income matches.\nCredit report shows one late payment.")
            ->assertRedirect("/admin/campaigns/{$this->campaign->id}")
            ->assertSessionHas('status', 'Note added. It is visible to administrators only.');

        $note = RiskNote::sole();
        $this->assertSame(
            [$this->campaign->id, $this->score->id, $this->admin->id, "Checked the bank statements: income matches.\nCredit report shows one late payment.", '2026-12-05 10:00:00'],
            [$note->campaign_id, $note->risk_score_id, $note->author_id, $note->body, $note->created_at->toDateTimeString()],
        );
        $entry = AuditLog::where('action', 'risk_note.added')->sole();
        $this->assertSame([$this->admin->id, Campaign::class, $this->campaign->id, $note->id, 'C'], [$entry->actor_id, $entry->subject_type, $entry->subject_id, $entry->details['risk_note_id'], $entry->details['grade']]);
    }

    /**
     * [body, expected error]
     *
     * @return array<string, array{mixed, string}>
     */
    public static function invalidNotes(): array
    {
        return [
            'TC-27-02 blank' => ['', 'Write your note before adding it.'],
            'TC-27-03 spaces only' => ['     ', 'Write your note before adding it.'],
            'TC-27-04 not text' => [['a', 'b'], 'Write your note before adding it.'],
            'TC-27-05 too short' => ['ok', 'Write at least 3 characters.'],
            'TC-27-06 too long' => [str_repeat('a', 2001), 'Keep the note to 2,000 characters or fewer.'],
        ];
    }

    #[DataProvider('invalidNotes')]
    public function test_an_invalid_note_is_refused_with_a_message(mixed $body, string $message): void
    {
        $this->add($body)->assertSessionHasErrors(['body' => $message]);

        $this->assertSame(0, RiskNote::count());
        $this->assertSame(0, AuditLog::where('action', 'risk_note.added')->count());
    }

    public function test_tc_27_07_the_longest_note_and_one_before_scoring_are_accepted(): void
    {
        $this->add(str_repeat('a', 2000))->assertSessionHasNoErrors();

        $unscored = Campaign::factory()->submitted()->create();
        $this->actingAs($this->admin)->post("/admin/campaigns/{$unscored->id}/risk-notes", ['body' => 'Waiting for the score; documents look fine.'])->assertSessionHasNoErrors();

        $this->assertSame([2000, null], [mb_strlen(RiskNote::where('campaign_id', $this->campaign->id)->sole()->body), RiskNote::where('campaign_id', $unscored->id)->sole()->risk_score_id]);
    }

    public function test_tc_27_08_the_review_page_lists_notes_newest_first_with_author_time_and_grade(): void
    {
        $this->add('First look: ratios fine.');
        Carbon::setTestNow('2026-12-05 11:30:00');
        $this->add('Second look after the call.');

        $this->actingAs($this->admin)->get("/admin/campaigns/{$this->campaign->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('riskNoteUrl', route('admin.campaigns.risk-notes.store', $this->campaign))
                ->has('riskNotes', 2)
                ->where('riskNotes.0.body', 'Second look after the call.')
                ->where('riskNotes.0.author', 'Aishath Admin')
                ->where('riskNotes.0.grade', 'C')
                ->where('riskNotes.0.created_at', Carbon::parse('2026-12-05 11:30:00')->toIso8601String())
                ->where('riskNotes.1.body', 'First look: ratios fine.'));
    }

    public function test_tc_27_09_only_administrators_can_add_notes(): void
    {
        $this->post("/admin/campaigns/{$this->campaign->id}/risk-notes", ['body' => 'Guest note'])->assertRedirect('/login');
        foreach (['individual', 'sme', 'investor', 'borrower'] as $state) {
            $this->add('Trying to add a note.', User::factory()->{$state}()->verified()->create())->assertForbidden();
        }

        $this->assertSame(0, RiskNote::count());
    }

    public function test_tc_27_10_the_borrower_never_sees_the_notes(): void
    {
        $this->add('Internal: check the van quote.');

        $this->actingAs($this->campaign->borrower)->get("/borrower/campaigns/{$this->campaign->id}")
            ->assertInertia(fn (Assert $page) => $page->missing('riskNotes'));
    }

    public function test_tc_27_11_notes_are_append_only(): void
    {
        $this->add('Original note.');
        $note = RiskNote::sole();

        foreach (['update' => fn () => $note->forceFill(['body' => 'Changed'])->save(), 'delete' => fn () => $note->delete()] as $what => $attempt) {
            try {
                $attempt();
                $this->fail("{$what} refused");
            } catch (ContractRuleViolation) {
                // expected
            }
        }

        $this->assertSame('Original note.', $note->fresh()->body);
    }
}
