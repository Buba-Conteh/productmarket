<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

final class StorePurchaseClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->creatorProfile !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $fulfillment = $this->route('fulfillment');
        $hasExistingReceipt = $fulfillment?->claim?->receipt_path !== null;

        return [
            'purchase_channel' => ['required', 'string', 'max:120'],
            'is_local_purchase' => ['nullable', 'boolean'],
            'order_id' => ['nullable', 'string', 'max:120'],
            'purchased_at' => ['required', 'date', 'before_or_equal:today'],
            'currency' => ['nullable', 'string', 'in:USD,usd'],
            'product_subtotal' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'tax_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'delivery_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'tracking_carrier' => ['nullable', 'string', 'max:100'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'creator_note' => ['nullable', 'string', 'max:1000'],
            'receipt' => [
                $hasExistingReceipt ? 'nullable' : 'required',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'max:10240',
            ],
        ];
    }
}
