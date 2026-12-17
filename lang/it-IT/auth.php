<?php

return [

    'verifyYourEmailAddress' => ' - Verifica il tuo indirizzo email',
    'loginTitle' => '',
    'failed' => 'Credenziali non corrette.',
    'throttle' => 'Troppi tentativi di accesso. Per favore riprova ancora tra :seconds secondi.',
    'password' => 'Password',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Nome',
    'username' => 'Nome utente',
    'confirm-password' => '',

    'age' => ''.(int) config('pixelfed.min_registration_age', 16).'',
    'terms' => 'Iscrivendoti, accetti i nostri <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
