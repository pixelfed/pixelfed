<?php

use App\Models\User;
use Laravel\Passport\Passport;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case binding
|--------------------------------------------------------------------------
|
| Every file under tests/Feature runs on the Laravel application test case.
| Database traits (LazilyRefreshDatabase, RefreshDatabase) are opted into by
| each test file with uses(), so they are deliberately not applied globally.
| Unit tests that need the application call uses(TestCase::class) themselves.
|
*/

pest()->extend(TestCase::class)->in('Feature');

function actingAsAdminApi(?User $user = null): User
{
    $user ??= User::factory()->admin()->create();
    $user->refresh();
    Passport::actingAs($user, ['admin:read', 'admin:write']);

    return $user;
}

function actingAsApi(User $user, array $scopes = ['read', 'write', 'follow', 'security:read', 'security:write']): User
{
    $user->refresh();
    Passport::actingAs($user, $scopes);

    return $user;
}
