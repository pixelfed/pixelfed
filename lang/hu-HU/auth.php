<?php

return [

    'verifyYourEmailAddress' => ' - E-mail-cím megerősítése',
    'loginTitle' => '',
    'failed' => 'Ezek a hitelesítő adatok nem egyeznek a rögzítettekkel.',
    'throttle' => 'Túl sok bejelentkezési kísérlet. Próbálja meg újra :seconds másodperc múlva.',
    'password' => 'Jelszó',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Név',
    'username' => 'Felhasználónév',
    'confirm-password' => '',

    'age' => 'Legalább'.(int) config('pixelfed.min_registration_age', 16).'éves vagyok',
    'terms' => 'A regisztrációval elfogadja a következőket: <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
