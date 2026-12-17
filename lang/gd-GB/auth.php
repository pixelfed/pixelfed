<?php

return [

    'verifyYourEmailAddress' => ' - Dearbh an seòladh puist-d agad',
    'loginTitle' => '',
    'failed' => 'Chan eil an teisteas seo a-rèir nan clàran againn.',
    'throttle' => 'Cus oidhirpean clàraidh a-steach. Feuch ris a-rithist an ceann :seconds diog(an).',
    'password' => 'Facal-faire',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Ainm',
    'username' => 'Ainm-cleachdaiche',
    'confirm-password' => '',

    'age' => 'Tha mi co-dhiù '.(int) config('pixelfed.min_registration_age', 16).' bliadhna a dh’aois',
    'terms' => 'Nuair a chlàraicheas tu leinn, aontaichidh tu ris na <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
