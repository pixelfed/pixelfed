<?php

return [

    'verifyYourEmailAddress' => ' - Sannreyndu tölvupóstfangið þitt',
    'loginTitle' => '',
    'failed' => 'Þessi auðkenni samsvara ekki skráningunni hjá okkur.',
    'throttle' => 'Of margar tilraunir til innskráningar. Reyndu aftur eftir :seconds sekúndur.',
    'password' => 'Lykilorð',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Nafn',
    'username' => 'Notandanafn',
    'confirm-password' => '',

    'age' => 'Ég er að minnsta kosti '.(int) config('pixelfed.min_registration_age', 16).' ára',
    'terms' => 'Með því að skrá þig þá samþykkir þú <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
