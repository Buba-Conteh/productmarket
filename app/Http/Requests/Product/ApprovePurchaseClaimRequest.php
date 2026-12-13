<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

final class ApprovePurchaseClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->brandProfile !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'approved_amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'reviewer_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
