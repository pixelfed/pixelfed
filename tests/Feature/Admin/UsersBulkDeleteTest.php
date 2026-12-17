<?php

use App\Jobs\DeletePipeline\DeleteAccountPipeline;
use App\Models\RegistrationBlock;
use App\Models\User;
use App\Services\RegistrationBlockService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Cache::forget(RegistrationBlockService::CACHE_KEY);
    Queue::fake();
    Http::fake();
    config(['pixelfed.account_deletion' => true]);

    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->admin->refresh();
    Passport::actingAs($this->admin, ['admin:read', 'admin:write']);
});

function aubTarget(string $username, ?string $ip = null, array $attrs = []): User
{
    $user = User::factory()->create(array_merge([
        'username' => $username,
        'is_admin' => false,
        'app_register_ip' => $ip,
    ], $attrs));
    $user->refresh();

    return $user;
}

function aubBulk(object $test, array $users, string $action)
{
    return $test->postJson('/api/v1.2/admin/users/bulk', [
        'ids' => array_map(fn (User $user) => $user->id, $users),
        'action' => $action,
    ]);
}

it('deletes the selected accounts', function () {
    $one = aubTarget('spamone', '203.0.113.1');
    $two = aubTarget('spamtwo');

    aubBulk($this, [$one, $two], 'delete')
        ->assertOk()
        ->assertJson(['done' => 2, 'skipped' => [], 'unblocked' => 0]);

    expect($one->fresh()->status)->toBe('delete');
    expect($two->fresh()->status)->toBe('delete');
    expect(RegistrationBlock::count())->toBe(0);
    Queue::assertPushed(DeleteAccountPipeline::class, 2);
});

it('deletes and blocks the signup ip and username of each account', function () {
    $one = aubTarget('casinoone', '203.0.113.10');
    $two = aubTarget('casinotwo', '203.0.113.11');

    aubBulk($this, [$one, $two], 'block_delete')
        ->assertOk()
        ->assertJson(['done' => 2, 'skipped' => [], 'unblocked' => 0]);

    expect(RegistrationBlockService::ipBlocked('203.0.113.10', false))->toBeTrue();
    expect(RegistrationBlockService::ipBlocked('203.0.113.11', false))->toBeTrue();
    expect(RegistrationBlockService::usernameBlocked('casinoone', false))->toBeTrue();
    expect(RegistrationBlockService::usernameBlocked('casinotwo', false))->toBeTrue();
    expect($one->fresh()->status)->toBe('delete');
    expect($two->fresh()->status)->toBe('delete');
});

it('deletes accounts with no signup ip without a block', function () {
    $tracked = aubTarget('withip', '203.0.113.20');
    $untracked = aubTarget('noip');

    aubBulk($this, [$tracked, $untracked], 'block_delete')
        ->assertOk()
        ->assertJson(['done' => 2, 'skipped' => [], 'unblocked' => 1]);

    expect($untracked->fresh()->status)->toBe('delete');
    expect(RegistrationBlockService::usernameBlocked('noip', false))->toBeFalse();
    expect(RegistrationBlockService::usernameBlocked('withip', false))->toBeTrue();
});

it('adds one ip rule when accounts share a signup ip', function () {
    $one = aubTarget('farmone', '203.0.113.30');
    $two = aubTarget('farmtwo', '203.0.113.30');

    aubBulk($this, [$one, $two], 'block_delete')->assertOk()->assertJson(['done' => 2]);

    expect(RegistrationBlock::where('type', 'ip')->count())->toBe(1);
    expect(RegistrationBlock::where('type', 'username')->count())->toBe(2);
});

it('skips admins and accounts already being deleted', function () {
    $admin = aubTarget('otheradmin', '203.0.113.40', ['is_admin' => true]);
    $gone = aubTarget('alreadygone', '203.0.113.41', ['status' => 'delete']);
    $spam = aubTarget('spamthree', '203.0.113.42');

    aubBulk($this, [$admin, $gone, $spam], 'block_delete')
        ->assertOk()
        ->assertJsonPath('done', 1)
        ->assertJsonCount(2, 'skipped');

    expect($admin->fresh()->status)->toBeNull();
    expect(RegistrationBlockService::ipBlocked('203.0.113.40', false))->toBeFalse();
    expect(RegistrationBlockService::ipBlocked('203.0.113.41', false))->toBeFalse();
    expect($spam->fresh()->status)->toBe('delete');
});

it('changes nothing when account deletion is turned off', function () {
    config(['pixelfed.account_deletion' => false]);
    $spam = aubTarget('keepme', '203.0.113.50');

    aubBulk($this, [$spam], 'block_delete')
        ->assertOk()
        ->assertJsonPath('done', 0)
        ->assertJsonPath('skipped.0.reason', 'Account deletion is disabled on this server.');

    expect($spam->fresh()->status)->toBeNull();
    expect(RegistrationBlock::count())->toBe(0);

    $this->getJson('/api/v1.2/admin/users')->assertOk()->assertJsonPath('can.delete', false);
});

it('lists 25, 50 or 100 accounts per page', function () {
    User::factory()->count(30)->create();

    $this->getJson('/api/v1.2/admin/users')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 25)
        ->assertJsonPath('meta.has_more', true)
        ->assertJsonPath('can.delete', true)
        ->assertJsonCount(25, 'data');

    $this->getJson('/api/v1.2/admin/users?per_page=50')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 50)
        ->assertJsonPath('meta.has_more', false)
        ->assertJsonCount(31, 'data');

    $this->getJson('/api/v1.2/admin/users?per_page=100&page=2')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100)
        ->assertJsonCount(0, 'data');

    $this->getJson('/api/v1.2/admin/users?per_page=30')->assertStatus(422);
});
