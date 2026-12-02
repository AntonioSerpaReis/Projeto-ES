<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'auth0' => [
        // Claim com os papéis, adicionado pela Action Post Login do Auth0.
        'roles_claim' => env('AUTH0_ROLES_CLAIM', 'https://splendidmotivation.pt/roles'),
        'domain' => env('AUTH0_DOMAIN'),
        'client_id' => env('AUTH0_CLIENT_ID'),
        // Base de dados de utilizadores do Auth0 (contas email + password): usada no "Alterar password".
        'db_connection' => env('AUTH0_DB_CONNECTION', 'Username-Password-Authentication'),
        // Aplicação Machine-to-Machine autorizada na Auth0 Management API (mudar papéis, bloquear contas).
        'management_client_id' => env('AUTH0_MANAGEMENT_CLIENT_ID'),
        'management_client_secret' => env('AUTH0_MANAGEMENT_CLIENT_SECRET'),
    ],

    'openrouteservice' => [
        'key' => env('OPENROUTESERVICE_API_KEY'),
        'base_url' => env('OPENROUTESERVICE_BASE_URL', 'https://api.openrouteservice.org'),
    ],

    'geocoding' => [
        'base_url' => env('GEOCODING_BASE_URL', 'https://nominatim.openstreetmap.org'),
        'user_agent' => env('GEOCODING_USER_AGENT', 'SplendidMotivation/1.0'),
    ],
];
