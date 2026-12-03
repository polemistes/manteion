<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Models\Event;
use App\Models\EventAttendee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EventGuestController extends Controller
{
    /**
     * Who is going and who may go, for the guest list a card opens: the
     * people the event page would show this viewer (Event::attendeesVisibleTo),
     * and how many more there are in each list whom the viewer may not see,
     * so the list can end with "and 3 more" without saying why.
     */
    public function __invoke(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);
        abort_if($event->is_deleted, 404);

        $event->load('attendees.user');
        $visible = $event->attendeesVisibleTo($request->user());

        $list = function (AttendanceStatus $status) use ($event, $visible): array {
            $people = $visible
                ->where('status', $status)
                // The host first, as on the event page.
                ->sortBy(fn (EventAttendee $attendee) => $attendee->user_id === $event->user_id ? 0 : 1)
                ->map(fn (EventAttendee $attendee) => [
                    'id' => $attendee->user->id,
                    'name' => $attendee->user->name,
                    'username' => $attendee->user->username,
                    'avatar_url' => $attendee->user->avatar_url,
                ]);

            return [
                'people' => array_values($people->all()),
                'more' => $event->attendees->where('status', $status)->count() - $people->count(),
            ];
        };

        return response()->json([
            'host_id' => $event->user_id,
            'going' => $list(AttendanceStatus::Attending),
            'maybe' => $list(AttendanceStatus::Interested),
        ]);
    }
}
