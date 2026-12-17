<?php

return [

    'verifyYourEmailAddress' => ' - Vahvista Sähköpostiosoitteesi',
    'loginTitle' => '',
    'failed' => 'Nämä kirjautumistiedot eivät vastaa tallennettuja',
    'throttle' => 'Liian monta kirjautumisyritystä. Yrityä uudelleen :seconds sekuntin kuluttua.',
    'password' => 'Salasana',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Nimi',
    'username' => 'Käyttäjätunnus',
    'confirm-password' => '',

    'age' => 'Olen vähintään '.(int) config('pixelfed.min_registration_age', 16).' vuotta vanha',
    'terms' => 'Rekisteröitymällä hyväksyt meidän <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
