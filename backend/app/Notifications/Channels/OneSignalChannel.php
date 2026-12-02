<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\OneSignalService;
use Illuminate\Notifications\Notification;

/**
 * Sends a notification's title and message to the user's phone through OneSignal.
 *
 * The payload comes from toPush() when the notification defines it, otherwise from toArray().
 */
class OneSignalChannel
{
    public function __construct(private readonly OneSignalService $oneSignal) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User) {
            return;
        }

        $payload = method_exists($notification, 'toPush') ? $notification->toPush($notifiable) : $notification->toArray($notifiable);
        $title = (string) ($payload['title'] ?? '');
        if ($title === '') {
            return;
        }

        $data = array_filter(
            array_diff_key($payload, array_flip(['title', 'message', 'icon', 'url'])),
            fn (mixed $value): bool => is_scalar($value),
        );
        $this->oneSignal->sendToUser($notifiable, $title, (string) ($payload['message'] ?? ''), $data);
    }
}
