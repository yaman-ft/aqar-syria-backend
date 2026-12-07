<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class OrganizationInvitationMail extends Notification
{
    public function __construct(
        private readonly string $organizationName,
        #[\SensitiveParameter] private readonly string $token,
        private readonly string $mailer,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('app.spa_url'), '/').'/organization-invitations/respond#token='.$this->token;
        $name = preg_replace_callback('/[[:punct:]]/', fn (array $match): string => '\\'.$match[0], Str::squish($this->organizationName));

        return (new MailMessage)
            ->mailer($this->mailer)
            ->subject('Organization invitation')
            ->line('You were invited to join '.$name.' on AqarSyriaNL.')
            ->line('Sign in with the email that received this invitation. The link expires after 72 hours.')
            ->action('Respond to invitation', $url);
    }
}
