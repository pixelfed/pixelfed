<?php

return [

    'verifyYourEmailAddress' => ' - Verifikasikan Alamat Email Anda',
    'loginTitle' => '',
    'failed' => 'Kredensial ini tidak cocok dengan data kami.',
    'throttle' => 'Terlalu banyak percobaan login. Coba lagi setelah :seconds detik.',
    'password' => 'Kata Sandi',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Nama',
    'username' => 'Nama Pengguna',
    'confirm-password' => '',

    'age' => ''.(int) config('pixelfed.min_registration_age', 16).'',
    'terms' => 'Dengan mendaftar, anda menyetujui <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
