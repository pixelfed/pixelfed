<?php

return [

    'verifyYourEmailAddress' => ' - Ověřte svoji emailovou adresu',
    'loginTitle' => '',
    'failed' => 'Tyto přihlašovací údaje se neshodují s našemi záznamy.',
    'throttle' => 'Příliš mnoho pokusů o přihlášení. Prosím zkuste to znovu za :seconds sekund.',
    'password' => 'Heslo',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Jméno',
    'username' => 'Uživatelské jméno',
    'confirm-password' => '',

    'age' => ''.(int) config('pixelfed.min_registration_age', 16).'',
    'terms' => 'Registrací souhlasíte s našimi <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
