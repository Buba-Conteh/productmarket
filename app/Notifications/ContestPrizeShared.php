<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Entry;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The brand never picked a winner, so the prize was split between every
 * eligible entry — this creator received a share.
 */
final class ContestPrizeShared extends Notification implements ShouldQueue
{
    use Queueable, RespectsNotificationPreferences;

    public function __construct(
        public readonly Entry $entry,
        public readonly string $grossShare,
    ) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable, 'entry_won');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("You received a prize share — {$this->entry->campaign->title}")
            ->greeting("Hi {$notifiable->name},")
            ->line($this->message())
            ->action('View entry', url("/entries/{$this->entry->id}"));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'entry_won',
            'entry_id' => $this->entry->id,
            'campaign_id' => $this->entry->campaign_id,
            'campaign_title' => $this->entry->campaign->title,
            'message' => $this->message(),
            'url' => "/entries/{$this->entry->id}",
        ];
    }

    private function message(): string
    {
        return "The brand didn't choose a winner for {$this->entry->campaign->title}, "
            ."so the prize was shared between all eligible entries. Your share is \${$this->grossShare} before fees.";
    }
}
