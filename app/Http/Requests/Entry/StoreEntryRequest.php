<?php

declare(strict_types=1);

namespace App\Http\Requests\Entry;

use App\Models\Campaign;
use App\Models\Platform;
use App\Support\DirectUpload;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('creator') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $campaign = $this->route('campaign');
        $isDraft = $this->boolean('save_draft');

        // An entry may only use platforms the product currently runs on and,
        // when the campaign names any, the ones the campaign asks for.
        $availablePlatformIds = Platform::available()->pluck('id')->all();
        $campaignPlatformIds = $campaign instanceof Campaign
            ? $campaign->platforms()->pluck('platforms.id')->all()
            : [];
        $allowedPlatformIds = $campaignPlatformIds === []
            ? $availablePlatformIds
            : array_values(array_intersect($campaignPlatformIds, $availablePlatformIds));
        $allowedContentTypeIds = $campaign instanceof Campaign
            ? $campaign->contentTypes()->pluck('content_types.id')->all()
            : [];

        $rules = [
            'save_draft' => ['nullable', 'boolean'],
            'requirements_acknowledged' => [$isDraft ? 'nullable' : 'required', 'boolean'],
            // Direct bucket upload: the browser has already PUT the file and
            // hands back the signed reference issued by VideoUploadUrlController.
            'video_path' => ['nullable', 'string', 'max:255'],
            'video_signature' => ['nullable', 'string', 'required_with:video_path'],
            // Multipart fallback for hosts with no bucket attached.
            'video' => ['nullable', 'file', 'mimes:mp4,mov,avi,webm', 'max:'.DirectUpload::FALLBACK_MAX_KILOBYTES],
            'video_duration_sec' => ['nullable', 'integer', 'min:1'],
            'caption' => ['nullable', 'string', 'max:5000'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:100'],
            'content_type_id' => [
                'nullable', 'string', 'exists:content_types,id',
                ...($allowedContentTypeIds !== [] ? [Rule::in($allowedContentTypeIds)] : []),
            ],
            'platform_ids' => [
                $isDraft ? 'nullable' : 'required', 'array', 'min:1',
                function (string $attribute, mixed $value, Closure $fail) use ($allowedPlatformIds): void {
                    $outside = collect(is_array($value) ? $value : [])
                        ->reject(fn (mixed $id): bool => in_array($id, $allowedPlatformIds, true));

                    if ($outside->isNotEmpty()) {
                        $fail('Choose only platforms this campaign accepts.');
                    }
                },
            ],
            'platform_ids.*' => ['string', 'exists:platforms,id'],
        ];

        // Campaigns with ad usage rights need the creator's explicit consent
        // to hand video ownership to the brand once the deal completes.
        $rules['usage_rights_accepted'] = $campaign?->ad_usage_rights && ! $isDraft
            ? ['accepted']
            : ['nullable', 'boolean'];

        if ($campaign && $campaign->type === 'pitch') {
            // The bid must sit inside the brand's range, as applications do.
            $bidRules = [$isDraft ? 'nullable' : 'required', 'numeric', 'min:1'];
            $terms = $campaign->pitchDetails;

            if ($terms?->min_bid !== null) {
                $bidRules[] = 'gte:'.$terms->min_bid;
            }

            if ($terms?->max_bid !== null) {
                $bidRules[] = 'lte:'.$terms->max_bid;
            }

            // Escrow holds the budget cap, so a bid above it could never be accepted.
            $budgetCap = $terms?->budget_cap;

            if ($budgetCap !== null && (float) $budgetCap > 0) {
                $bidRules[] = function (string $attribute, mixed $value, Closure $fail) use ($budgetCap): void {
                    if (is_numeric($value) && (float) $value > (float) $budgetCap) {
                        $cap = '$'.number_format((float) $budgetCap, 2);
                        $fail("Your bid can't be more than {$cap}, the campaign's total budget.");
                    }
                };
            }

            $rules['proposed_bid'] = $bidRules;
            $rules['pitch_text'] = ['nullable', 'string', 'max:2000'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $campaign = $this->route('campaign');
        $terms = $campaign instanceof Campaign ? $campaign->pitchDetails : null;
        $minBid = '$'.number_format((float) $terms?->min_bid, 2);
        $maxBid = '$'.number_format((float) $terms?->max_bid, 2);

        return [
            'content_type_id.in' => 'Choose a content type this campaign accepts.',
            'proposed_bid.gte' => "Your bid must be at least {$minBid}, the campaign's minimum bid.",
            'proposed_bid.lte' => "Your bid can't be more than {$maxBid}, the campaign's maximum bid.",
        ];
    }
}
