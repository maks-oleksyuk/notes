<?php

declare(strict_types=1);

return [

    // No prefix: the driver is named after the connection, matching `SocialProvider` values.
    'driver_prefix' => '',

    // Each connection is mirrored into `services.{name}` by the package.
    'connections' => [

        'telegram' => [
            'provider' => 'telegram',
            'client_id' => env('TELEGRAM_CLIENT_ID'),
            'client_secret' => env('TELEGRAM_CLIENT_SECRET'),
            'redirect' => env('TELEGRAM_REDIRECT_URI'),
        ],

    ],

];
