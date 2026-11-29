<?php

use App\Integrations\Auth0\Auth0UserRepository;
use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        // Páginas: sessão do Auth0 (Universal Login, rotas /login /logout /callback do SDK).
        'web' => [
            'driver' => 'auth0.authenticator',
            'configuration' => 'web',
            'provider' => 'users',
        ],

        // API externa: Bearer token (access token) emitido pelo Auth0.
        'api' => [
            'driver' => 'auth0.authorizer',
            'configuration' => 'api',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        // O SDK do Auth0 valida a sessão/token; o nosso repositório devolve o App\Models\User.
        'users' => [
            'driver' => 'auth0.provider',
            'repository' => Auth0UserRepository::class,
        ],
    ],

    // Sem "passwords" nem "password_timeout": login, registo e recuperação de
    // password são feitos pelo Auth0 Universal Login.

];
