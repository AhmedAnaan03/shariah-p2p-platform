<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\KycUpdateService;
use App\Support\KycFields;
use Illuminate\Http\UploadedFile;

/**
 * Demo data for Update KYC and the periodic review (PB-62): a pending update in the admin's
 * KYC update queue, made through the real service so it looks exactly like one a user sent.
 * The review dates themselves are set on each account in DatabaseSeeder and ScreenshotSeeder.
 */
final class KycDemo
{
    /**
     * A verified user who has moved house: a new address and a new proof of address, waiting
     * for an administrator. Their old address stays in force until then.
     */
    public static function movedHouse(User $user, string $place): void
    {
        $kyc = app(KycUpdateService::class);
        $address = DemoData::address($place);
        $kyc->propose($user, KycFields::ADDRESS, $address);

        $file = UploadedFile::fake()->createWithContent('proof-of-address.pdf', DemoData::pdf("Proof of address (new) - {$user->name}"));
        $kyc->addDocument($user, $file, 'proof_of_address');
    }
}
