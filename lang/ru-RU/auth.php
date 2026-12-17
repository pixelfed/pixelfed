<?php

return [

    'verifyYourEmailAddress' => ' - Подтвердите ваш адрес электронной почты',
    'loginTitle' => '',
    'failed' => 'Учётные данные не совпадают с нашими записями.',
    'throttle' => 'Слишком много попыток входа. Пожалуйста, попробуйте снова через :seconds сек.',
    'password' => 'Пароль',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Имя',
    'username' => 'Имя пользователя',
    'confirm-password' => '',

    'age' => 'По крайней мере мне '.(int) config('pixelfed.min_registration_age', 16).' лет',
    'terms' => 'Зарегистрировавшись, вы соглашаетесь с нашими <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
