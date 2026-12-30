<?php

return [

    'verifyYourEmailAddress' => ' - Verify Your Email Address',
    'loginTitle' => 'Log in',
    'failed' => 'These credentials do not match our records.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
    'password' => 'Password',
    'remember' => 'Remember me',
    'forgot' => 'Forgot password?',
    'login' => 'Log in',

    'register' => 'Create account',
    'reset' => 'Reset password',

    'name' => 'Name',
    'username' => 'Username',
    'confirm-password' => 'Confirm password',

    'age' => 'I am at least '.(int) config('pixelfed.min_registration_age', 16).' years old',
    'terms' => 'By signing up, you agree to our <a href="'.route('site.terms').'">Terms of Use</a> and <a href="'.route('site.privacy').'">Privacy Policy</a>.',

    'emailAddress' => 'Email address',
    'email' => 'Email',
    'forgotEmail' => 'Forgot email?',

    'registerTitle' => 'Create your account',

    'sendReset' => 'Send reset link',
    'backLogin' => 'Back to log in',

    'signInMastodon' => 'Continue with Mastodon',

];
