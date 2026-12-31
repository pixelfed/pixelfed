<?php

use App\Http\Controllers\PixelfedDirectoryController;
use App\Models\ConfigCache;
use App\Models\Media;
use App\Models\Status;
use App\Models\User;
use App\Services\ConfigCacheService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    Cache::flush();
    config(['instance.enable_cc' => true]);
    Http::preventStrayRequests();
});

function dsDirectory(mixed $answer): void
{
    Http::fake([
        '*/directory/check-submission' => Http::response(['active_submission' => false, 'pending_submission' => false]),
        '*/directory/submission' => $answer,
    ]);
}

function dsSent(): array
{
    return Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/directory/submission'))->sole()[0]->data();
}

function dsAdmin(): User
{
    $user = User::factory()->create();
    $user->refresh();
    $user->forceFill(['is_admin' => true, '2fa_enabled' => true])->save();
    $user->profile->forceFill(['is_private' => false])->save();

    Passport::actingAs($user, ['admin:read', 'admin:write']);

    return $user;
}

function dsReady(User $admin, array $with = []): void
{
    $posts = collect(range(1, 3))->map(function ($i) use ($admin) {
        $status = Status::factory()->create(['profile_id' => $admin->profile_id, 'type' => 'photo', 'scope' => 'public', 'visibility' => 'public', 'local' => true]);
        Media::create(['status_id' => $status->id, 'profile_id' => $admin->profile_id, 'user_id' => $admin->id, 'media_path' => "public/test/{$i}.jpg", 'mime' => 'image/jpeg', 'order' => 1]);

        return (string) $status->id;
    });

    $settings = [
        'pixelfed.media_types' => 'image/jpeg,image/png',
        'pixelfed.image_quality' => 80,
        'pixelfed.optimize_image' => true,
        'pixelfed.max_photo_size' => 30000,
        'pixelfed.max_caption_length' => 1000,
        'pixelfed.max_altext_length' => 2000,
        'pixelfed.enforce_account_limit' => true,
        'pixelfed.max_account_size' => 2000000,
        'pixelfed.max_album_length' => 10,
        'pixelfed.account_deletion' => true,
        'pixelfed.open_registration' => true,
        'instance.curated_registration.enabled' => false,
        'federation.activitypub.enabled' => true,
        'pixelfed.oauth_enabled' => true,
        'app.rules' => json_encode(['Be kind.']),
        ...$with,
    ];

    foreach ($settings as $key => $value) {
        config([$key => $value]);
        ConfigCache::updateOrCreate(['k' => $key], ['v' => $value === false ? '' : (string) $value]);
    }

    test()->putJson('/api/v1.2/admin/directory', [
        'summary' => 'A friendly server for photographers.',
        'topics' => ['Film'],
        'languages' => ['en'],
        'location' => 'Canada',
        'contact_email' => 'admin@example.org',
        'admin' => (string) $admin->id,
        'privacy_pledge' => true,
        'show_users' => true,
        'show_registration' => true,
        'posts' => $posts->all(),
    ])->assertOk();
}

it('sends the account of the admin picked on the screen', function () {
    dsDirectory(Http::response(['status' => 'received', 'pending' => true]));
    $admin = dsAdmin();
    dsReady($admin);

    expect((string) $admin->profile_id)->not->toBe((string) $admin->id);
    $this->getJson('/api/v1.2/admin/directory')->assertOk()->assertJsonPath('eligible', true);
    $this->postJson('/api/v1.2/admin/directory/submit')->assertOk();

    $sent = dsSent();
    expect($sent['admin']['id'])->toBe((string) $admin->profile_id)
        ->and($sent['is_eligible'])->toBeTrue()
        ->and($sent['_sk'])->toBe(config_cache('pixelfed.directory.submission-key'));
});

it('still reads a profile id saved by the old screen', function () {
    dsDirectory(Http::response([]));
    $admin = dsAdmin();
    dsReady($admin);
    $listing = json_decode(ConfigCache::where('k', 'pixelfed.directory')->value('v'), true);
    ConfigCacheService::put('pixelfed.directory', json_encode(['admin' => (string) $admin->profile_id] + $listing));

    expect((new PixelfedDirectoryController)->buildListing()['admin']['id'])->toBe((string) $admin->profile_id);
});

it('shows why pixelfed.org refused and keeps the key it already has', function () {
    dsDirectory(Http::response(['message' => 'This server is not ready to be listed yet.', 'errors' => ['listing' => ['Pixelfed 0.14.0: The minimum is 0.15.2.', 'Location: missing']]], 422));
    dsReady(dsAdmin());
    ConfigCacheService::put('pixelfed.directory.submission-key', 'the-key-pixelfed-org-has');

    $this->postJson('/api/v1.2/admin/directory/submit')->assertStatus(422)
        ->assertJsonPath('error', 'pixelfed.org did not take the listing. Pixelfed 0.14.0: The minimum is 0.15.2. · Location: missing');

    expect(config_cache('pixelfed.directory.submission-key'))->toBe('the-key-pixelfed-org-has');
});

it('never answers with a status Cloudflare replaces', function (mixed $answer, int $status, string $text) {
    dsDirectory($answer);
    dsReady(dsAdmin());

    $response = $this->postJson('/api/v1.2/admin/directory/submit')->assertStatus($status);
    expect($response->json('error'))->toContain($text);
})->with([
    'refused with a message' => [fn () => Http::response(['message' => 'We could not confirm this listing.'], 422), 422, 'We could not confirm this listing.'],
    'blocked by a firewall' => [fn () => Http::response('<html>', 403), 422, 'HTTP 403'],
    'too many tries' => [fn () => Http::response(['message' => 'Too Many Attempts.'], 429), 422, 'Wait a minute'],
    'bad gateway' => [fn () => Http::response('<html>', 502), 503, 'HTTP 502'],
    'no answer' => [fn () => Http::failedConnection(), 503, 'did not answer'],
]);

it('asks for the config cache before anything is sent', function () {
    dsDirectory(Http::response([]));
    dsReady(dsAdmin());
    config(['instance.enable_cc' => false]);

    $response = $this->postJson('/api/v1.2/admin/directory/submit')->assertStatus(422);
    expect($response->json('error'))->toContain('ENABLE_CONFIG_CACHE');
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/directory/submission'));
});

it('agrees with the checklist when a limit is not enforced', function () {
    dsDirectory(Http::response([]));
    $admin = dsAdmin();
    dsReady($admin, ['pixelfed.enforce_account_limit' => false, 'pixelfed.max_account_size' => 500, 'pixelfed.optimize_image' => false, 'pixelfed.image_quality' => 40]);

    $this->getJson('/api/v1.2/admin/directory')->assertOk()->assertJsonPath('eligible', true);
    expect((new PixelfedDirectoryController)->buildListing()['is_eligible'])->toBeTrue();
});

it('needs server rules, like pixelfed.org does', function () {
    dsDirectory(Http::response([]));
    dsReady(dsAdmin(), ['app.rules' => '[]']);

    $this->postJson('/api/v1.2/admin/directory/submit')->assertStatus(422)->assertJsonPath('error', 'Not ready to list yet: server rules.');
});

it('leaves out a testimonial whose account is gone', function () {
    dsDirectory(Http::response([]));
    $admin = dsAdmin();
    dsReady($admin);
    ConfigCacheService::put('pixelfed.directory.testimonials', json_encode([
        ['profile_id' => '1', 'username' => 'gone', 'body' => 'I left.'],
        ['profile_id' => (string) $admin->profile_id, 'username' => $admin->username, 'body' => 'Lovely place.'],
    ]));

    $this->postJson('/api/v1.2/admin/directory/submit')->assertOk();
    expect(collect(dsSent()['testimonials'])->pluck('body')->all())->toBe(['Lovely place.']);
});
