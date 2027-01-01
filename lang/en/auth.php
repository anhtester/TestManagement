<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many failed attempts. Please try again in :seconds seconds.',

    'account_disabled' => 'Your account has been disabled. Contact an Admin to have it re-enabled.',

    'two_factor_unreadable' => 'Your two-factor key cannot be read because the server\'s APP_KEY has changed. Ask an Admin to restore the old APP_KEY or turn off two-factor for this account.',

    'captcha_needed' => 'Tick "I\'m not a robot", then try again.',
    'captcha_failed' => 'The reCAPTCHA check expired or is not valid. Tick it again, then retry.',
];
