<?php

return [

    'verifyYourEmailAddress' => ' -Verifica la teva adreça d\'Email',
    'loginTitle' => '',
    'failed' => 'Aquestes dades d\'accés no coincideixen amb els nostres registres.',
    'throttle' => 'Massa intents d\'iniciar sessió. Si us plau, torneu-ho a provar d\'aquí a :seconds segons.',
    'password' => 'Contrasenya',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Nom',
    'username' => 'Nom d’usuari',
    'confirm-password' => '',

    'age' => 'Tinc almenys '.(int) config('pixelfed.min_registration_age', 16).' anys',
    'terms' => 'Quan et registres, acceptes als nostres <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
