<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\MessageBag;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Curated registration age gate must be enforced server-side
|--------------------------------------------------------------------------
|
| Step 1 needs a date of birth old enough for the server, checked on the server
| so it holds even if the client script is bypassed.
|
*/

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    config(['instance.enable_cc' => false]);
    config(['instance.curated_registration.enabled' => true]);
    config(['pixelfed.open_registration' => false]);
    config(['instance.curated_registration.state.fallback_on_closed_reg' => true]);
    config(['instance.curated_registration.state.only_enabled_on_closed_reg' => false]);
});

it('rejects step 1 without a usable date of birth', function (?string $dob) {
    $this->post('/auth/sign_up', array_filter(['step' => 1, 'dob' => $dob]))
        ->assertRedirect('/auth/sign_up')
        ->assertSessionHasErrors('dob');
})->with([
    'missing' => [null],
    'not a date' => ['yesterday'],
    'too old' => ['1850-01-01'],
    'too young' => [fn () => now()->subYears(10)->toDateString()],
]);

it('advances past step 1 with an allowed date of birth', function () {
    $this->post('/auth/sign_up', ['step' => 1, 'dob' => now()->subYears(30)->toDateString()])
        ->assertOk()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('cur-step', 1);
});

it('does not let an earlier error skip the age gate', function () {
    $this->withSession(['errors' => new MessageBag(['password' => ['bad']])])
        ->post('/auth/sign_up', ['step' => 1])
        ->assertSessionHasErrors('dob');

    $this->post('/auth/sign_up', ['step' => 2])
        ->assertRedirect('/auth/sign_up');
});
