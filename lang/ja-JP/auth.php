<?php

return [

    'verifyYourEmailAddress' => ' - メールアドレス認証',
    'loginTitle' => '',
    'failed' => 'これらの認証情報は正しくありません。',
    'throttle' => 'ログイン試行回数が多すぎます。 :seconds 秒後にもう一度お試しください。',
    'password' => 'パスワード',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'ユーザー名',
    'username' => 'アカウント',
    'confirm-password' => '',

    'age' => ''.(int) config('pixelfed.min_registration_age', 16).'',
    'terms' => 'アカウントを作成することで、<a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
