<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Campaign;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the brand what happens to a Ripple campaign that is ending: closed at
 * its deadline, entries still to review, and the final refund.
 *
 * About the brand's money, so it ignores notification preferences.
 */
final class RippleClosingUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public const string STAGE_CLOSED = 'closed';

    public const string STAGE_REVIEW = 'review';

    public const string STAGE_ENDED = 'ended';

    public function __construct(
        public readonly Campaign $campaign,
        public readonly string $stage,
        public readonly ?CarbonInterface $endsAt = null,
        public readonly int $pendingEntries = 0,
        public readonly string $refund = '0.00',
    ) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject())
            ->greeting("Hi {$notifiable->name},")
            ->line($this->message())
            ->action($this->stage === self::STAGE_REVIEW ? 'Review entries' : 'View campaign', url($this->url()));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'ripple_closing',
            'stage' => $this->stage,
            'campaign_id' => $this->campaign->id,
            'campaign_title' => $this->campaign->title,
            'message' => $this->message(),
            'url' => $this->url(),
        ];
    }

    private function subject(): string
    {
        $title = $this->campaign->title;

        return match ($this->stage) {
            self::STAGE_REVIEW => "Entries waiting for your review: {$title}",
            self::STAGE_ENDED => "Campaign ended: {$title}",
            default => "Campaign closed: {$title}",
        };
    }

    private function message(): string
    {
        $title = $this->campaign->title;
        $date = $this->endsAt?->toFormattedDayDateString();

        return match ($this->stage) {
            self::STAGE_REVIEW => ($this->pendingEntries === 1
                ? "1 entry for {$title} is still waiting for your review. "
                : "{$this->pendingEntries} entries for {$title} are still waiting for your review. ")
                ."The campaign ends on {$date}, and entries you have not reviewed by then are marked as not selected.",
            self::STAGE_ENDED => bccomp($this->refund, '0', 2) > 0
                ? "{$title} has ended. We refunded your unused budget of \$".number_format((float) $this->refund, 2).' to your card.'
                : "{$title} has ended. The whole budget went to creators, so there is nothing to refund.",
            default => "{$title} reached its deadline and is closed to new entries. "
                ."Creators with live posts keep earning until {$date}. After that, we refund your unused budget.",
        };
    }

    private function url(): string
    {
        return $this->stage === self::STAGE_REVIEW
            ? "/campaigns/{$this->campaign->id}/entries"
            : "/campaigns/{$this->campaign->id}";
    }
}
