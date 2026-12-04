<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendOtpNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $otp
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Projects Manager 360 verification code')
            ->greeting('Hello ' . $notifiable->name . '!')
            ->line('Thank you for registering with Projects Manager 360.')
            ->line('Your email verification code is:')
            ->line('# ' . $this->otp)
            ->line('This code expires in 5 minutes.')
            ->line('If you did not create this account, please ignore this email.')
            ->salutation('Regards, Projects Manager 360');
    }
}
