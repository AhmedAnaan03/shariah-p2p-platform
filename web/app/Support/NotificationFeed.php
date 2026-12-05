<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\User;
use App\Notifications\KycReviewReminder;
use App\Notifications\KycUpdateDecided;
use App\Notifications\VerificationDecided;
use Illuminate\Notifications\DatabaseNotification;

/**
 * PB-65: the notifications bell. The user's own recent in-app notifications, newest first, each
 * with its plain message (written by the notification itself, the same words as its email), when
 * it arrived, whether it is unread, and the page it is about:
 *
 *   - a campaign or request (campaign_id): the user's side of it, their own request or a campaign
 *     they funded;
 *   - a KYC reminder or decision: Update KYC;
 *   - a verification decision: the portal home.
 *
 * No new notification types: only what the existing ones store.
 */
final class NotificationFeed
{
    public const LIMIT = 10;

    /**
     * @return array{unread: int, items: list<array<string, mixed>>}
     */
    public static function for(User $user): array
    {
        $notifications = $user->notifications()->limit(self::LIMIT)->get(); // newest first (the relation orders them)

        return [
            'unread' => $user->unreadNotifications()->count(),
            'items' => $notifications->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'message' => $notification->data['message'] ?? 'You have a new notification.',
                'date' => $notification->created_at?->toIso8601String(),
                // PB-68: the recipient's own references (older notifications have none).
                'refs' => $notification->data['refs'] ?? [],
                'unread' => $notification->read_at === null,
                'url' => route('notifications.open', $notification->id, false),
            ])->values()->all(),
        ];
    }

    /** The page a notification is about, for the user who received it. */
    public static function urlFor(DatabaseNotification $notification, User $user): string
    {
        $campaignId = $notification->data['campaign_id'] ?? null;
        if ($campaignId !== null && ($campaign = Campaign::find($campaignId)) !== null) {
            return route($campaign->borrower_id === $user->id ? 'borrower.campaigns.show' : 'investor.campaigns.show', $campaign, false);
        }

        return match ($notification->type) {
            KycReviewReminder::class, KycUpdateDecided::class => $user->isAdmin() ? route($user->portalRoute(), [], false) : route($user->portalPrefix().'.kyc.show', [], false),
            VerificationDecided::class => route($user->portalRoute(), [], false),
            default => route($user->portalRoute(), [], false),
        };
    }
}
