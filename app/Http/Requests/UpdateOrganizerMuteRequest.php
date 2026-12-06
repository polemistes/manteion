<?php

namespace App\Http\Requests;

use App\Models\Organizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Hiding or showing again an organizer's events: anyone may, except one of
 * its own spokespersons, who always sees its events.
 */
class UpdateOrganizerMuteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organizer = $this->route('organizer');

        return $organizer instanceof Organizer
            && ! $this->user()->organizerIds()->contains($organizer->id);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
