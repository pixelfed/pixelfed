<?php

return [

    'verifyYourEmailAddress' => ' - Verifiziere deine E-Mail-Adresse',
    'loginTitle' => '',
    'failed' => 'Diese Anmeldeinformationen stimmen nicht mit unseren Daten überein.',
    'throttle' => 'Zu viele Anmeldeversuche. Versuche es in :seconds Sekunden erneut.',
    'password' => 'Passwort',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Name',
    'username' => 'Nickname',
    'confirm-password' => '',

    'age' => 'Ich bin mindestens'.(int) config('pixelfed.min_registration_age', 16).' Jahre alt',
    'terms' => 'Mit der Anmeldung akzeptierst du unsere <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
