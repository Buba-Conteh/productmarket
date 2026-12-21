<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent synchronously (not queued) so the code arrives while the admin is
 * waiting for it, and so it never sits in the jobs table in plain text.
 */
final class PayoutSendCodeIssued extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly string $amount,
        public readonly string $creatorName,
        public readonly int $expiresInMinutes,
    ) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The code stays out of the subject so it can't be read from a
        // lock-screen notification.
        return (new MailMessage)
            ->subject('Confirm a payout on '.config('app.name'))
            ->greeting("Hi {$notifiable->name},")
            ->line("Enter this code to send \${$this->amount} to {$this->creatorName}:")
            ->line("# {$this->code}")
            ->line("This code expires in {$this->expiresInMinutes} minutes and works once, for this payout only.")
            ->line('If you did not ask to send this payout, do not share the code, and change your password now.');
    }
}
