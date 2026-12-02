<?php

namespace App\Notifications;

use App\Notifications\Channels\OneSignalChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * A simple in-app alert that is also pushed to the user's phone.
 */
class GeneralNotification extends Notification
{
    use Queueable;

    /** @param array<string, scalar|null> $data extra values the mobile app uses to open the right screen */
    public function __construct(
        public string $title,
        public string $message,
        public string $type = 'general',
        public array $data = [],
        public string $icon = 'bell',
        public ?string $url = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', OneSignalChannel::class];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return array_filter([
            'title' => $this->title,
            'message' => $this->message,
            'type' => $this->type,
            'icon' => $this->icon,
            'url' => $this->url,
            ...$this->data,
        ], fn (mixed $value): bool => $value !== null);
    }
}
