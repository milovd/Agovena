<?php

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;
use Laravel\Sanctum\Sanctum;

return [
    'stateful' => explode(',', env('SANCTUM_STATEFUL_DOMAINS', sprintf(
        '%s%s',
        'localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1',
        Sanctum::currentApplicationUrlWithPort(),
    ))),

    'guard' => ['web'],

    /*
     * Sanctum's global lifetime in minutes, counted from when a token was created. Agovena
     * leaves it off and gives every token its own expires_at instead (AGOVENA_API_TOKEN_DEFAULT_DAYS
     * and AGOVENA_API_TOKEN_MAX_DAYS): a global value would also end every older token at once.
     */
    'expiration' => is_numeric(env('SANCTUM_EXPIRATION')) ? (int) env('SANCTUM_EXPIRATION') : null,

    // Prefix of new plain tokens, so secret scanners recognise a leaked Agovena token. Older tokens keep working.
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'agv_'),

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];
