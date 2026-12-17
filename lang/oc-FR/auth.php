<?php

return [

    'verifyYourEmailAddress' => ' - Verificatz vòstra adreça electronica',
    'loginTitle' => '',
    'failed' => 'Aqueles identificants correspondon pas a nòstres enregistraments.',
    'throttle' => 'Tròp d’ensages de connexion. Tornatz ensajar dins :seconds segondas.',
    'password' => 'Senhal',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Nom',
    'username' => 'Nom d’utilizaire',
    'confirm-password' => '',

    'age' => ''.(int) config('pixelfed.min_registration_age', 16).'',
    'terms' => ''.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
