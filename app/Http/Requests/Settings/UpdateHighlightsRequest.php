<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Models\CreatorHighlight;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateHighlightsRequest extends FormRequest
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
            'highlights' => ['present', 'array', 'max:'.CreatorHighlight::MAX_HIGHLIGHTS],
            'highlights.*.source' => ['required', 'string', 'in:platform'],
            'highlights.*.source_id' => ['required', 'string', 'max:64'],
        ];
    }
}
