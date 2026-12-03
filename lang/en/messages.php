<?php

return [

    'friendship' => [
        'cannot_request_self' => 'You cannot send a friend request to yourself.',
        'already_related' => 'A friend request already exists with this user.',
    ],

    'follow' => [
        'cannot_follow_self' => 'You cannot follow yourself.',
        'already_following' => 'You are already following this user, or have a pending request.',
        'already_friends' => 'You are friends, so their public events reach you already. Mute them to keep their events out.',
    ],

    'event' => [
        'ends_after_start' => 'The event has to end after it starts.',
        'starts_required' => 'Say when the event starts.',
        'name_required' => 'Give the event a name.',
        'image_too_large' => 'That picture is too large. Try one under 5 MB.',
    ],

    'event_template' => [
        'name_required' => 'Give the template a name.',
        'end_needs_start' => 'An end time needs a start time.',
    ],

    'pictures' => [
        'too_many' => 'You can add one picture at most.|You can add up to :count pictures at a time.',
        'not_a_picture' => 'One of the files is not a picture we can read (JPEG, PNG or WebP).',
        'too_large' => 'One of the pictures is too large. Try one under 5 MB.',
    ],

    'event_import' => [
        'not_a_facebook_event' => 'That is not a link to a Facebook event.',
    ],

    'event_guest_group' => [
        'no_friends' => 'None of the guests are your friends, so there is no one to put in the group.',
    ],

    'event_invitation' => [
        'friends_only' => 'You can only invite your friends.',
    ],

    'contact_group_member' => [
        'not_a_friend' => 'This user is not one of your friends.',
        'not_followed' => 'You are not following this user.',
    ],

    'conversation' => [
        'user_missing' => 'One of the selected people no longer exists.',
        'friends_only' => 'You can only message your friends.',
    ],

    'conversation_participant' => [
        'friends_only' => 'You can only add your own friends.',
    ],

    'organizer' => [
        'friends_only' => 'You can only invite your friends to speak for an organizer.',
        'already_in' => 'They already speak for this organizer, or have been invited.',
        'hand_over_first' => 'Choose who takes over as main spokesperson, or delete the organizer.',
        'hand_over_to_member' => 'Only a spokesperson who has accepted can take over.',
    ],

    'leaflet' => [
        'organizer_visibility' => 'An organizer has followers, not friends. Choose another audience.',
        'one_attachment' => 'A leaflet can carry either pictures or a link, not both.',
    ],

    'reaction' => [
        'not_an_emoji' => 'That is not a single emoji.',
    ],

    'moderation' => [
        'deleted_placeholder' => 'Deleted by a moderator',
    ],

    'password_reset' => [
        'subject' => 'Reset your password',
        'intro' => 'We received a request to reset the password for the account using this email address.',
        'multiple_intro' => 'We received a request to reset the password for the accounts using this email address. Choose the one you want to reset:',
        'account_line' => 'Account: :username',
        'button' => 'Reset password',
        'ignore' => "If you didn't request this, you can safely ignore this email.",
    ],

];
