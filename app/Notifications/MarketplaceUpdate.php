<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MarketplaceUpdate extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('AqarSyriaNL account update')
            ->line('There is an update in your account.')
            ->action('Open AqarSyriaNL', rtrim(config('app.spa_url'), '/').'/notifications');
    }
}
