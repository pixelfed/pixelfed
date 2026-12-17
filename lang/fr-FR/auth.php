<?php

return [

    'verifyYourEmailAddress' => ' - Vérifiez votre adresse de courrier électronique',
    'loginTitle' => '',
    'failed' => 'Ces informations d’identification ne correspondent à aucune se trouvant dans notre base de données.',
    'throttle' => 'Trop de tentatives de connexion ont été effectuées. Veuillez réessayer dans :seconds secondes.',
    'password' => 'Mot de passe',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Nom public',
    'username' => 'Identifiant',
    'confirm-password' => '',

    'age' => 'J\'ai au moins '.(int) config('pixelfed.min_registration_age', 16).' ans',
    'terms' => 'En vous inscrivant, vous acceptez nos <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
