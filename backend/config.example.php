<?php
// Nakili kuwa config.php (haiko kwenye git). USIWEKE siri kwenye repo.
return [
    'db' => [
        'host' => '127.0.0.1',
        'name' => 'upatu',
        'user' => 'upatu',
        'pass' => 'CHANGE_ME',
    ],
    'payments' => [
        'provider'   => 'sandbox',   // selcom | azampay | clickpesa ...
        'api_key'    => 'CHANGE_ME',
        'api_secret' => 'CHANGE_ME',
        'webhook_secret' => 'CHANGE_ME',
    ],
    'sms' => [
        'provider' => 'sandbox',
        'api_key'  => 'CHANGE_ME',
    ],
    'contribution_amount' => 300000,
];
