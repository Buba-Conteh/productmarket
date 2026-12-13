<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CampaignApplication;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ApplicationReviewed extends Notification implements ShouldQueue
{
    use Queueable, RespectsNotificationPreferences;

    public function __construct(
        public readonly CampaignApplication $application,
    ) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable, 'application_reviewed');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $campaignTitle = $this->application->campaign->title;

        $mail = (new MailMessage)
            ->greeting("Hi {$notifiable->name},");

        if ($this->approved() && $this->includesProduct()) {
            return $mail
                ->subject("Application approved — {$campaignTitle}")
                ->line("Your application to **{$campaignTitle}** was approved and a free product is reserved for you.")
                ->action('Add Delivery Address', url($this->url()))
                ->line('Add your delivery address so the brand can ship it. You can submit your entry once it arrives.');
        }

        if ($this->approved()) {
            return $mail
                ->subject("Application approved — {$campaignTitle}")
                ->line("Your application to **{$campaignTitle}** was approved.")
                ->action('Submit Your Entry', url($this->url()))
                ->line('You can now submit your pitch entry to the brand.');
        }

        return $mail
            ->subject("Application update — {$campaignTitle}")
            ->line("Your application to **{$campaignTitle}** was not accepted this time.")
            ->action('Browse Campaigns', url('/discover'))
            ->line('Keep an eye out — new campaigns are posted regularly.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $campaignTitle = $this->application->campaign->title;

        return [
            'type' => 'application_reviewed',
            'application_id' => $this->application->id,
            'campaign_id' => $this->application->campaign_id,
            'campaign_title' => $campaignTitle,
            'status' => $this->application->status,
            'message' => match (true) {
                $this->approved() && $this->includesProduct() => "Your application to {$campaignTitle} was approved — add your delivery address to get the product",
                $this->approved() => "Your application to {$campaignTitle} was approved — you can now submit an entry",
                default => "Your application to {$campaignTitle} was not accepted",
            },
            'url' => $this->url(),
        ];
    }

    private function approved(): bool
    {
        return $this->application->status === 'approved';
    }

    /** True when approval also reserved a free product for the creator. */
    private function includesProduct(): bool
    {
        return $this->application->campaign->productPolicy()->exists();
    }

    private function url(): string
    {
        return $this->approved()
            ? "/discover/{$this->application->campaign_id}"
            : '/discover';
    }
}
