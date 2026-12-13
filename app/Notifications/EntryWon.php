<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Entry;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EntryWon extends Notification implements ShouldQueue
{
    use Queueable, RespectsNotificationPreferences;

    public function __construct(
        public readonly Entry $entry,
    ) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable, 'entry_won');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $campaignTitle = $this->entry->campaign->title;

        return (new MailMessage)
            ->subject("You won the contest — {$campaignTitle} 🎉")
            ->greeting("Congratulations {$notifiable->name}!")
            ->line("Your entry won the **{$campaignTitle}** contest.")
            ->line($this->prizeLine())
            ->action('View Entry', url("/entries/{$this->entry->id}"));
    }

    /**
     * The prize as booked on the winner's payout, with what they receive
     * after the platform fee; the campaign's prize if there is no payout yet.
     */
    private function prizeLine(): string
    {
        $payout = $this->entry->payouts()
            ->where('payout_type', 'contest_prize')
            ->latest()
            ->first();

        if ($payout === null) {
            $prize = $this->money($this->entry->campaign->contestDetails?->prize_amount ?? 0);

            return "Your prize of {$prize} will be transferred to your account.";
        }

        $gross = $this->money($payout->gross_amount);
        $net = $this->money($payout->net_amount);

        return "Your prize of {$gross} ({$net} after the platform fee) will be transferred to your account.";
    }

    private function money(string|float|int $amount): string
    {
        return '$'.number_format((float) $amount, 2);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'entry_won',
            'entry_id' => $this->entry->id,
            'campaign_id' => $this->entry->campaign_id,
            'campaign_title' => $this->entry->campaign->title,
            'message' => "You won the {$this->entry->campaign->title} contest! 🎉",
            'url' => "/entries/{$this->entry->id}",
        ];
    }
}
