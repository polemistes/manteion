<?php

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AndroidAssetLinksController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\UserPasswordController;
use App\Http\Controllers\BadgeController;
use App\Http\Controllers\ContactGroupController;
use App\Http\Controllers\ContactGroupMemberController;
use App\Http\Controllers\ContactLeafletMuteController;
use App\Http\Controllers\ContactsController;
use App\Http\Controllers\ContactTagPreferenceController;
use App\Http\Controllers\EventAttendanceController;
use App\Http\Controllers\EventCalendarFileController;
use App\Http\Controllers\EventCommentController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventFacebookImportController;
use App\Http\Controllers\EventForwardController;
use App\Http\Controllers\EventForwarderController;
use App\Http\Controllers\EventGuestController;
use App\Http\Controllers\EventGuestGroupController;
use App\Http\Controllers\EventImageController;
use App\Http\Controllers\EventInvitationController;
use App\Http\Controllers\EventListSettingsController;
use App\Http\Controllers\EventSearchabilityController;
use App\Http\Controllers\EventTemplateController;
use App\Http\Controllers\EventTemplateFromEventController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\FriendshipController;
use App\Http\Controllers\LeafletController;
use App\Http\Controllers\LeafletResponseController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Moderation\ProblemReportController as ModerationProblemReportController;
use App\Http\Controllers\Moderation\ReportController as ModerationReportController;
use App\Http\Controllers\Moderation\StaffConversationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganizerController;
use App\Http\Controllers\OrganizerFollowController;
use App\Http\Controllers\OrganizerMuteController;
use App\Http\Controllers\OrganizerSpokespersonController;
use App\Http\Controllers\PictureController;
use App\Http\Controllers\ProblemReportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReactionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TimeZoneController;
use App\Http\Controllers\UserProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// The front address: the events list for a signed-in person, with no
// redirect (the Android app opens it on every start), and the welcome page
// for a guest. EventController::index decides which.
Route::get('/', [EventController::class, 'index'])->name('events.index');

Route::put('/locale', [LocaleController::class, 'update'])->name('locale.update');

// The Android app: what it does and how to install it, for everyone.
// (Not /app: Apache hands /app/ to Reverb.)
Route::get('/android', fn () => Inertia::render('app/Android'))->name('app.android');
Route::get('/privacy', fn () => Inertia::render('PrivacyNotice', [
    'controller' => config('app.privacy.controller'),
    'email' => config('app.privacy.email'),
    'updated' => config('app.privacy.updated'),
]))->name('privacy-notice');
Route::get('/.well-known/assetlinks.json', AndroidAssetLinksController::class)->name('android.asset-links');

// Password reset (replaces Fortify's own, disabled in config/fortify.php —
// see app/Http/Controllers/Auth/ for why: email no longer identifies a
// single account).
Route::middleware('guest:web')->group(function () {
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-email')
        ->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::put('/user/password', [UserPasswordController::class, 'update'])->name('user-password.update');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:20,1')->name('push-subscriptions.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
    Route::get('/users/{user}', [UserProfileController::class, 'show'])->name('users.show');

    Route::get('/contacts', [ContactsController::class, 'index'])->name('contacts.index');
    Route::put('/contacts/{contact}/tag-preferences', [ContactTagPreferenceController::class, 'update'])->name('contacts.tag-preferences.update');
    Route::put('/contacts/{contact}/leaflet-mute', [ContactLeafletMuteController::class, 'store'])->name('contacts.leaflet-mute.store');
    Route::delete('/contacts/{contact}/leaflet-mute', [ContactLeafletMuteController::class, 'destroy'])->name('contacts.leaflet-mute.destroy');

    Route::post('/friendships', [FriendshipController::class, 'store'])->name('friendships.store');
    Route::patch('/friendships/{friendship}', [FriendshipController::class, 'update'])->name('friendships.update');
    Route::delete('/friendships/{friendship}', [FriendshipController::class, 'destroy'])->name('friendships.destroy');

    Route::post('/follows', [FollowController::class, 'store'])->name('follows.store');
    Route::patch('/follows/{follow}', [FollowController::class, 'update'])->name('follows.update');
    Route::delete('/follows/{follow}', [FollowController::class, 'destroy'])->name('follows.destroy');

    Route::resource('contact-groups', ContactGroupController::class)->only(['store', 'update', 'destroy']);
    Route::post('/contact-groups/{contact_group}/members', [ContactGroupMemberController::class, 'store'])->name('contact-groups.members.store');
    Route::delete('/contact-groups/{contact_group}/members/{member}', [ContactGroupMemberController::class, 'destroy'])->name('contact-groups.members.destroy');

    Route::put('/time-zone', [TimeZoneController::class, 'update'])->name('time-zone.update');
    Route::get('/time-zone/lookup', [TimeZoneController::class, 'lookup'])->middleware('throttle:120,1')->name('time-zone.lookup');

    // The list moved to the front address; old links and bookmarks still
    // land there, with their filters.
    Route::get('/events', fn (Request $request) => redirect()->route('events.index', $request->query()))->name('events.moved');
    // The everyone list, the second tab. Before /events/{event}, which
    // would take "all" and "search" for events. The old public-events page
    // sends people to it with their search.
    Route::get('/events/all', [EventController::class, 'all'])->name('events.all');
    Route::put('/events/all/preferences', [EventListSettingsController::class, 'update'])->name('events.all.preferences');
    Route::get('/events/search', fn (Request $request) => redirect()->route('events.all', $request->query()))->name('events.search');
    Route::get('/events/calendar', [EventController::class, 'calendar'])->name('events.calendar');
    Route::get('/events/create', [EventController::class, 'create'])->name('events.create');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::post('/events/import/facebook', EventFacebookImportController::class)->middleware('throttle:10,1')->name('events.import.facebook');
    // Before /events/{event}, which would take "templates" for an event.
    Route::get('/events/templates', [EventTemplateController::class, 'index'])->name('event-templates.index');
    Route::get('/events/templates/create', [EventTemplateController::class, 'create'])->name('event-templates.create');
    Route::post('/events/templates', [EventTemplateController::class, 'store'])->name('event-templates.store');
    Route::get('/events/templates/{event_template}/edit', [EventTemplateController::class, 'edit'])->name('event-templates.edit');
    Route::put('/events/templates/{event_template}', [EventTemplateController::class, 'update'])->name('event-templates.update');
    Route::delete('/events/templates/{event_template}', [EventTemplateController::class, 'destroy'])->name('event-templates.destroy');
    Route::get('/events/templates/{event_template}/cover/{file}', [EventTemplateController::class, 'cover'])->name('event-templates.cover');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::post('/events/{event}/template', EventTemplateFromEventController::class)->name('events.template.store');
    Route::get('/events/{event}/calendar.ics', EventCalendarFileController::class)->name('events.calendar-file');
    Route::get('/events/{event}/guests', EventGuestController::class)->name('events.guests');
    Route::get('/events/{event}/forwarders', EventForwarderController::class)->name('events.forwarders');
    Route::put('/events/{event}/forward', [EventForwardController::class, 'store'])->name('events.forward.store');
    Route::delete('/events/{event}/forward', [EventForwardController::class, 'destroy'])->name('events.forward.destroy');
    Route::get('/events/{event}/edit', [EventController::class, 'edit'])->name('events.edit');
    Route::put('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.destroy');

    Route::put('/events/{event}/attendance', [EventAttendanceController::class, 'update'])->name('events.attendance.update');
    Route::post('/events/{event}/invitations', [EventInvitationController::class, 'store'])->name('events.invitations.store');
    Route::post('/events/{event}/guest-group', EventGuestGroupController::class)->name('events.guest-group.store');
    Route::post('/events/{event}/comments', [EventCommentController::class, 'store'])->name('events.comments.store');
    Route::delete('/events/{event}/comments/{comment}', [EventCommentController::class, 'destroy'])
        ->name('events.comments.destroy')
        ->scopeBindings();
    Route::get('/events/{event}/images/{image}/{file}', [EventImageController::class, 'show'])
        ->name('events.images.show')
        ->scopeBindings();
    Route::delete('/events/{event}/images/{image}', [EventImageController::class, 'destroy'])
        ->name('events.images.destroy')
        ->scopeBindings();
    Route::post('/events/{event}/searchable', [EventSearchabilityController::class, 'store'])->name('events.searchable.store');

    // The pictures on messages, leaflets and event comments.
    Route::get('/pictures/{picture}/{file}', [PictureController::class, 'show'])->name('pictures.show');

    Route::get('/organizers/create', [OrganizerController::class, 'create'])->name('organizers.create');
    Route::post('/organizers', [OrganizerController::class, 'store'])->name('organizers.store');
    Route::get('/organizers/{organizer}', [OrganizerController::class, 'show'])->name('organizers.show');
    Route::get('/organizers/{organizer}/edit', [OrganizerController::class, 'edit'])->name('organizers.edit');
    Route::put('/organizers/{organizer}', [OrganizerController::class, 'update'])->name('organizers.update');
    Route::delete('/organizers/{organizer}', [OrganizerController::class, 'destroy'])->name('organizers.destroy');
    Route::post('/organizers/{organizer}/follow', [OrganizerFollowController::class, 'store'])->name('organizers.follow.store');
    Route::delete('/organizers/{organizer}/follow', [OrganizerFollowController::class, 'destroy'])->name('organizers.follow.destroy');
    Route::put('/organizers/{organizer}/mute', [OrganizerMuteController::class, 'store'])->name('organizers.mute.store');
    Route::delete('/organizers/{organizer}/mute', [OrganizerMuteController::class, 'destroy'])->name('organizers.mute.destroy');
    Route::post('/organizers/{organizer}/spokespersons', [OrganizerSpokespersonController::class, 'store'])->name('organizers.spokespersons.store');
    Route::patch('/organizers/{organizer}/spokespersons/{user}', [OrganizerSpokespersonController::class, 'update'])->name('organizers.spokespersons.update');
    Route::delete('/organizers/{organizer}/spokespersons/{user}', [OrganizerSpokespersonController::class, 'destroy'])->name('organizers.spokespersons.destroy');

    Route::get('/leaflets', [LeafletController::class, 'index'])->name('leaflets.index');
    Route::post('/leaflets', [LeafletController::class, 'store'])->name('leaflets.store');
    Route::get('/leaflets/{leaflet}', [LeafletController::class, 'show'])->name('leaflets.show');
    Route::get('/leaflets/{leaflet}/edit', [LeafletController::class, 'edit'])->name('leaflets.edit');
    Route::put('/leaflets/{leaflet}', [LeafletController::class, 'update'])->name('leaflets.update');
    Route::delete('/leaflets/{leaflet}', [LeafletController::class, 'destroy'])->name('leaflets.destroy');
    Route::post('/leaflets/{leaflet}/responses', [LeafletResponseController::class, 'store'])->name('leaflets.responses.store');
    Route::delete('/leaflets/{leaflet}/responses/{response}', [LeafletResponseController::class, 'destroy'])
        ->name('leaflets.responses.destroy')
        ->scopeBindings();
    Route::post('/reactions', [ReactionController::class, 'store'])->name('reactions.store');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'update'])->name('notifications.read');

    Route::get('/badges', BadgeController::class)->name('badges.show');

    require __DIR__.'/chat.php';
    require __DIR__.'/settings.php';

    Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
    Route::post('/problem-reports', [ProblemReportController::class, 'store'])->middleware('throttle:10,60')->name('problem-reports.store');

    // Reachable only while impersonating (see RestrictImpersonatedRequests) —
    // the acting guard user at that point is the impersonated member, not an
    // administrator, so this must sit outside the `administrator` group.
    Route::post('/admin/impersonate/exit', [AdminUserController::class, 'stopImpersonating'])->name('admin.impersonate.exit');

    Route::middleware('staff')->prefix('admin/users/{user}')->name('admin.users.')->group(function () {
        Route::post('/suspension', [AdminUserController::class, 'suspend'])->name('suspend');
        Route::delete('/suspension', [AdminUserController::class, 'unsuspend'])->name('unsuspend');
    });

    Route::middleware('staff')->prefix('moderation')->name('moderation.')->group(function () {
        Route::get('/reports', [ModerationReportController::class, 'index'])->name('reports.index');
        Route::patch('/reports/{report}', [ModerationReportController::class, 'update'])->name('reports.update');
        Route::patch('/problem-reports/{problemReport}', [ModerationProblemReportController::class, 'update'])->name('problem-reports.update');
        Route::post('/users/{user}/message', [StaffConversationController::class, 'store'])->name('users.message');
    });

    Route::middleware('administrator')->prefix('admin/users')->name('admin.users.')->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        Route::patch('/{user}/role', [AdminUserController::class, 'updateRole'])->name('role.update');
        Route::post('/{user}/email', [AdminUserController::class, 'sendEmail'])->name('email.store');
        Route::post('/{user}/impersonate', [AdminUserController::class, 'impersonate'])->name('impersonate');
        Route::delete('/{user}', [AdminUserController::class, 'destroy'])->name('destroy');
    });
});

// A local-only page that renders every UI primitive, for checking the design
// system in both modes and both languages.
if (app()->isLocal()) {
    Route::middleware('auth')->get('/dev/kit', fn () => Inertia::render('dev/Kit'))->name('dev.kit');
}
