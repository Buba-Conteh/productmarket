<?php

declare(strict_types=1);

namespace App\Http\Requests\Campaign\Concerns;

use App\Models\CampaignProductPolicy;
use Illuminate\Validation\Rule;

/**
 * Optional product offer fields shared by campaign create and update.
 * Only accepted while the product fulfillment feature flag is on.
 */
trait ValidatesProductPolicy
{
    /**
     * @return array<string, mixed>
     */
    protected function productPolicyRules(): array
    {
        if (! config('features.product_fulfillment')) {
            return [];
        }

        $enabled = filter_var($this->input('product_policy.enabled', false), FILTER_VALIDATE_BOOLEAN);
        $method = (string) $this->input('product_policy.fulfillment_method', CampaignProductPolicy::METHOD_BRAND_SHIPS);
        $requiresPurchaseCap = $enabled && in_array($method, [
            CampaignProductPolicy::METHOD_CREATOR_PURCHASES,
            CampaignProductPolicy::METHOD_EITHER,
        ], true);

        return [
            'product_policy' => ['nullable', 'array'],
            'product_policy.enabled' => ['nullable', 'boolean'],
            'product_policy.fulfillment_method' => ['nullable', 'string', Rule::in(CampaignProductPolicy::METHODS)],
            'product_policy.product_name' => ['required_if_accepted:product_policy.enabled', 'nullable', 'string', 'max:255'],
            'product_policy.product_description' => ['nullable', 'string', 'max:5000'],
            'product_policy.product_url' => ['nullable', 'url', 'max:2048'],
            'product_policy.product_value' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'product_policy.max_reimbursement_amount' => [
                $requiresPurchaseCap ? 'required' : 'nullable',
                'numeric',
                'min:1',
                'max:100000',
            ],
            'product_policy.tax_allowance_pct' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'product_policy.covers_delivery_cost' => ['nullable', 'boolean'],
            'product_policy.variant_notes' => ['nullable', 'string', 'max:500'],
            'product_policy.purchase_channels' => ['nullable', 'string', 'max:1000'],
            'product_policy.eligible_countries' => ['nullable', 'array', 'max:50'],
            'product_policy.eligible_countries.*' => ['string', 'size:2', 'alpha'],
            'product_policy.max_units' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
