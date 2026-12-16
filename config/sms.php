<?php

/*
| Text messages. The SMSAPI token and sender name are set in the panel
| (System page), not here.
*/

return [

    /*
    | `smsapi` sends real, paid messages. `mail` sends each text as an e-mail
    | to <number>@sms.test instead, so locally it shows up in Mailpit. Only
    | production sends for real unless SMS_DRIVER says otherwise.
    */
    'driver' => env('SMS_DRIVER', env('APP_ENV') === 'production' ? 'smsapi' : 'mail'),

];
