<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

final class RequestProductRequest extends FormRequest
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
            'note' => ['nullable', 'string', 'max:1000'],
            'variant_preference' => ['nullable', 'string', 'max:255'],
            // The creator must tick that they accept the shown terms.
            'accept_terms' => ['accepted'],
        ];
    }
}
