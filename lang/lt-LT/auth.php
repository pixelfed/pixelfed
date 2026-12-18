<?php

return [

    'verifyYourEmailAddress' => '',
    'failed' => '',
    'throttle' => '',
    'password' => 'Slaptažodis',
    'forgot' => 'Pamiršau slaptažodį',
    'login' => 'Prisijungti',

    'register' => 'Registruotis',
    'reset' => '',

    'name' => '',
    'username' => '',
    'confirm-password' => '',

    'age' => 'Man bent '.(int) config('pixelfed.min_registration_age', 16).' m.',
    'terms' => ''.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => 'El. pašto adresas',
    'email' => 'El. paštas',
    'forgotEmail' => 'Pamiršau el. paštą',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => 'Grįžti į prisijungimą',


];
