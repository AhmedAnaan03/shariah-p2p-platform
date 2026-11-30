<?php

namespace Database\Factories;

use App\Models\KycUpdate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KycUpdate>
 */
class KycUpdateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->borrower()->verified(),
            'kind' => KycUpdate::KIND_UPDATE,
            'status' => KycUpdate::STATUS_PENDING,
            'proposed_changes' => ['phone' => ['old' => '7771234', 'new' => '7779876']],
            'document_ids' => [],
            'submitted_at' => now(),
        ];
    }

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    public function changing(array $changes): static
    {
        return $this->state(fn () => ['proposed_changes' => $changes]);
    }

    public function rejected(string $reason = 'The new payslip does not match the income entered.'): static
    {
        return $this->state(fn () => [
            'status' => KycUpdate::STATUS_REJECTED,
            'reason' => $reason,
            'reviewed_by' => User::factory()->admin(),
            'reviewed_at' => now(),
        ]);
    }
}
