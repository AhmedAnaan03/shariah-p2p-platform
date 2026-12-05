<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Support\NotificationFeed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * PB-65: the notifications bell's actions. Opening a notification marks it read and goes to the
 * page it is about; "Mark all as read" marks every unread one. Only ever the signed-in user's own:
 * a notification id that isn't theirs is not found.
 */
class NotificationController extends Controller
{
    public function open(Request $request, string $id): RedirectResponse
    {
        $user = $request->user();
        $notification = $user->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return redirect(NotificationFeed::urlFor($notification, $user));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }
}
