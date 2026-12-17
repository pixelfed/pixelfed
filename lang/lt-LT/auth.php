<?php

return [

    'verifyYourEmailAddress' => '',
    'loginTitle' => '',
    'failed' => '',
    'throttle' => '',
    'password' => 'Slaptažodis',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => '',
    'username' => '',
    'confirm-password' => '',

    'age' => 'Man bent '.(int) config('pixelfed.min_registration_age', 16).' m.',
    'terms' => ''.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
