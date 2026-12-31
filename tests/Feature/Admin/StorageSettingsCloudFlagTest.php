<?php

use App\Models\ConfigCache;
use App\Services\ConfigCacheService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

// Read the persisted config_cache row directly so the assertion does not
// depend on ConfigCacheService::get's enable_cc fallthrough behavior.
function storedCloudStorage(): ?string
{
    return ConfigCache::whereK('pixelfed.cloud_storage')->value('v');
}

uses(LazilyRefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Admin storage settings must not flip cloud_storage before verification
|--------------------------------------------------------------------------
|
| The flag must only flip to true once the cloud
| disk is actually configured.
|
*/

beforeEach(function () {
    config(['instance.enable_cc' => false]);
    config(['filesystems.cloud' => 's3']);
    ConfigCacheService::put('pixelfed.cloud_storage', false);
});

it('does not enable cloud_storage when the cloud disk is not configured', function () {
    // s3 disk has no key/secret -> not cloud-ready.
    config(['filesystems.disks.s3.key' => null]);
    config(['filesystems.disks.s3.secret' => null]);

    actingAsAdminApi();
    $this->putJson('/api/v1.2/admin/settings', ['storage' => ['primary' => 'cloud']])->assertUnprocessable();
    // The flag must NOT have been flipped to true (stays at seeded false).
    expect(filter_var(storedCloudStorage(), FILTER_VALIDATE_BOOLEAN))->toBeFalse();
});

it('enables cloud_storage when the cloud disk is configured', function () {
    config(['filesystems.disks.s3.key' => 'AKIAKEY']);
    config(['filesystems.disks.s3.secret' => 'shhh-secret']);

    actingAsAdminApi();
    $this->putJson('/api/v1.2/admin/settings', ['storage' => ['primary' => 'cloud']])->assertOk();

    expect(filter_var(storedCloudStorage(), FILTER_VALIDATE_BOOLEAN))->toBeTrue();
});

it('disables cloud_storage when switching to local', function () {
    ConfigCacheService::put('pixelfed.cloud_storage', true);
    config(['pixelfed.cloud_storage' => true]);

    actingAsAdminApi();
    $this->putJson('/api/v1.2/admin/settings', ['storage' => ['primary' => 'local']])->assertOk();

    expect(filter_var(storedCloudStorage(), FILTER_VALIDATE_BOOLEAN))->toBeFalse();
});
