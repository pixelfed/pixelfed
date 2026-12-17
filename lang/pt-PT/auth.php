<?php

return [

    'verifyYourEmailAddress' => ' - Verifique seu endereço de e-mail',
    'loginTitle' => '',
    'failed' => 'As credenciais introduzidas não correspondem aos nossos registos.',
    'throttle' => 'Varias tentativas de login. Tente novamente em :seconds segundos.',
    'password' => 'Senha',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Nome',
    'username' => 'Usuário',
    'confirm-password' => '',

    'age' => ''.(int) config('pixelfed.min_registration_age', 16).'',
    'terms' => 'Ao Cadastrar, você concorda com nossos termos <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
