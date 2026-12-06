<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Events: what the two event lists show. Changes are saved
 * through PUT events/all/preferences (EventListSettingsController).
 */
class EventListController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Events', [
            'eventListSettings' => $request->user()->eventListSettings(),
        ]);
    }
}
