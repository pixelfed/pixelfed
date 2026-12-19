<?php

use App\Models\Announcement;
use App\Models\AnnouncementResponse;
use App\Models\DiscoverSetting;
use App\Models\User;
use App\Services\AnnouncementService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config(['announcements.enabled' => true, 'instance.enable_cc' => false]);
    Announcement::query()->delete();
});

afterEach(function () {
    foreach ($this->annFiles ?? [] as $file) {
        @unlink($file);
    }
});

function annUser(array $attrs = []): User
{
    $user = User::factory()->create($attrs);
    $user->refresh();

    return $user;
}

function annEntry(array $overrides = []): array
{
    return array_merge([
        'key' => 'welcome',
        'title' => 'Welcome',
        'body' => 'Hello **there**.',
        'image' => null,
        'image_alt' => null,
        'accounts_created_before' => null,
        'starts_at' => null,
        'ends_at' => null,
        'buttons' => [
            ['label' => 'Keep Discover', 'action' => 'discover.show'],
            ['label' => 'Remove Discover', 'action' => 'dismiss'],
        ],
    ], $overrides);
}

function annSync(object $test, array $entries): array
{
    $file = tempnam(sys_get_temp_dir(), 'pfann');
    file_put_contents($file, json_encode(['announcements' => $entries]));
    $test->annFiles = [...($test->annFiles ?? []), $file];

    return AnnouncementService::sync($file);
}

it('loads announcements from the file and retires ones that were removed', function () {
    $first = annSync($this, [annEntry(), annEntry(['key' => 'second', 'title' => 'Second'])]);

    expect($first)->toMatchArray(['created' => 2, 'updated' => 0, 'retired' => 0, 'errors' => []])
        ->and(Announcement::query()->where('key', 'welcome')->value('title'))->toBe('Welcome');

    $second = annSync($this, [annEntry(['title' => 'Welcome back'])]);

    expect($second)->toMatchArray(['created' => 0, 'updated' => 1, 'retired' => 1])
        ->and(Announcement::query()->where('key', 'welcome')->value('title'))->toBe('Welcome back')
        ->and(Announcement::query()->where('key', 'second')->value('active'))->toBeFalse();
});

it('skips invalid announcements and keeps the rest', function () {
    $result = annSync($this, [
        annEntry(['key' => 'Bad Key']),
        annEntry(['key' => 'no-buttons', 'buttons' => []]),
        annEntry(['key' => 'bad-action', 'buttons' => [['label' => 'Go', 'action' => 'delete.account']]]),
        annEntry(['key' => 'bad-link', 'buttons' => [['label' => 'Go', 'action' => 'link', 'url' => 'javascript:alert(1)']]]),
        annEntry(['key' => 'missing-image', 'image' => 'nope.webp', 'image_alt' => 'Nothing']),
        annEntry(['key' => 'no-alt', 'image' => 'discover-in-search.webp']),
        annEntry(['key' => 'fine']),
        annEntry(['key' => 'fine', 'title' => 'Twice']),
    ]);

    expect(array_keys($result['errors']))->toBe(['Bad Key', 'no-buttons', 'bad-action', 'bad-link', 'missing-image', 'no-alt', 'fine'])
        ->and(Announcement::query()->pluck('key')->all())->toBe(['fine']);
});

it('ships a valid announcements file', function () {
    expect(AnnouncementService::sync()['errors'])->toBe([]);
});

it('shows the next announcement to accounts old enough to see it', function () {
    annSync($this, [annEntry(['accounts_created_before' => '2026-06-01T00:00:00Z'])]);

    $old = annUser(['created_at' => Carbon::parse('2026-01-01')]);
    $new = annUser(['created_at' => Carbon::parse('2026-07-01')]);

    Passport::actingAs($old, ['read', 'write']);
    $this->getJson('/api/v1.2/announcements/next')
        ->assertOk()
        ->assertJsonPath('announcement.title', 'Welcome')
        ->assertJsonPath('announcement.body', '<p>Hello <strong>there</strong>.</p>')
        ->assertJsonPath('announcement.buttons.0', ['label' => 'Keep Discover', 'action' => 'discover.show', 'url' => null, 'style' => 'primary'])
        ->assertJsonPath('announcement.buttons.1.style', 'plain');

    Passport::actingAs($new, ['read', 'write']);
    $this->getJson('/api/v1.2/announcements/next')->assertOk()->assertExactJson(['announcement' => null]);
});

it('respects the start and end dates', function () {
    annSync($this, [
        annEntry(['key' => 'later', 'starts_at' => now()->addDay()->toIso8601String()]),
        annEntry(['key' => 'over', 'ends_at' => now()->subDay()->toIso8601String()]),
    ]);

    Passport::actingAs(annUser(), ['read', 'write']);

    $this->getJson('/api/v1.2/announcements/next')->assertOk()->assertExactJson(['announcement' => null]);
});

it('keeps Discover in the navigation and moves on to the next announcement', function () {
    annSync($this, [annEntry(), annEntry(['key' => 'second', 'title' => 'Second'])]);
    $user = annUser();
    Passport::actingAs($user, ['read', 'write']);

    $id = $this->getJson('/api/v1.2/announcements/next')->json('announcement.id');

    $this->postJson("/api/v1.2/announcements/{$id}/respond", ['button' => 0])
        ->assertOk()
        ->assertExactJson(['action' => 'discover.show', 'url' => null, 'discover_in_nav' => true]);

    expect(DiscoverSetting::query()->where('profile_id', $user->profile_id)->value('in_navigation'))->toBeTrue()
        ->and(AnnouncementResponse::query()->where('user_id', $user->id)->value('action'))->toBe('discover.show');

    $this->getJson('/api/v1.2/announcements/next')->assertJsonPath('announcement.title', 'Second');
    $this->postJson("/api/v1.2/announcements/{$id}/respond", ['button' => 1])->assertStatus(409);
});

it('removes Discover with the plain button', function () {
    annSync($this, [annEntry()]);
    $user = annUser();
    Passport::actingAs($user, ['read', 'write']);
    $id = $this->getJson('/api/v1.2/announcements/next')->json('announcement.id');

    $this->postJson("/api/v1.2/announcements/{$id}/respond", ['button' => 1])
        ->assertOk()
        ->assertExactJson(['action' => 'dismiss', 'url' => null, 'discover_in_nav' => false]);

    $this->getJson('/api/v1.2/announcements/next')->assertExactJson(['announcement' => null]);
});

it('returns the address for a link button', function () {
    annSync($this, [annEntry(['buttons' => [['label' => 'Read more', 'action' => 'link', 'url' => '/site/help']]])]);
    Passport::actingAs(annUser(), ['read', 'write']);
    $id = $this->getJson('/api/v1.2/announcements/next')->json('announcement.id');

    $this->postJson("/api/v1.2/announcements/{$id}/respond", ['button' => 0])->assertOk()->assertJsonPath('url', '/site/help');
});

it('refuses buttons and announcements that do not exist', function () {
    annSync($this, [annEntry(['buttons' => [['label' => 'OK', 'action' => 'dismiss']]])]);
    Passport::actingAs(annUser(), ['read', 'write']);
    $id = $this->getJson('/api/v1.2/announcements/next')->json('announcement.id');

    $this->postJson("/api/v1.2/announcements/{$id}/respond", ['button' => 1])->assertStatus(422);
    $this->postJson("/api/v1.2/announcements/{$id}/respond", ['button' => 2])->assertStatus(422);
    $this->postJson('/api/v1.2/announcements/999999/respond', ['button' => 0])->assertNotFound();
});

it('does not let accounts answer announcements they cannot see', function () {
    annSync($this, [annEntry(['accounts_created_before' => '2026-06-01T00:00:00Z'])]);
    $id = Announcement::query()->value('id');
    Passport::actingAs(annUser(['created_at' => Carbon::parse('2026-07-01')]), ['read', 'write']);

    $this->postJson("/api/v1.2/announcements/{$id}/respond", ['button' => 0])->assertNotFound();
});

it('renders only simple markdown', function () {
    $html = AnnouncementService::renderBody("Hi <script>alert(1)</script> [bad](javascript:alert(1)) [site](https://example.com)\n\n![img](https://example.com/a.png)");

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('javascript:')
        ->and($html)->not->toContain('<img')
        ->and($html)->toContain('href="https://example.com"')
        ->and($html)->toContain('target="_blank"')
        ->and($html)->toContain('noopener');
});

it('shows nothing when announcements are turned off', function () {
    annSync($this, [annEntry()]);
    config(['announcements.enabled' => false]);
    Passport::actingAs(annUser(), ['read', 'write']);

    $this->getJson('/api/v1.2/announcements/next')->assertOk()->assertExactJson(['announcement' => null]);
});

it('needs a signed in account', function () {
    $this->getJson('/api/v1.2/announcements/next')->assertUnauthorized();
});

it('shares whether Discover is in the navigation', function () {
    $user = annUser();
    Passport::actingAs($user, ['read', 'write']);

    $this->getJson('/api/v1/accounts/verify_credentials?_pe=1')->assertOk()->assertJsonPath('discover_in_nav', false);
    $this->patchJson('/api/v1.2/discover/settings', ['in_navigation' => true])->assertOk()->assertJsonPath('in_navigation', true);
    $this->getJson('/api/v1/accounts/verify_credentials?_pe=1')->assertOk()->assertJsonPath('discover_in_nav', true);
});
