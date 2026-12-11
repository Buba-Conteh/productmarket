<?php

declare(strict_types=1);

namespace App\Http\Requests\Entry;

use App\Support\DirectUpload;
use Illuminate\Foundation\Http\FormRequest;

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
            'content_type_id' => ['nullable', 'string', 'exists:content_types,id'],
            'platform_ids' => [$isDraft ? 'nullable' : 'required', 'array', 'min:1'],
            'platform_ids.*' => ['string', 'exists:platforms,id'],
        ];

        // Campaigns with ad usage rights need the creator's explicit consent
        // to hand video ownership to the brand once the deal completes.
        $rules['usage_rights_accepted'] = $campaign?->ad_usage_rights && ! $isDraft
            ? ['accepted']
            : ['nullable', 'boolean'];

        if ($campaign && $campaign->type === 'pitch') {
            $rules['proposed_bid'] = [$isDraft ? 'nullable' : 'required', 'numeric', 'min:1'];
            $rules['pitch_text'] = ['nullable', 'string', 'max:2000'];
        }

        return $rules;
    }
}
