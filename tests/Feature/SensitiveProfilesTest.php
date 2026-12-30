<?php

use App\Models\Media;
use App\Models\ModeratedProfile;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\AccountService;
use App\Services\DiscoverRankingService;
use App\Services\EmbedService;
use App\Services\PopularAccountsService;
use App\Services\PublicContentService;
use App\Services\SearchApiV2Service;
use App\Services\SensitiveProfileService;
use App\Services\StatusService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Redis::flushdb();
    Cache::flush();
    config([
        'instance.enable_cc' => false,
        'instance.restricted.enabled' => false,
        'instance.embed.post' => true,
        'instance.embed.profile' => true,
        'instance.discover.public' => false,
        'pixelfed.discover.remote' => false,
        'pixelfed.discover.window_days' => 14,
    ]);
});

afterEach(function () {
    Redis::flushdb();
});

function spUser(): User
{
    $user = User::factory()->create(['username' => 'nox'.fake()->unique()->numberBetween(100, 99999)]);
    $user->refresh();

    return $user;
}

function spPost(User $author, array $attrs = []): Status
{
    $status = Status::factory()->create(array_merge([
        'profile_id' => $author->profile_id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
    ], $attrs));

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $author->profile_id,
        'user_id' => $author->id,
        'media_path' => 'public/m/_v2/'.$author->profile_id.'/'.$status->id.'.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return $status;
}

function spLabel(User $user, array $labels = ['nudity', 'other'], ?string $note = 'Medical imagery'): array
{
    return SensitiveProfileService::set(Profile::query()->findOrFail($user->profile_id), $labels, $note);
}

it('lets an admin label a local account and puts the labels on the account', function () {
    $user = spUser();

    actingAsAdminApi();

    $this->putJson('/api/v1.2/admin/users/'.$user->id.'/sensitive-profile', ['labels' => ['violence', 'other'], 'note' => 'Medical imagery'])
        ->assertOk()
        ->assertJsonPath('flags.sensitive_profile.labels', ['violence', 'other'])
        ->assertJsonPath('flags.sensitive_profile.note', 'Medical imagery')
        ->assertJsonPath('flags.cw', true);

    expect(AccountService::get($user->profile_id)['sensitive_profile'])->toBe(['labels' => ['violence', 'other'], 'note' => 'Medical imagery'])
        ->and((bool) Profile::find($user->profile_id)->cw)->toBeTrue();
});

it('needs at least one label and a note for other', function () {
    $user = spUser();

    actingAsAdminApi();

    $this->putJson('/api/v1.2/admin/users/'.$user->id.'/sensitive-profile', ['labels' => []])->assertStatus(422);
    $this->putJson('/api/v1.2/admin/users/'.$user->id.'/sensitive-profile', ['labels' => ['other']])->assertStatus(422);
    $this->putJson('/api/v1.2/admin/users/'.$user->id.'/sensitive-profile', ['labels' => ['tea']])->assertStatus(422);
    $this->putJson('/api/v1.2/admin/users/'.$user->id.'/sensitive-profile', ['labels' => ['other'], 'note' => str_repeat('a', 41)])->assertStatus(422);

    expect(SensitiveProfileService::has($user->profile_id))->toBeFalse();
});

it('keeps the content warning while the label is set and removes the label', function () {
    $user = spUser();
    spLabel($user);

    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/users/'.$user->id.'/action', ['action' => 'uncw'])->assertStatus(422);

    $this->deleteJson('/api/v1.2/admin/users/'.$user->id.'/sensitive-profile')
        ->assertOk()
        ->assertJsonPath('flags.sensitive_profile', null);

    expect(AccountService::get($user->profile_id)['sensitive_profile'])->toBeNull();
});

it('shows logged out visitors a login wall with the labels', function () {
    $user = spUser();
    spLabel($user);

    $this->getJson('/api/v1.2/profiles/'.$user->username)
        ->assertForbidden()
        ->assertJsonPath('error', 'sensitive_profile')
        ->assertJsonPath('acct', $user->username)
        ->assertJsonPath('sensitive_profile.labels', ['nudity', 'other'])
        ->assertJsonPath('sensitive_profile.note', 'Medical imagery')
        ->assertJsonMissingPath('account');

    $this->getJson('/api/v1.2/profiles/'.$user->username.'/card')->assertForbidden();
    $this->getJson('/api/v1.2/public/accounts/'.$user->profile_id.'/statuses')->assertNotFound();
});

it('shows logged in viewers the profile with its labels', function () {
    $user = spUser();
    spLabel($user, ['sexual']);

    Passport::actingAs(spUser(), ['read']);

    $this->getJson('/api/v1.2/profiles/'.$user->username)
        ->assertOk()
        ->assertJsonPath('account.sensitive_profile.labels', ['sexual'])
        ->assertJsonPath('account.sensitive_profile.note', null);
});

it('walls off posts for logged out visitors and marks them sensitive for everyone', function () {
    $user = spUser();
    $post = spPost($user);
    $other = spPost(spUser());

    expect(StatusService::get($post->id, false)['sensitive'])->toBeFalse();

    spLabel($user);

    $this->getJson('/api/v1.2/public/statuses/'.$post->id)
        ->assertForbidden()
        ->assertJsonPath('error', 'sensitive_profile')
        ->assertJsonPath('acct', $user->username);
    $this->getJson('/api/v1.2/public/statuses/'.$other->id)->assertOk();

    expect(StatusService::get($post->id, false)['sensitive'])->toBeTrue()
        ->and(StatusService::get($other->id, false)['sensitive'])->toBeFalse()
        ->and(PublicContentService::status($post->id))->toBeNull()
        ->and(PublicContentService::status($post->id, false))->not->toBeNull();
});

it('opens everything back up when the label is removed', function () {
    $user = spUser();
    $post = spPost($user);
    spLabel($user);
    SensitiveProfileService::clear(Profile::find($user->profile_id));

    $this->getJson('/api/v1.2/profiles/'.$user->username)->assertOk();
    $this->getJson('/api/v1.2/public/statuses/'.$post->id)->assertOk();
});

it('keeps labeled accounts out of discover, popular accounts and search', function () {
    $labeled = spUser();
    $plain = spUser();
    $hidden = spPost($labeled, ['likes_count' => 40]);
    $shown = spPost($plain, ['likes_count' => 4]);
    $viewer = spUser();

    spLabel($labeled, ['violence'], null);
    DiscoverRankingService::rebuild();

    Passport::actingAs($viewer, ['read']);

    $ids = collect($this->getJson('/api/v1.2/discover/posts?feed=trending')->assertOk()->json('data'))->pluck('id')->map(fn ($id) => (string) $id)->all();

    expect($ids)->toContain((string) $shown->id)
        ->not->toContain((string) $hidden->id)
        ->and(collect(PopularAccountsService::candidates((int) $viewer->profile_id))->pluck('id')->all())
        ->not->toContain((int) $labeled->profile_id);

    $search = SearchApiV2Service::federated([
        'accounts' => [AccountService::get($labeled->profile_id), AccountService::get($plain->profile_id)],
        'statuses' => [StatusService::get($hidden->id, false), StatusService::get($shown->id, false)],
    ]);

    expect(collect($search['accounts'])->pluck('id')->all())->toBe([(string) $plain->profile_id])
        ->and(collect($search['statuses'])->pluck('id')->all())->toBe([(string) $shown->id]);
});

it('stops labeled profiles from being embedded', function () {
    $user = spUser();

    expect(EmbedService::allowed((int) $user->profile_id))->toBeTrue();

    spLabel($user);

    expect(EmbedService::allowed((int) $user->profile_id))->toBeFalse();
    $this->get('/'.$user->profile->username.'/embed')->assertNotFound();
});

it('lets an admin label a remote account from moderated profiles', function () {
    $remote = Profile::factory()->remote()->create([
        'username' => '@nox@remote.test',
        'domain' => 'remote.test',
        'remote_url' => 'https://remote.test/users/nox',
    ]);

    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/servers/profiles', [
        'account' => '@nox@remote.test',
        'blocked' => false,
        'sensitive' => false,
        'unlisted' => false,
        'sensitive_profile' => true,
        'labels' => ['nudity'],
    ])->assertCreated()
        ->assertJsonPath('sensitive', true)
        ->assertJsonPath('sensitive_profile.labels', ['nudity']);

    $rule = ModeratedProfile::query()->where('profile_id', $remote->id)->firstOrFail();

    expect((bool) $rule->is_nsfw)->toBeTrue()
        ->and(SensitiveProfileService::has($remote->id))->toBeTrue()
        ->and((bool) $remote->fresh()->cw)->toBeTrue();

    $this->patchJson('/api/v1.2/admin/servers/profiles/'.$rule->id, ['sensitive_profile' => false])
        ->assertOk()
        ->assertJsonPath('sensitive_profile', null);

    expect(SensitiveProfileService::has($remote->id))->toBeFalse();
});

it('refuses remote labels without a category', function () {
    Profile::factory()->remote()->create([
        'username' => '@mono@remote.test',
        'domain' => 'remote.test',
        'remote_url' => 'https://remote.test/users/mono',
    ]);

    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/servers/profiles', [
        'account' => '@mono@remote.test',
        'blocked' => false,
        'sensitive' => false,
        'unlisted' => false,
        'sensitive_profile' => true,
        'labels' => [],
    ])->assertStatus(422);
});
