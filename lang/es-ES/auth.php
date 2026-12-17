<?php

return [

    'verifyYourEmailAddress' => ' - Verifica tu dirección de correo',
    'loginTitle' => '',
    'failed' => 'Los datos introducidos no son válidos.',
    'throttle' => 'Demasiados intentos de iniciar sesión. Por favor, inténtalo de nuevo en :seconds segundos.',
    'password' => 'Contraseña',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Nombre',
    'username' => 'Nombre de usuario',
    'confirm-password' => '',

    'age' => 'Tengo al menos '.(int) config('pixelfed.min_registration_age', 16).' años',
    'terms' => 'Al registrarte estás de acuerdo con nuestros <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
