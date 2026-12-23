<?php

declare(strict_types=1);

namespace App\Http\Requests\Campaign;

use App\Http\Requests\Campaign\Concerns\ValidatesCampaignDeadline;
use App\Http\Requests\Campaign\Concerns\ValidatesProductPolicy;
use App\Models\Platform;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCampaignRequest extends FormRequest
{
    use ValidatesCampaignDeadline, ValidatesProductPolicy;

    public function authorize(): bool
    {
        return $this->user()?->hasRole('brand') ?? false;
    }

    protected function failedValidation(Validator $validator): void
    {
        logger()->warning('Campaign validation failed', [
            'errors' => $validator->errors()->toArray(),
            'input' => $this->except(['thumbnail', 'resources']),
        ]);

        parent::failedValidation($validator);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = $this->input('type');

        $rules = [
            'type' => ['required', Rule::in(['contest', 'ripple', 'pitch'])],
            'title' => ['required', 'string', 'max:255'],
            'brief' => ['required', 'string', 'max:50000'],
            'requirements' => ['nullable', 'array'],
            'requirements.*' => ['string', 'max:500'],
            'required_hashtags' => ['nullable', 'array'],
            'required_hashtags.*' => ['string', 'max:100'],
            'target_regions' => ['nullable', 'array'],
            'target_regions.*' => ['string', 'max:5'],
            'inspiration_links' => ['nullable', 'array'],
            'inspiration_links.*' => ['url', 'max:2048'],
            'deadline' => $this->deadlineRules(),
            'max_creators' => ['nullable', 'integer', 'min:1'],
            'platform_ids' => ['required', 'array', 'min:1'],
            'platform_ids.*' => ['string', Rule::in(Platform::available()->pluck('id')->all())],
            'content_type_ids' => ['nullable', 'array'],
            'content_type_ids.*' => ['string', 'exists:content_types,id'],
            'ai_brief_used' => ['nullable', 'boolean'],
            'ad_usage_rights' => ['nullable', 'boolean'],
            'thumbnail' => ['nullable', 'image', 'max:5120'],
            'resources' => ['nullable', 'array', 'max:10'],
            'resources.*' => ['file', 'max:20480', 'mimes:jpg,jpeg,png,gif,webp,pdf,mp4,mov,zip,doc,docx,xls,xlsx,ppt,pptx'],
        ];

        // Type-specific validation
        if ($type === 'contest') {
            $rules['prize_amount'] = ['required', 'numeric', 'min:1'];
            $rules['runner_up_prize'] = ['nullable', 'numeric', 'min:0'];
        }

        if ($type === 'ripple') {
            // Every approval pays the fee from the budget held in escrow.
            $rules['initial_fee'] = ['required', 'numeric', 'min:0', 'lte:total_budget'];
            $rules['rpm_rate'] = ['required', 'numeric', 'min:0.01'];
            $rules['milestone_interval'] = ['required', 'integer', 'min:1000'];
            $rules['max_payout_per_creator'] = ['nullable', 'numeric', 'min:0'];
            $rules['total_budget'] = ['required', 'numeric', 'min:1'];
        }

        if ($type === 'pitch') {
            $rules['product_name'] = ['required', 'string', 'max:255'];
            $rules['product_description'] = ['nullable', 'string', 'max:5000'];
            $rules['product_url'] = ['nullable', 'url', 'max:2048'];
            $rules['budget_cap'] = ['nullable', 'numeric', 'min:0'];
            $rules['min_bid'] = ['nullable', 'numeric', 'min:0'];
            $rules['max_bid'] = ['nullable', 'numeric', 'min:0', 'gte:min_bid'];
        }

        return [...$rules, ...$this->productPolicyRules()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->deadlineMessages(),
            'initial_fee.lte' => "The upfront fee per creator can't be more than the total campaign budget.",
        ];
    }
}
