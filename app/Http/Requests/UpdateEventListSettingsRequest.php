<?php

namespace App\Http\Requests;

use App\Services\EventFeedQuery;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Any subset of what a person keeps for their event lists
 * (User::eventListSettings): where the everyone list looks, the distance,
 * its categories, and whether friends' forwards show in the contacts
 * list. `list` carries the everyone list's own query (search, when,
 * order, a "Near me" position) to return to, which is never stored.
 */
class UpdateEventListSettingsRequest extends FormRequest
{
    /** The everyone list's query that may be passed through `list`. */
    public const LIST_KEYS = ['q', 'when', 'start_date', 'end_date', 'order', 'near_lat', 'near_lng'];

    public function authorize(): bool
    {
        // Only ever changes the signed-in user's own settings.
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'where' => ['sometimes', Rule::in(['anywhere', 'place', 'near_me'])],
            'place' => ['required_if:where,place', 'prohibited_unless:where,place', 'array:label,latitude,longitude'],
            'place.label' => ['required_with:place', 'string', 'max:200'],
            'place.latitude' => ['required_with:place', 'numeric', 'between:-90,90'],
            'place.longitude' => ['required_with:place', 'numeric', 'between:-180,180'],
            'within_km' => ['sometimes', 'nullable', 'integer', Rule::in(EventFeedQuery::RADII_KM)],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'distinct', Rule::exists('tags', 'slug')->whereNull('parent_id')],
            'forwards_in_list' => ['sometimes', 'boolean:strict'],
            'list' => ['sometimes', 'array:'.implode(',', self::LIST_KEYS)],
            'list.*' => ['nullable', 'string', 'max:200'],
        ];
    }
}
