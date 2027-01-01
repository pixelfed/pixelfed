<?php

require_once dirname(__DIR__, 2).'/Support/ImageFixtures.php';

use App\Models\ConfigCache;
use App\Models\User;
use App\Services\ConfigCacheService;
use App\Services\InstanceService;
use App\Services\ServerBannerService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    Storage::fake();
    config(['instance.enable_cc' => true]);
    $admin = User::factory()->create(['is_admin' => true]);
    Passport::actingAs($admin, ['admin:read', 'admin:write']);
});

it('shows the banner visitors see in settings and the directory', function () {
    ConfigCacheService::put('app.banner_image', 'https://example.test/storage/headers/old.jpg');

    $this->getJson('/api/v1.2/admin/settings')
        ->assertOk()
        ->assertJsonPath('banner', 'https://example.test/storage/headers/old.jpg');

    $this->getJson('/api/v1.2/admin/directory')
        ->assertOk()
        ->assertJsonPath('banner', 'https://example.test/storage/headers/old.jpg');
});

it('uploads a banner and drops the old one', function () {
    Storage::put('public/headers/old.jpg', 'old');
    Storage::put('public/headers/default.jpg', 'default');
    ConfigCacheService::put('app.banner_image', url(Storage::url('public/headers/old.jpg')));
    ConfigCacheService::put('instance.banner.blurhash', 'stale');
    Cache::put('api:v1:instance-data-response-v1', ['thumbnail' => 'old'], 600);
    Cache::put('api:v2:instance-data-response-v2', ['thumbnail' => 'old'], 600);
    Cache::put(InstanceService::CACHE_KEY_BANNER_BLURHASH, 'stale', 600);

    $response = $this->post('/api/v1.2/admin/settings/banner', [
        'banner' => fixtureUpload('banner.jpg', 1500, 500),
    ], ['Accept' => 'application/json'])->assertOk();

    $stored = json_decode(ConfigCache::whereK('pixelfed.directory')->value('v'), true);

    expect($response->json('banner'))->toBe(ServerBannerService::url())
        ->and(ServerBannerService::url())->not->toBeNull()
        ->and($stored['banner_image'])->toStartWith('public/headers/')
        ->and(Storage::exists($stored['banner_image']))->toBeTrue()
        ->and(Storage::exists('public/headers/old.jpg'))->toBeFalse()
        ->and(Storage::exists('public/headers/default.jpg'))->toBeTrue()
        ->and(config_cache('instance.banner.blurhash'))->toBeEmpty()
        ->and(Cache::has('api:v1:instance-data-response-v1'))->toBeFalse()
        ->and(Cache::has('api:v2:instance-data-response-v2'))->toBeFalse()
        ->and(Cache::has(InstanceService::CACHE_KEY_BANNER_BLURHASH))->toBeFalse();
});

it('rejects a banner that is too small', function () {
    $this->post('/api/v1.2/admin/settings/banner', [
        'banner' => fixtureUpload('banner.jpg', 800, 300),
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('banner');

    expect(ServerBannerService::url())->toBeNull();
});

it('removes an old banner that only the server settings know about', function () {
    Storage::put('public/headers/old.jpg', 'old');
    Storage::put('public/headers/default.jpg', 'default');
    ConfigCacheService::put('app.banner_image', url(Storage::url('public/headers/old.jpg')));

    $this->deleteJson('/api/v1.2/admin/settings/banner')
        ->assertOk()
        ->assertJsonPath('banner', null);

    $stored = json_decode(ConfigCache::whereK('pixelfed.directory')->value('v'), true);

    expect(ServerBannerService::url())->toBeNull()
        ->and(config_cache('app.banner_image'))->toEndWith('headers/default.jpg')
        ->and($stored['banner_image'])->toBe('public/headers/default.jpg')
        ->and(Storage::exists('public/headers/old.jpg'))->toBeFalse()
        ->and(Storage::exists('public/headers/default.jpg'))->toBeTrue();
});

it('keeps the rest of the directory listing when the banner changes', function () {
    ConfigCache::create([
        'k' => 'pixelfed.directory',
        'v' => json_encode(['banner_image' => 'public/headers/custom.jpg', 'summary' => 'Photos']),
    ]);

    $this->deleteJson('/api/v1.2/admin/settings/banner')->assertOk();

    $stored = ConfigCache::whereK('pixelfed.directory')->value('v');
    $cached = Cache::get(ConfigCacheService::CACHE_KEY.'pixelfed.directory');

    expect($stored)->toBeString()
        ->and(json_decode($stored, true))->not->toHaveKeys(['id', 'k', 'metadata'])
        ->and(json_decode($stored, true)['summary'])->toBe('Photos')
        ->and($cached)->toBeString();
});

it('no longer takes banner uploads on the directory page', function () {
    expect($this->deleteJson('/api/v1.2/admin/directory/banner')->status())->toBeIn([404, 405]);
});
