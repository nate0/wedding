<?php
// ---------------------------------------------------------------------------
// Wedding room sign-up: settings. Edit the values below, then upload.
// Everything marked CHANGE must be filled in before the site will work.
// ---------------------------------------------------------------------------
return array(

    // Shown at the top of the guest page and in emails.
    'site_title'   => 'Wedding weekend rooms',              // CHANGE, e.g. "Kerry & Nate: wedding weekend rooms"
    'host_names'   => 'Your hosts',                         // CHANGE, how emails are signed

    // The web address of this folder. Leave it empty: the site works out its own address,
    // so the folder can be moved or renamed, or put on another server, without editing anything.
    // Only fill it in (ending in a slash) if links or QR codes ever come out wrong.
    'base_url'     => '',

    // Password for admin.php. The admin page refuses to open until this is changed.
    'admin_password' => 'CHANGE-ME',                        // CHANGE

    // Where sign-up and payment emails are sent to you.
    'owner_email'  => 'CHANGE-ME@example.com',              // CHANGE
    // The address emails are sent from. Use an address at this site's own domain,
    // otherwise many mail providers will treat the emails as spam.
    'from_email'   => 'rooms@n-l-a.net',                    // CHANGE if you have a better one
    'from_name'    => 'Wedding rooms',

    // The offer: the same price for every night.
    'nightly_rate' => 0,                                    // CHANGE, dollars per night, e.g. 95
    'hotel_name'   => 'the hotel',                          // CHANGE, shown to guests who have the offer; '' to leave it out
    // The nights a guest can choose. Change the labels to include the dates.
    'nights' => array(
        'thu' => 'Thursday',
        'fri' => 'Friday',
        'sat' => 'Saturday',
        'sun' => 'Sunday',
    ),
    // How many rooms are on offer in total. 0 means no limit.
    // When the limit is reached, later guests are told the rooms are taken (first come, first served).
    'max_rooms'    => 0,
    'pay_by'       => '',                                   // optional, e.g. 'March 1'; shown as the pay-by date

    // How guests pay you. Leave one empty ('') to hide it.
    'venmo_username' => '',                                 // CHANGE, without the @, e.g. 'Nate-Example'
    'zelle_contact'  => '',                                 // CHANGE, the email or phone number your Zelle is registered to
    'zelle_name'     => '',                                 // the name guests will see on Zelle, so they know it is you

    // Hotels anyone can book themselves. Shown to every guest with a valid code,
    // whether or not they have the reduced-rate offer. Leave empty to hide the section.
    'public_hotels' => array(
        // array('name' => 'Hotel name', 'url' => 'https://…', 'note' => 'A line about it'),
    ),

    // Set to true only for testing on your own computer: emails are written to
    // data/mail.log and not actually sent.
    'mail_log_only' => false,
);
