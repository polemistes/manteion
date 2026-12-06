<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ContactTagPreference;
use App\Models\Organizer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Events: what the two event lists show, and whose events the
 * user hides. Changes are saved through PUT events/all/preferences
 * (EventListSettingsController), the person mutes (contacts.tag-preferences)
 * and the organizer mutes (organizers.mute).
 */
class EventListController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/Events', [
            'eventListSettings' => $user->eventListSettings(),
            'hiddenHosts' => [
                'people' => $this->hiddenPeople($user),
                'organizers' => $user->mutedOrganizers()->orderBy('name')->get()
                    ->map(fn (Organizer $organizer) => $organizer->summary())->values()->all(),
            ],
        ]);
    }

    /**
     * The people whose events the user hides, wholly or some kinds of them,
     * by name.
     *
     * @return array<int, array{id: int, name: string, username: string, avatar_url: string|null, all: bool, categories: array<int, array{slug: string, name: string}>}>
     */
    private function hiddenPeople(User $user): array
    {
        return ContactTagPreference::query()
            ->where('user_id', $user->id)
            ->with(['contact', 'tag'])
            ->get()
            ->groupBy('contact_user_id')
            ->map(function (Collection $preferences) {
                $contact = $preferences->firstOrFail()->contact;

                return [
                    'id' => $contact->id,
                    'name' => $contact->name,
                    'username' => $contact->username,
                    'avatar_url' => $contact->avatar_url,
                    'all' => $preferences->contains(fn (ContactTagPreference $preference) => $preference->tag_id === null),
                    'categories' => $preferences
                        ->filter(fn (ContactTagPreference $preference) => $preference->tag !== null)
                        ->map(fn (ContactTagPreference $preference) => ['slug' => $preference->tag->slug, 'name' => $preference->tag->name])
                        ->values()
                        ->all(),
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
