<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Campaign;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CampaignClosed extends Notification implements ShouldQueue
{
    use Queueable, RespectsNotificationPreferences;

    public function __construct(
        public readonly Campaign $campaign,
    ) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable, 'campaign_closed');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $earning = $this->earningLine();

        return (new MailMessage)
            ->subject("Campaign closed — {$this->campaign->title}")
            ->greeting("Hi {$notifiable->name},")
            ->line("The campaign **{$this->campaign->title}** has been closed and is no longer accepting new entries.")
            ->when($earning !== null, fn (MailMessage $mail) => $mail->line($earning))
            ->action('View Your Entry', url('/entries'))
            ->line('Thank you for participating.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'campaign_closed',
            'campaign_id' => $this->campaign->id,
            'campaign_title' => $this->campaign->title,
            'message' => trim("The campaign \"{$this->campaign->title}\" has been closed. {$this->earningLine()}"),
            'url' => '/entries',
        ];
    }

    /** Ripple campaigns keep paying for views until their earning period ends. */
    private function earningLine(): ?string
    {
        $endsAt = $this->campaign->rippleDetails?->earning_ends_at;

        return $endsAt === null
            ? null
            : "Posts that are live keep earning until {$endsAt->toFormattedDayDateString()}.";
    }
}
