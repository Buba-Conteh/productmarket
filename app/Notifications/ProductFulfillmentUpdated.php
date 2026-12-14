<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ProductFulfillment;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Any step of a product shipment, sent to whichever side needs to act next.
 * Never carries the delivery address or tracking number.
 */
final class ProductFulfillmentUpdated extends Notification implements ShouldQueue
{
    use Queueable, RespectsNotificationPreferences;

    public function __construct(
        public readonly ProductFulfillment $fulfillment,
        public readonly string $event,
        public readonly bool $forBrand,
    ) {}

    /** @return string[] */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable, 'product_fulfillment');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Product update — {$this->campaignTitle()}")
            ->greeting("Hi {$notifiable->name},")
            ->line($this->message())
            ->action('View product status', url($this->url()));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'product_fulfillment',
            'event' => $this->event,
            'product_fulfillment_id' => $this->fulfillment->id,
            'campaign_id' => $this->fulfillment->campaign_id,
            'campaign_title' => $this->campaignTitle(),
            'message' => $this->message(),
            'url' => $this->url(),
        ];
    }

    private function message(): string
    {
        $product = $this->fulfillment->terms['product_name'] ?? 'the product';
        $campaign = $this->campaignTitle();
        $creator = $this->fulfillment->creator?->display_name ?? 'A creator';

        $isPurchase = $this->fulfillment->isPurchaseMethod();
        $cap = $this->fulfillment->terms['max_reimbursement_amount'] ?? null;
        $capText = $cap !== null ? ' (up to $'.number_format((float) $cap, 2).')' : '';

        return match ($this->event) {
            'requested' => "{$creator} requested {$product} for {$campaign}.",
            'address_confirmed' => "{$creator} confirmed a delivery address — {$product} is ready to ship.",
            'address_updated' => "{$creator} updated their delivery address for {$product}.",
            'received' => "{$creator} received {$product} and is now creating content.",
            'problem_reported' => "{$creator} reported a problem with {$product}.",
            'approved' => $isPurchase
                ? "You're authorized to purchase {$product}{$capText} for {$campaign}. Upload your receipt after buying."
                : "You're approved for {$product} on {$campaign}. Add your delivery address.",
            'rejected' => "Your request for {$product} on {$campaign} was not approved.",
            'shipped' => "{$product} for {$campaign} has shipped.",
            'tracking_updated' => "Tracking details for {$product} were updated.",
            'receipt_submitted' => "{$creator} submitted a purchase receipt for {$product} on {$campaign}. Review and approve the expense.",
            'expense_approved' => "Your purchase receipt for {$product} on {$campaign} was approved.",
            'expense_corrections_requested' => "The brand requested corrections on your receipt for {$product} on {$campaign}.",
            'expense_rejected' => "Your purchase receipt for {$product} on {$campaign} was rejected. Check the brand's note.",
            'reimbursement_queued' => "Your product reimbursement for {$product} on {$campaign} has been queued for payout (0% platform fee).",
            'problem_resolved' => "The brand responded to the problem you reported with {$product}.",
            'content_accepted' => "The brand accepted your content for {$campaign}.",
            'content_auto_accepted' => $this->forBrand
                ? "{$creator}'s content for {$campaign} was accepted automatically because the review window ended."
                : "Your content for {$campaign} was accepted automatically.",
            'late' => $this->lateMessage($product),
            'expired' => $this->forBrand
                ? "{$creator}'s request for {$product} expired because it wasn't reviewed in time."
                : "Your request for {$product} expired because the brand didn't review it in time.",
            'cancelled' => $this->forBrand
                ? "{$creator} cancelled the product job for {$product}."
                : "The brand cancelled the product job for {$product}.",
            'deadline_extended' => "The brand gave more time on {$product} for {$campaign}.",
            default => "There's an update on {$product} for {$campaign}.",
        };
    }

    private function lateMessage(string $product): string
    {
        $stage = match ($this->fulfillment->late_reason) {
            ProductFulfillment::LATE_SHIPPING => 'shipping deadline',
            ProductFulfillment::LATE_DELIVERY => 'expected delivery date',
            default => 'content deadline',
        };

        return "The {$stage} for {$product} has passed. The job can now be extended or cancelled.";
    }

    private function campaignTitle(): string
    {
        return $this->fulfillment->campaign?->title ?? 'your campaign';
    }

    private function url(): string
    {
        return $this->forBrand
            ? "/campaigns/{$this->fulfillment->campaign_id}/products/{$this->fulfillment->id}"
            : "/products/{$this->fulfillment->id}";
    }
}
