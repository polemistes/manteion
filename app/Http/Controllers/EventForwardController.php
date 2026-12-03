<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The Forward button: forwards a public or searchable event to the user's
 * friends, who find it under "Forwarded by friends", or takes it back.
 * Nobody is notified either way.
 */
class EventForwardController extends Controller
{
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('forward', $event);

        $request->user()->forwardedEvents()->syncWithoutDetaching([$event->id]);

        return back();
    }

    /**
     * Taking a forward back is always allowed: it only removes the user's
     * own row.
     */
    public function destroy(Request $request, Event $event): RedirectResponse
    {
        $request->user()->forwardedEvents()->detach($event->id);

        return back();
    }
}
