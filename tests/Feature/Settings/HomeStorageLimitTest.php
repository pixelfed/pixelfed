<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('loads account settings when the account-size limit is not a usable number', function (mixed $limit) {
    config([
        'pixelfed.enforce_account_limit' => true,
        'pixelfed.max_account_size' => $limit,
    ]);

    actingAsApi(User::factory()->create());

    $this->getJson('/api/v1.2/settings/account')
        ->assertOk()
        ->assertJsonPath('storage.percent', 0);
})->with([
    'zero' => [0],
    'empty string' => [''],
]);

it('leaves storage out when account limits are disabled', function () {
    config([
        'pixelfed.enforce_account_limit' => false,
        'pixelfed.max_account_size' => 0,
    ]);

    actingAsApi(User::factory()->create());

    $this->getJson('/api/v1.2/settings/account')
        ->assertOk()
        ->assertJsonPath('storage', null);
});

it('shows storage with a valid account-size limit', function () {
    config([
        'pixelfed.enforce_account_limit' => true,
        'pixelfed.max_account_size' => 1000000,
    ]);

    actingAsApi(User::factory()->create());

    $this->getJson('/api/v1.2/settings/account')
        ->assertOk()
        ->assertJsonPath('storage.limit', 1024000000)
        ->assertJsonPath('storage.percent', 0);
});
