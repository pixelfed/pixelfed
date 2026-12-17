<?php

use App\Models\Instance;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserDomainBlock;
use App\Services\InstanceService;
use App\Services\PopularAccountsService;
use App\Services\UserFilterService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
    Queue::fake();
    Http::fake();

    $this->viewer = User::factory()->create();
    $this->viewer->refresh();

    $local = User::factory()->create(['username' => 'localpop']);
    $local->refresh();
    $local->profile->forceFill(['followers_count' => 300])->save();

    $this->blocked = popularAccountsRemote('blocked.example', 'blockedpop', 200);
    $this->other = popularAccountsRemote('other.example', 'otherpop', 100);
});

function popularAccountsRemote(string $domain, string $username, int $followers): Profile
{
    return Profile::factory()->create([
        'user_id' => null,
        'username' => "@{$username}@{$domain}",
        'domain' => $domain,
        'remote_url' => "https://{$domain}/users/{$username}",
        'followers_count' => $followers,
    ]);
}

function popularAccountsIds(object $test, User $viewer, string $version = 'v1.2'): array
{
    Passport::actingAs($viewer, ['read']);

    return collect($test->getJson("/api/{$version}/discover/accounts/popular")->assertOk()->json())
        ->pluck('id')
        ->map(fn ($id) => (string) $id)
        ->all();
}

function popularAccountsRestrict(string $domain, array $flags): void
{
    $instance = Instance::query()->firstOrNew(['domain' => $domain]);
    $instance->forceFill($flags)->save();
    InstanceService::refresh();
}

it('suggests local and remote accounts', function () {
    $ids = popularAccountsIds($this, $this->viewer);

    expect($ids)
        ->toContain((string) $this->blocked->id)
        ->toContain((string) $this->other->id)
        ->toContain((string) User::where('username', 'localpop')->first()->profile_id)
        ->not->toContain((string) $this->viewer->profile_id);
});

it('drops accounts on a server the viewer blocks', function () {
    popularAccountsIds($this, $this->viewer);

    UserDomainBlock::create(['profile_id' => $this->viewer->profile_id, 'domain' => 'blocked.example']);
    UserFilterService::domainBlocks($this->viewer->profile_id, true);

    $ids = popularAccountsIds($this, $this->viewer);

    expect($ids)
        ->not->toContain((string) $this->blocked->id)
        ->toContain((string) $this->other->id);

    $someoneElse = User::factory()->create();
    $someoneElse->refresh();

    expect(popularAccountsIds($this, $someoneElse))->toContain((string) $this->blocked->id);
});

it('drops accounts on a server an admin blocks after the pool was cached', function () {
    popularAccountsIds($this, $this->viewer);
    expect(Cache::has(PopularAccountsService::POOL_KEY))->toBeTrue();

    popularAccountsRestrict('blocked.example', ['banned' => true]);

    expect(Cache::has(PopularAccountsService::POOL_KEY))->toBeFalse();

    foreach (['v1.1', 'v1.2'] as $version) {
        $ids = popularAccountsIds($this, $this->viewer, $version);

        expect($ids)
            ->not->toContain((string) $this->blocked->id)
            ->toContain((string) $this->other->id);
    }
});

it('drops blocked server accounts from a pool cached before the block', function () {
    popularAccountsIds($this, $this->viewer);

    Instance::query()->forceCreate(['domain' => 'blocked.example', 'banned' => true]);
    Cache::forget(InstanceService::CACHE_KEY_BANNED_DOMAINS);

    expect(collect(PopularAccountsService::pool())->pluck('id'))->toContain((int) $this->blocked->id);
    expect(popularAccountsIds($this, $this->viewer))->not->toContain((string) $this->blocked->id);
});

it('drops accounts on a limited server', function () {
    popularAccountsRestrict('blocked.example', ['unlisted' => true]);

    expect(popularAccountsIds($this, $this->viewer))
        ->not->toContain((string) $this->blocked->id)
        ->toContain((string) $this->other->id);
});

it('brings accounts back when the server is unblocked', function () {
    popularAccountsRestrict('blocked.example', ['banned' => true]);
    expect(popularAccountsIds($this, $this->viewer))->not->toContain((string) $this->blocked->id);

    popularAccountsRestrict('blocked.example', ['banned' => false]);
    expect(popularAccountsIds($this, $this->viewer))->toContain((string) $this->blocked->id);
});
