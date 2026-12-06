<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The Forward button: forwards a public or searchable event to the user's
 * friends, who find it under "Forwarded by friends", or takes it back.
 * Nobody is notified either way.
 *
 * An answer friends may see forwards the event by itself
 * (EventAttendee::scopeForwarding), so taking the forward back also says
 * so on the user's answer (forward_withheld), which is otherwise left as
 * it is; forwarding again lifts that.
 */
class EventForwardController extends Controller
{
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('forward', $event);

        $request->user()->forwardedEvents()->syncWithoutDetaching([$event->id]);
        $this->withholdAnswersForward($request->user(), $event, false);

        return back();
    }

    /**
     * Taking a forward back is always allowed: it only changes the user's
     * own rows.
     */
    public function destroy(Request $request, Event $event): RedirectResponse
    {
        $request->user()->forwardedEvents()->detach($event->id);
        $this->withholdAnswersForward($request->user(), $event, true);

        return back();
    }

    private function withholdAnswersForward(User $user, Event $event, bool $withheld): void
    {
        EventAttendee::query()
            ->where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->update(['forward_withheld' => $withheld]);
    }
}
