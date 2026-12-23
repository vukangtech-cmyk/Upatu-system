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
        'provider'      => 'azampay',
        'app_name'      => 'CHANGE_ME',
        'client_id'     => 'CHANGE_ME',
        'client_secret' => 'CHANGE_ME',
        'api_key'       => 'CHANGE_ME',   // X-API-Key kutoka AzamPay
        'webhook_secret' => 'CHANGE_ME',  // herufi ndefu za nasibu; callback URL: /webhook.php?k=<hii>
        // Sandbox ndiyo chaguo-msingi. Badilisha kuwa URL za LIVE tu baada ya kuthibitisha na AzamPay.
        'api_base'      => 'https://sandbox.azampay.co.tz',
        'auth_url'      => 'https://authenticator-sandbox.azampay.co.tz/AppRegistration/GenerateToken',
    ],
    'admin_phone'   => '2557XXXXXXXX',   // msimamizi anapata arifa za kulipa mwenyewe na hitilafu
    'notify_log'    => __DIR__ . '/storage/sms.log',   // LogNotifier; SMS halisi baadaye
    'contribution_amount' => 300000,
];
