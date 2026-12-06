<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateEventListSettingsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Saves what a person keeps for their event lists: the everyone list's
 * place, distance and categories, and the contacts list's forwards
 * switch. A GET never writes these: the tab pages are read ahead.
 */
class EventListSettingsController extends Controller
{
    /**
     * Merge the changes into what is stored, under a lock so two quick
     * changes cannot undo each other. A picked place keeps 3 decimals
     * (about 100 m); "Near me" keeps only the choice. A newly chosen point
     * starts at 25 km unless a distance came with it. Back to the
     * everyone list with its own query when one was sent, else back.
     */
    public function update(UpdateEventListSettingsRequest $request): RedirectResponse
    {
        $changes = $request->safe()->except('list');

        if ($changes !== []) {
            DB::transaction(function () use ($request, $changes): void {
                $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);

                $user->update(['event_list_settings' => self::merged($user->event_list_settings, $changes)]);
            });
        }

        if ($request->has('list')) {
            return redirect()->route('events.all', array_filter(
                $request->validated('list'),
                fn (mixed $value) => $value !== null && $value !== '',
            ));
        }

        return back();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function merged(mixed $stored, array $changes): array
    {
        $settings = is_array($stored) ? $stored : [];

        if (array_key_exists('where', $changes)) {
            $settings['where'] = $changes['where'];
            // Only a picked place is kept, and only while it is the choice.
            unset($settings['place']);

            if ($changes['where'] === 'place') {
                $settings['place'] = [
                    'label' => trim((string) $changes['place']['label']),
                    'latitude' => round((float) $changes['place']['latitude'], 3),
                    'longitude' => round((float) $changes['place']['longitude'], 3),
                ];
            }

            if ($changes['where'] !== 'anywhere' && ! array_key_exists('within_km', $changes)) {
                $settings['within_km'] = User::EVENT_LIST_DEFAULT_KM;
            }
        }

        if (array_key_exists('within_km', $changes)) {
            $settings['within_km'] = $changes['within_km'] === null ? null : (int) $changes['within_km'];
        }

        if (array_key_exists('tags', $changes)) {
            $settings['tags'] = array_values($changes['tags']);
        }

        if (array_key_exists('forwards_in_list', $changes)) {
            $settings['forwards_in_list'] = $changes['forwards_in_list'];
        }

        return $settings;
    }
}
