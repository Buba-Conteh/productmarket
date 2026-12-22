<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = $this->profileRules($this->user()->id);

        if ($this->changesAdminEmail()) {
            $rules['current_password'] = $this->currentPasswordRules();
        }

        return $rules;
    }

    /**
     * Payout codes are emailed to admins, so moving an admin account to another
     * address needs the password. Other users aren't asked: accounts created
     * with Google, TikTok or a phone number have a password nobody knows.
     */
    private function changesAdminEmail(): bool
    {
        return $this->user()->hasRole('admin')
            && $this->input('email') !== $this->user()->email;
    }
}
