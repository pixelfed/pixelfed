<?php

use App\Models\User;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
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

pest()->beforeEach(function () {
    $root = sys_get_temp_dir().'/pf-ip-data-'.Str::random(20);
    mkdir($root, 0700);
    $this->app->useStoragePath($root);
    $this->beforeApplicationDestroyed(static fn () => (new Filesystem)->deleteDirectory($root));
})->in('Feature/IpData', 'Feature/RegistrationBlocks/LoginBlockTest.php');

function ipdImportFile(string $contents): string
{
    $path = storage_path(Str::random(16).'.csv');
    file_put_contents($path, $contents);

    return $path;
}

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
