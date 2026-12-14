<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use App\Models\ProductFulfillment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReportProblemRequest extends FormRequest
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
            'type' => ['required', Rule::in(ProductFulfillment::PROBLEM_TYPES)],
            'details' => ['required', 'string', 'max:2000'],
        ];
    }
}
