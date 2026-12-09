<?php

/*
 * Passkeys (Sprint 5, U28), with laravel/passkeys. The package's defaults, except the throttle.
 */
return [

    // The site passkeys belong to: the host of APP_URL. A passkey works only there.
    'relying_party_id' => parse_url(config('app.url'), PHP_URL_HOST),

    // The pages that may complete a passkey ceremony: the address in APP_URL.
    'allowed_origins' => [
        config('app.url'),
    ],

    // Derives each person's stable, opaque user handle. Set it on its own before rotating APP_KEY.
    'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', config('app.key')),

    // How long the browser waits for the person, in milliseconds.
    'timeout' => 60000,

    'guard' => 'web',

    'middleware' => ['web'],

    // Adding or removing a passkey asks for the password unless it was typed in the last three hours
    // (Auth\ConfirmPasswordController).
    'management_middleware' => ['password.confirm'],

    // The package's default, six a minute per address, would lock out a lecture hall: the Log in page
    // asks for a passkey challenge on every visit (for the browser's autofill), and campus Wi-Fi puts
    // many students behind one address. The "passkeys" limiter (AppServiceProvider) counts per browser
    // session instead, with a wide cap per address. A passkey cannot be guessed: every answer is a
    // signature, so the limit only guards against floods.
    'throttle' => 'throttle:passkeys',

    'redirect' => '/',

];
