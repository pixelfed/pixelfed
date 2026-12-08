<?php

use App\Models\ProfileAlias;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| POST /settings/account/aliases/manage - own account (#8048)
|--------------------------------------------------------------------------
|
| Usernames and domains are case-insensitive, so the own-account check must
| not depend on how the user types them.
|
*/

function aliasUser(): User
{
    $user = User::factory()->create(['username' => 'AliceExample']);
    $user->refresh();

    return $user;
}

function postAlias(User $user, string $acct)
{
    return test()->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post('/settings/account/aliases/manage', ['acct' => $acct]);
}

it('rejects the own account as an alias', function (string $acct) {
    $user = aliasUser();
    $domain = config('pixelfed.domain.app');

    postAlias($user, str_replace('{domain}', $domain, $acct))
        ->assertSessionHas('error', 'You cannot add an alias to your own account.');

    expect(ProfileAlias::count())->toBe(0);
})->with([
    'stored case' => '@AliceExample@{domain}',
    'lowercase' => '@aliceexample@{domain}',
    'uppercase, no leading @' => 'ALICEEXAMPLE@{domain}',
]);

it('rejects the own account when the domain is typed in another case', function () {
    $user = aliasUser();
    $domain = strtoupper(config('pixelfed.domain.app'));

    postAlias($user, '@aliceexample@'.$domain)
        ->assertSessionHas('error', 'You cannot add an alias to your own account.');

    expect(ProfileAlias::count())->toBe(0);
});

it('does not treat the same username on another domain as the own account', function () {
    $user = aliasUser();

    postAlias($user, '@aliceexample@other.invalid')
        ->assertSessionHas('error', 'Invalid account, cannot add alias at this time.');
});
