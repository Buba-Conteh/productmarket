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
 * The contest has ended and the brand must pick a winner. Sent as reminders,
 * when the brand account locks, and when the prize is split automatically.
 *
 * Account-critical, so it ignores notification preferences.
 */
final class WinnerSelectionReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public const STAGE_REMINDER = 'reminder';

    public const STAGE_LOCKED = 'locked';

    public const STAGE_SPLIT = 'split';

    /** Sent to admins when a brand's account locks. */
    public const STAGE_ADMIN_LOCKED = 'admin_locked';

    public function __construct(
        public readonly Campaign $campaign,
        public readonly string $stage,
        public readonly ?CarbonInterface $nextDeadline = null,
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
            ->action($this->stage === self::STAGE_SPLIT ? 'View campaign' : 'Choose a winner', url($this->url()));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'winner_selection',
            'stage' => $this->stage,
            'campaign_id' => $this->campaign->id,
            'campaign_title' => $this->campaign->title,
            'message' => $this->message(),
            'url' => $this->url(),
        ];
    }

    private function subject(): string
    {
        return match ($this->stage) {
            self::STAGE_LOCKED => "Action required: pick a winner for {$this->campaign->title}",
            self::STAGE_SPLIT => "Prize shared for {$this->campaign->title}",
            self::STAGE_ADMIN_LOCKED => "Brand locked — no winner for {$this->campaign->title}",
            default => "Pick a winner for {$this->campaign->title}",
        };
    }

    private function message(): string
    {
        $title = $this->campaign->title;
        $date = $this->nextDeadline?->toFormattedDayDateString();

        return match ($this->stage) {
            self::STAGE_LOCKED => "Your account is restricted until you pick a winner for {$title}. "
                ."If no winner is chosen by {$date}, the prize will be split between all eligible entries.",
            self::STAGE_SPLIT => "No winner was chosen for {$title}, so the prize was split between all eligible entries. Your account restrictions are lifted.",
            self::STAGE_ADMIN_LOCKED => "The brand behind {$title} has not picked a winner and their account is now restricted. "
                ."The prize will be split automatically on {$date}.",
            default => "{$title} has ended. Please pick a winner"
                .($date ? " by {$date}" : '').' to keep full access to your account.',
        };
    }

    private function url(): string
    {
        return $this->stage === self::STAGE_ADMIN_LOCKED
            ? '/admin'
            : "/campaigns/{$this->campaign->id}/entries";
    }
}
