<?php

use App\Jobs\AdminPipeline\RefreshAdminOverview;
use App\Jobs\AdminPipeline\RefreshAdminStorage;
use App\Models\User;
use App\Services\Admin\AdminOverviewService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $admin = User::factory()->create(['is_admin' => true]);
    Passport::actingAs($admin, ['admin:read', 'admin:write']);
});

function overviewMedia(?int $userId, int $size, bool $deleted = false): void
{
    DB::table('media')->insert([
        'user_id' => $userId,
        'profile_id' => $userId ?? 99,
        'media_path' => 'public/m/'.Str::random(12).'.jpg',
        'size' => $size,
        'created_at' => now(),
        'updated_at' => now(),
        'deleted_at' => $deleted ? now() : null,
    ]);
}

function overviewFailedJob(CarbonInterface $at): void
{
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'redis',
        'queue' => 'default',
        'payload' => '{}',
        'exception' => 'Failed',
        'failed_at' => $at,
    ]);
}

it('answers right away and refreshes in the background', function () {
    Queue::fake();

    $this->getJson('/api/v1.2/admin/overview')
        ->assertOk()
        ->assertJsonPath('updated_at', null)
        ->assertJsonPath('refreshing', true)
        ->assertJsonPath('people', null)
        ->assertJsonPath('storage', null)
        ->assertJsonPath('server.version', (string) config('pixelfed.version'));

    $this->getJson('/api/v1.2/admin/overview')->assertOk();

    Queue::assertPushed(RefreshAdminOverview::class, 1);
    Queue::assertPushed(RefreshAdminStorage::class, 1);
});

it('fills in the numbers once the refresh has run', function () {
    User::factory()->count(2)->create();

    $this->getJson('/api/v1.2/admin/overview')
        ->assertOk()
        ->assertJsonPath('refreshing', false)
        ->assertJsonPath('people.total', User::whereNull('status')->count())
        ->assertJsonPath('storage.local', 0)
        ->assertJsonPath('storage.remote', 0);

    expect($this->getJson('/api/v1.2/admin/overview')->json('updated_at'))->not->toBeNull();
});

it('keeps showing the last numbers while they refresh', function () {
    AdminOverviewService::buildSections();
    Queue::fake();
    AdminOverviewService::forgetSections();

    $response = $this->getJson('/api/v1.2/admin/overview')->assertOk();

    expect($response->json('people'))->not->toBeNull()
        ->and($response->json('refreshing'))->toBeTrue();

    Queue::assertPushed(RefreshAdminOverview::class, 1);
});

it('adds up media sizes from the media table', function () {
    overviewMedia(1, 1000);
    overviewMedia(1, 250);
    overviewMedia(null, 500);
    overviewMedia(1, 300, true);

    expect(AdminOverviewService::scanStorage())->toBeTrue();

    Queue::fake();

    $this->getJson('/api/v1.2/admin/overview')
        ->assertOk()
        ->assertJsonPath('storage.local', 1250)
        ->assertJsonPath('storage.remote', 500);

    Queue::assertNotPushed(RefreshAdminStorage::class);
});

it('counts failed jobs from the last hour', function () {
    overviewFailedJob(now()->subHours(3));
    overviewFailedJob(now()->subMinutes(20));
    overviewFailedJob(now()->subMinutes(5));

    AdminOverviewService::buildSections();
    Queue::fake();

    $this->getJson('/api/v1.2/admin/overview')
        ->assertOk()
        ->assertJsonPath('queues.failed', 2)
        ->assertJsonPath('queues.failed_capped', false);
});
