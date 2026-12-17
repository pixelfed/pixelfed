<?php

use App\Models\ConfigCache;
use App\Models\User;
use App\Services\ConfigCacheService;
use App\Services\LandingContentService;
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

it('shows the header visitors see even when the directory listing has none', function () {
    ConfigCacheService::put('app.banner_image', 'https://example.test/storage/headers/old.jpg');

    $this->getJson('/api/v1.2/admin/directory')
        ->assertOk()
        ->assertJsonPath('banner', 'https://example.test/storage/headers/old.jpg');
});

it('removes an old header that only the server settings know about', function () {
    Storage::put('public/headers/old.jpg', 'old');
    Storage::put('public/headers/default.jpg', 'default');
    ConfigCacheService::put('app.banner_image', url(Storage::url('public/headers/old.jpg')));

    $this->deleteJson('/api/v1.2/admin/directory/banner')
        ->assertOk()
        ->assertJsonPath('banner', null);

    $stored = json_decode(ConfigCache::whereK('pixelfed.directory')->value('v'), true);

    expect(LandingContentService::banner())->toBeNull()
        ->and(config_cache('app.banner_image'))->toEndWith('headers/default.jpg')
        ->and($stored['banner_image'])->toBe('public/headers/default.jpg')
        ->and(Storage::exists('public/headers/old.jpg'))->toBeFalse()
        ->and(Storage::exists('public/headers/default.jpg'))->toBeTrue();
});

it('stores the directory listing as a JSON string', function () {
    ConfigCache::create([
        'k' => 'pixelfed.directory',
        'v' => json_encode(['banner_image' => 'public/headers/custom.jpg', 'summary' => 'Photos']),
    ]);

    $this->deleteJson('/api/v1.2/admin/directory/banner')->assertOk();

    $stored = ConfigCache::whereK('pixelfed.directory')->value('v');
    $cached = Cache::get(ConfigCacheService::CACHE_KEY.'pixelfed.directory');

    expect($stored)->toBeString()
        ->and(json_decode($stored, true))->not->toHaveKeys(['id', 'k', 'metadata'])
        ->and(json_decode($stored, true)['summary'])->toBe('Photos')
        ->and($cached)->toBeString();
});
