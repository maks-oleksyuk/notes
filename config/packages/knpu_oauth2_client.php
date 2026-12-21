<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use KnpU\OAuth2ClientBundle\Client\OAuth2PKCEClient;
use Oleksyuk\OAuth2\Client\Provider\Telegram;

return App::config([
    // A provider without keys has no login button, so a missing variable is not an error.
    'parameters' => [
        'env(GOOGLE_CLIENT_ID)' => '',
        'env(GOOGLE_CLIENT_SECRET)' => '',
        'env(FACEBOOK_CLIENT_ID)' => '',
        'env(FACEBOOK_CLIENT_SECRET)' => '',
        'env(GITHUB_CLIENT_ID)' => '',
        'env(GITHUB_CLIENT_SECRET)' => '',
        'env(TELEGRAM_CLIENT_ID)' => '',
        'env(TELEGRAM_CLIENT_SECRET)' => '',
    ],
    'knpu_oauth2_client' => [
        'clients' => [
            'google' => [
                'type' => 'google',
                'client_id' => env('GOOGLE_CLIENT_ID'),
                'client_secret' => env('GOOGLE_CLIENT_SECRET'),
                'redirect_route' => 'auth_oauth_callback',
                'redirect_params' => ['provider' => 'google'],
            ],
            'facebook' => [
                'type' => 'facebook',
                'client_id' => env('FACEBOOK_CLIENT_ID'),
                'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
                'redirect_route' => 'auth_oauth_callback',
                'redirect_params' => ['provider' => 'facebook'],
                'graph_api_version' => 'v23.0',
            ],
            'github' => [
                'type' => 'github',
                'client_id' => env('GITHUB_CLIENT_ID'),
                'client_secret' => env('GITHUB_CLIENT_SECRET'),
                'redirect_route' => 'auth_oauth_callback',
                'redirect_params' => ['provider' => 'github'],
            ],
            'telegram' => [
                'type' => 'generic',
                'provider_class' => Telegram::class,
                'client_class' => OAuth2PKCEClient::class,
                'client_id' => env('TELEGRAM_CLIENT_ID'),
                'client_secret' => env('TELEGRAM_CLIENT_SECRET'),
                'redirect_route' => 'auth_oauth_callback',
                'redirect_params' => ['provider' => 'telegram'],
                // OAuth2PKCEClient handles PKCE; the provider's own would override its code_challenge.
                'provider_options' => ['pkceMethod' => null],
            ],
        ],
    ],
]);
