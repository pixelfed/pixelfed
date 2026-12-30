<?php

use App\Models\Instance;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserDomainBlock;
use App\Services\AccountService;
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

    Instance::query()->forceCreate(['domain' => 'blocked.example', 'software' => 'pixelfed']);
    Instance::query()->forceCreate(['domain' => 'other.example', 'software' => 'pixelfed']);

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

    Instance::query()->where('domain', 'blocked.example')->update(['banned' => true]);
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

it('lists local accounts before accounts on other Pixelfed servers', function () {
    Instance::query()->forceCreate(['domain' => 'big.example', 'software' => 'pixelfed']);
    $big = popularAccountsRemote('big.example', 'bigpop', 50000);
    $local = (string) User::where('username', 'localpop')->first()->profile_id;

    $ids = popularAccountsIds($this, $this->viewer);

    expect($ids)->toContain((string) $big->id)
        ->and(array_search($local, $ids, true))->toBeLessThan(array_search((string) $big->id, $ids, true))
        ->and(array_search((string) $this->other->id, $ids, true))->toBeGreaterThan(array_search((string) $big->id, $ids, true));
});

it('leaves out accounts on servers that are not Pixelfed', function () {
    Instance::query()->forceCreate(['domain' => 'mastodon.example', 'software' => 'mastodon']);
    $mastodon = popularAccountsRemote('mastodon.example', 'mastopop', 90000);
    $unknown = popularAccountsRemote('unknown.example', 'unknownpop', 80000);

    foreach (['v1.1', 'v1.2'] as $version) {
        expect(popularAccountsIds($this, $this->viewer, $version))
            ->not->toContain((string) $mastodon->id)
            ->not->toContain((string) $unknown->id)
            ->toContain((string) $this->other->id);
    }
});

it('pages through local and then Pixelfed accounts with the v2 cursor', function () {
    Passport::actingAs($this->viewer, ['read']);

    $expected = collect(PopularAccountsService::candidates((int) $this->viewer->profile_id))
        ->pluck('id')
        ->map(fn ($id) => (string) $id)
        ->all();

    $seen = [];
    $url = '/api/v1.2/discover/accounts/popular?limit=1';

    for ($page = 0; $url !== null && $page < 20; $page++) {
        $res = $this->getJson($url)->assertOk();
        $seen = [...$seen, ...collect($res->json())->pluck('id')->map(fn ($id) => (string) $id)->all()];
        $url = preg_match('/<([^>]+)>; rel="next"/', (string) $res->headers->get('Link'), $m) ? $m[1] : null;
    }

    expect($seen)->toBe($expected)
        ->and(array_search((string) $this->blocked->id, $seen, true))->toBeGreaterThan(array_search((string) User::where('username', 'localpop')->first()->profile_id, $seen, true));
});

it('leaves out soft-deleted accounts whose status was never marked', function () {
    $gone = User::factory()->create(['username' => 'gonepop']);
    $gone->refresh();
    $gone->profile->forceFill(['followers_count' => 999])->save();
    // Moderation deletions soft-delete the profile without marking its
    // status column, and the pool query reads the table directly.
    $gone->profile->delete();

    PopularAccountsService::forget();

    expect(collect(PopularAccountsService::pool())->pluck('id'))
        ->not->toContain((int) $gone->profile_id)
        ->and(popularAccountsIds($this, $this->viewer))
        ->not->toContain((string) $gone->profile_id);
});

it('drops an account deleted after the pool was cached', function () {
    $local = User::where('username', 'localpop')->first();

    expect(popularAccountsIds($this, $this->viewer))->toContain((string) $local->profile_id);
    expect(Cache::has(PopularAccountsService::POOL_KEY))->toBeTrue();

    $local->profile->forceFill(['status' => 'deleted', 'name' => 'deleted'])->save();
    AccountService::del($local->profile_id);

    expect(collect(PopularAccountsService::candidates((int) $this->viewer->profile_id))->pluck('id'))
        ->not->toContain((int) $local->profile_id)
        ->and(popularAccountsIds($this, $this->viewer))
        ->not->toContain((string) $local->profile_id)
        ->and(AccountService::get($local->profile_id, true))->toBeNull();
});
