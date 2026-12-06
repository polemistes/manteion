<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Muting some or all of someone's events: anyone but oneself, also a host
 * the user has no connection to, whose public events reach them through
 * the list From everyone or a friend's forward.
 */
class UpdateContactTagPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $contact = $this->route('contact');

        return $contact instanceof User && ! $this->user()->is($contact);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tag_ids' => ['array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'mute_all' => ['sometimes', 'boolean'],
        ];
    }
}
