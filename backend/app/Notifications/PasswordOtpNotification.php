<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordOtpNotification extends Notification
{
    use Queueable;

    public function __construct(public string $otp, public int $minutes) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your password reset code: '.$this->otp)
            ->greeting('Hello '.$notifiable->name.',')
            ->line('Use this one-time code to reset your password:')
            ->line('**'.$this->otp.'**')
            ->line('The code is valid for '.$this->minutes.' minutes and can be used once.')
            ->line('If you did not ask to reset your password, ignore this email and tell your administrator.');
    }
}
