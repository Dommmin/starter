<?php

/*
| Two modes of the footer sign-up:
|
| - MODULE_NEWSLETTER=false: forwarded to MailerLite, no address stored. Turn
|   on double opt-in "for API and integrations" in the MailerLite account,
|   the API cannot enforce it. The form is hidden while no API key is set.
| - MODULE_NEWSLETTER=true: the application keeps the list and sends the
|   confirmation itself; MailerLite is an optional copy of it (key set here
|   or in the panel).
*/

return [

    'mailerlite' => [
        'api_key' => env('MAILERLITE_API_KEY'),
        'group_id' => env('MAILERLITE_GROUP_ID'),
        'locale_groups' => [
            'pl' => env('MAILERLITE_GROUP_ID_PL'),
            'en' => env('MAILERLITE_GROUP_ID_EN'),
            'de' => env('MAILERLITE_GROUP_ID_DE'),
        ],
        'url' => 'https://connect.mailerlite.com/api/subscribers',
    ],

];
