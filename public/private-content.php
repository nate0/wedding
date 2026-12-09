<?php
// Activities that only invited guests may see. Unlike site-content.js, nothing in this
// file is ever sent to a visitor unless the admin page lists them as invited to it.
// To invite someone: admin > edit the guest > tick the activity under "Invited to".
//
// 'details' is the text that appears when a guest hovers over (or taps) the activity.
// 'when' is 'before' or 'after': whether it appears above or below the public schedule.
return [
    'events' => [
        [
            'id'    => 'rehearsal',
            'day'   => 'Thursday, June 17',
            'time'  => 'TBD',
            'name'  => 'Rehearsal Dinner',
            'where' => 'Gloucester (TBD)',
            'when'  => 'before',
            'details' => "The rehearsal dinner will be in Gloucester at around 6 pm. We'll send details once it's locked in.",
        ],
    ],
];
