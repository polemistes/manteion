<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\AttendeeSource;
use App\Events\EventActivity;
use App\Http\Requests\UpdateEventAttendanceRequest;
use App\Models\Event;
use App\Models\EventAttendee;
use Illuminate\Http\RedirectResponse;

class EventAttendanceController extends Controller
{
    /**
     * Save the user's answer, or take it back ("no response"): someone who
     * was invited is then invited and unanswered again; anyone else is off
     * the guest list altogether, as before they answered, since a row
     * without an answer means an open invitation everywhere else.
     */
    public function update(UpdateEventAttendanceRequest $request, Event $event): RedirectResponse
    {
        $user = $request->user();
        $attendee = EventAttendee::query()->firstOrNew(
            ['event_id' => $event->id, 'user_id' => $user->id],
            ['source' => AttendeeSource::Follower]
        );

        $attendee->fill($request->safe()->only(['status', 'attendance_visibility']));

        if ($attendee->status !== AttendanceStatus::NoResponse || $attendee->source === AttendeeSource::Invited) {
            $attendee->save();
        } elseif ($attendee->exists) {
            $attendee->delete();
        }

        broadcast(new EventActivity($event->id, 'attendance'))->toOthers();

        // The answer may have been the last thing that let them see it.
        if (! $event->unsetRelation('attendees')->isVisibleTo($user)) {
            return to_route('events.index');
        }

        return back();
    }
}
