<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Muting or unmuting someone's leaflets: like muting their events, only
 * for a friend or someone the user follows.
 */
class UpdateContactLeafletMuteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $contact = $this->route('contact');

        return $contact instanceof User
            && ($this->user()->isFriendsWith($contact) || $this->user()->isFollowing($contact));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
