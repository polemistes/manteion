<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateOrganizerMuteRequest;
use App\Models\Organizer;
use Illuminate\Http\RedirectResponse;

/**
 * Keeps an organizer's events out of the user's event lists, also when
 * they follow it, or lets them back in. One switch per organizer; nothing
 * tells the organizer.
 */
class OrganizerMuteController extends Controller
{
    public function store(UpdateOrganizerMuteRequest $request, Organizer $organizer): RedirectResponse
    {
        $request->user()->mutedOrganizers()->syncWithoutDetaching([$organizer->id]);

        return back();
    }

    public function destroy(UpdateOrganizerMuteRequest $request, Organizer $organizer): RedirectResponse
    {
        $request->user()->mutedOrganizers()->detach($organizer->id);

        return back();
    }
}
