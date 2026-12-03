<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public events are open to everyone
    |--------------------------------------------------------------------------
    |
    | Owner's decision 2026-12-03: for now a public event is open to anyone
    | signed in, as a searchable one is: found in search, on the host's
    | profile or organizer page, by link and through forwards. Its friends
    | and followers are still the only ones it reaches in their list and
    | who are told about it. Turned off, a public event is for the host's
    | friends and followers only and "searchable" is the tier anyone may
    | open (the paid tier kept for later). EventVisibility::openToAll()
    | is the one place that reads this.
    |
    */

    'public_open_to_all' => (bool) env('EVENTS_PUBLIC_OPEN_TO_ALL', true),

];
