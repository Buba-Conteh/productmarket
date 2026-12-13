<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use App\Models\CampaignProductPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'method' => ['nullable', 'string', Rule::in([
                CampaignProductPolicy::METHOD_BRAND_SHIPS,
                CampaignProductPolicy::METHOD_CREATOR_PURCHASES,
            ])],
            'note' => ['nullable', 'string', 'max:1000'],
            'variant_preference' => ['nullable', 'string', 'max:255'],
            // The creator must tick that they accept the shown terms.
            'accept_terms' => ['accepted'],
        ];
    }
}
