<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

final class SaveShippingAddressRequest extends FormRequest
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
        return [
            'recipient_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'line1' => ['required', 'string', 'max:200'],
            'line2' => ['nullable', 'string', 'max:200'],
            'city' => ['required', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:20'],
            'country' => [
                'required',
                'string',
                'size:2',
                'alpha',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $policy = $this->route('fulfillment')?->campaign?->productPolicy;

                    if ($policy !== null && is_string($value) && ! $policy->shipsTo($value)) {
                        $fail('This product cannot be shipped to that country.');
                    }
                },
            ],
        ];
    }
}
