<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateContactLeafletMuteRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Keeps a friend's or followed person's leaflets out of the user's leaflet
 * feed, or lets them back in. Nothing tells the contact.
 */
class ContactLeafletMuteController extends Controller
{
    public function store(UpdateContactLeafletMuteRequest $request, User $contact): RedirectResponse
    {
        $request->user()->leafletMutedContacts()->syncWithoutDetaching([$contact->id]);

        return back();
    }

    public function destroy(UpdateContactLeafletMuteRequest $request, User $contact): RedirectResponse
    {
        $request->user()->leafletMutedContacts()->detach($contact->id);

        return back();
    }
}
