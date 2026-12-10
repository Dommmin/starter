<?php

use NotificationChannels\WebPush\PushSubscription;

return [

    /*
    | The VAPID keys are generated in the panel and stored encrypted in
    | push_settings; PushChannel fills these values right before sending.
    */
    'vapid' => [
        'subject' => null,
        'public_key' => null,
        'private_key' => null,
        'pem_file' => null,
    ],

    'model' => PushSubscription::class,

    'table_name' => 'push_subscriptions',

    'database_connection' => null,

    'client_options' => [],

    'automatic_padding' => true,

    /*
    | Hosts of the browser push services. The server sends a request to the
    | endpoint a browser registers, so any other host is refused (SSRF). A
    | leading dot allows every subdomain.
    */
    'allowed_hosts' => [
        'fcm.googleapis.com',
        '.push.services.mozilla.com',
        '.push.apple.com',
        '.notify.windows.com',
    ],

];
