<?php

return [

    'verifyYourEmailAddress' => ' - Επαλήθευσε Τη Διεύθυνση Email Σου',
    'loginTitle' => '',
    'failed' => 'Αυτά τα στοιχεία δεν υπάρχουν στα κατάστιχά μας.',
    'throttle' => 'Λόγω πολλαπλών δοκιμών, παρακαλώ δοκιμάστε ξανά σε :seconds δευτερόλεπτα.',
    'password' => 'Κωδικός πρόσβασης',
    'remember' => '',
    'forgot' => '',
    'login' => '',

    'register' => '',
    'reset' => '',

    'name' => 'Όνομα',
    'username' => 'Όνομα χρήστη',
    'confirm-password' => '',

    'age' => 'Είμαι τουλάχιστον '.(int) config('pixelfed.min_registration_age', 16).' χρονών',
    'terms' => 'Με την εγγραφή, συμφωνείτε με τους <a href="'.route('site.terms').''.route('site.privacy').'',

    'emailAddress' => '',
    'email' => '',
    'forgotEmail' => '',

    'registerTitle' => '',

    'sendReset' => '',
    'backLogin' => '',

    'signInMastodon' => '',

];
