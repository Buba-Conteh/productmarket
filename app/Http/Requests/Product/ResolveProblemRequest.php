<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

final class ResolveProblemRequest extends FormRequest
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
            'resolution' => ['required', 'string', 'max:1000'],
            'reship' => ['nullable', 'boolean'],
            'extend_days' => ['nullable', 'integer', 'min:1', 'max:60'],
        ];
    }
}
