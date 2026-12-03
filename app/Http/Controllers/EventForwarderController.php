<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\User;
use App\Services\EventFeedQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EventForwarderController extends Controller
{
    /**
     * The viewer's friends who forward the event, for the popup a card's
     * "Forwarded by 3 of your friends" opens: by the button or by an answer
     * friends may see, the same rule as the filter. Names only: never how
     * they forwarded it or what they answered.
     */
    public function __invoke(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);
        abort_if($event->is_deleted, 404);

        $ids = (new EventFeedQuery($request->user()))->friendsForwarding($event);

        return response()->json([
            'people' => User::query()->whereIn('id', $ids)->orderBy('name')->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'avatar_url' => $user->avatar_url,
                ])->values()->all(),
        ]);
    }
}
