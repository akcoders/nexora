<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\GeneralNotification;
use Throwable;

/**
 * Sends in-app + push alerts without letting a delivery problem break the action that triggered them.
 */
class Notifier
{
    public static function user(?User $user, GeneralNotification $notification): void
    {
        if (! $user) {
            return;
        }

        try {
            $user->notify($notification);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Alerts every active user who holds the permission, e.g. the people who approve leave.
     */
    public static function holdersOf(string $permission, GeneralNotification $notification, ?User $except = null): void
    {
        try {
            $recipients = User::permission($permission)->where('status', 'active')->limit(50)->get();
        } catch (Throwable) {
            return;
        }

        foreach ($recipients as $recipient) {
            if (! $except || ! $recipient->is($except)) {
                self::user($recipient, $notification);
            }
        }
    }
}
