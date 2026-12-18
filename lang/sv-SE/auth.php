<?php

return [

    'verifyYourEmailAddress' => '',
    'failed' => 'Dessa autentiseringsuppgifter matchar inte vårt register.',
    'throttle' => 'För många inloggningsförsök. Var god försök igen om :seconds sekunder.',
    'password' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => '',
    'username' => '',
    'confirm-password' => '',

    'age' => ''.(int) config('pixelfed.min_registration_age', 16).'',
    'terms' => ''.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',


];
