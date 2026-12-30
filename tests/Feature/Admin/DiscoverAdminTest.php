<?php

use App\Jobs\DiscoverPipeline\BuildDiscoverForYou;
use App\Jobs\DiscoverPipeline\RankDiscover;
use App\Models\ConfigCache;
use App\Models\DiscoverCategory;
use App\Models\DiscoverFeedback;
use App\Models\DiscoverRemoval;
use App\Models\DiscoverSetting;
use App\Models\Media;
use App\Models\Profile;
use App\Models\StaffRole;
use App\Models\Status;
use App\Models\User;
use App\Services\Admin\StaffService;
use App\Services\ConfigCacheService;
use App\Services\DiscoverFeedService;
use App\Services\DiscoverRankingService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    Cache::flush();
    config([
        'instance.enable_cc' => false,
        'instance.restricted.enabled' => false,
        'instance.discover.public' => false,
        'pixelfed.discover.remote' => false,
        'pixelfed.discover.window_days' => 14,
        'pixelfed.discover.personalize' => true,
    ]);
});

afterEach(function () {
    Redis::flushdb();
});

function daUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function daStaff(array $areas): User
{
    $user = daUser();
    $role = StaffRole::create(['slug' => 'da-'.implode('-', $areas), 'name' => 'Discover', 'permissions' => $areas, 'is_system' => false]);
    $role->users()->attach($user->id);
    StaffService::forget($user->id);
    Passport::actingAs($user, ['admin:read', 'admin:write']);

    return $user;
}

function daPost(User $author, array $attrs = []): Status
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

function daFeedIds(User $viewer): array
{
    Passport::actingAs($viewer, ['read']);

    return array_map(fn (array $status) => (string) $status['id'], test()->getJson('/api/v1.2/discover/posts')->assertOk()->json('data'));
}

it('shows list health, people, hides, removals and the most hidden accounts', function () {
    $spammer = daUser();
    $spam = daPost($spammer);
    daPost(daUser());
    DiscoverRankingService::rebuild();

    $viewers = collect(range(1, 3))->map(fn () => daUser());
    foreach ($viewers as $viewer) {
        DiscoverFeedService::hide((int) $viewer->profile_id, (int) $spam->id, (int) $spammer->profile_id, DiscoverFeedback::KIND_AUTHOR);
    }
    DiscoverFeedService::hide((int) $viewers[0]->profile_id, (int) $spam->id, (int) $spammer->profile_id, DiscoverFeedback::KIND_POST);
    DiscoverSetting::create(['profile_id' => $viewers[0]->profile_id, 'personalized' => true, 'personal_at' => now()]);
    DiscoverSetting::create(['profile_id' => $viewers[1]->profile_id, 'personalized' => true]);
    DiscoverSetting::create(['profile_id' => $viewers[2]->profile_id, 'personalized' => false]);
    DiscoverRemoval::create(['kind' => 'post', 'target_id' => 1, 'created_at' => now()]);

    actingAsAdminApi();

    $res = $this->getJson('/api/v1.2/admin/discover')->assertOk();

    expect($res->json('lists.for_you'))->toBe(2)
        ->and($res->json('lists.built_at'))->not->toBeNull()
        ->and($res->json('people'))->toBe(['personalizing' => 2, 'turned_off' => 1, 'getting_picks' => 1])
        ->and($res->json('hides'))->toBe(['not_interested' => 1, 'show_fewer' => 3])
        ->and($res->json('removed'))->toBe(['posts' => 1, 'accounts' => 0])
        ->and($res->json('hidden.0.account.id'))->toBe((string) $spammer->profile_id)
        ->and($res->json('hidden.0.hidden_by'))->toBe(3)
        ->and($res->json('hidden.0.not_interested'))->toBe(1)
        ->and($res->json('hidden.0.show_fewer'))->toBe(3)
        ->and($res->json('hidden.0.new'))->toBeTrue()
        ->and($res->json('hidden.0.removal_id'))->toBeNull()
        ->and($res->json('settings.window_days'))->toBe(14);
});

it('needs the Discover permission, while categories also accept Hashtags', function () {
    daStaff(['hashtags']);

    $this->getJson('/api/v1.2/admin/discover')->assertForbidden();
    $this->getJson('/api/v1.2/admin/hashtags/categories')->assertOk();

    daStaff(['discover']);

    $this->getJson('/api/v1.2/admin/discover')->assertOk();
    $this->getJson('/api/v1.2/admin/hashtags/categories')->assertOk();
    $this->getJson('/api/v1.2/admin/hashtags')->assertForbidden();
});

it('removes a post from Discover and puts it back', function () {
    $viewer = daUser();
    $post = daPost(daUser());
    $kept = daPost(daUser());

    expect(daFeedIds($viewer))->toContain((string) $post->id);

    $admin = actingAsAdminApi();

    $removal = $this->postJson('/api/v1.2/admin/discover/removals', ['kind' => 'post', 'id' => $post->id, 'note' => 'Reposted stock photo'])
        ->assertCreated()
        ->assertJsonPath('kind', 'post')
        ->assertJsonPath('note', 'Reposted stock photo')
        ->assertJsonPath('removed_by.id', (string) $admin->profile_id)
        ->json('id');

    expect(daFeedIds($viewer))->toBe([(string) $kept->id])
        ->and(DiscoverRankingService::rebuild()['for_you'])->not->toContain($post->id);

    actingAsAdminApi($admin);
    $this->deleteJson('/api/v1.2/admin/discover/removals/'.$removal)->assertOk();

    expect(DiscoverRemoval::query()->count())->toBe(0)
        ->and(daFeedIds($viewer))->toContain((string) $post->id);
});

it('keeps an account out of Discover and lists it with the note', function () {
    $viewer = daUser();
    $spammer = daUser();
    daPost($spammer);
    $kept = daPost(daUser());
    DiscoverFeedService::hide((int) $viewer->profile_id, (int) $kept->id, (int) $spammer->profile_id, DiscoverFeedback::KIND_AUTHOR);

    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/discover/removals', ['kind' => 'account', 'id' => $spammer->profile_id, 'note' => 'Spam'])->assertCreated();
    $this->postJson('/api/v1.2/admin/discover/removals', ['kind' => 'account', 'id' => $spammer->profile_id])->assertOk();

    $list = $this->getJson('/api/v1.2/admin/discover/removals?kind=account')->assertOk();

    expect($list->json('data'))->toHaveCount(1)
        ->and($list->json('data.0.account.id'))->toBe((string) $spammer->profile_id)
        ->and($list->json('data.0.note'))->toBe('Spam')
        ->and($this->getJson('/api/v1.2/admin/discover')->json('hidden.0.removal_id'))->toBe($list->json('data.0.id'))
        ->and(daFeedIds(daUser()))->toBe([(string) $kept->id]);
});

it('previews Discover as a guest would see it, even when guests are kept out', function () {
    $post = daPost(daUser());
    $category = DiscoverCategory::create(['name' => 'Empty', 'slug' => 'empty', 'active' => true, 'order' => 1]);

    $this->getJson('/api/v1.2/discover/posts')->assertForbidden();

    actingAsAdminApi();

    $res = $this->getJson('/api/v1.2/admin/discover/preview')->assertOk();

    expect($res->json('data.0.id'))->toBe((string) $post->id)
        ->and($res->json('meta.feed'))->toBe('for_you')
        ->and($res->json('categories'))->toBe([])
        ->and($category->url())->toEndWith('/discover?feed=empty');

    $this->getJson('/api/v1.2/admin/discover/preview?feed=nope')->assertNotFound();
});

it('saves the settings to the config cache', function () {
    config(['instance.enable_cc' => true]);
    $post = daPost(daUser());
    $viewer = daUser();

    actingAsAdminApi();

    $this->putJson('/api/v1.2/admin/discover/settings', ['window_days' => 5])->assertStatus(422);

    $this->putJson('/api/v1.2/admin/discover/settings', ['public' => true, 'remote' => true, 'personalize' => false, 'window_days' => 30])
        ->assertOk()
        ->assertJsonPath('public', true)
        ->assertJsonPath('remote', true)
        ->assertJsonPath('personalize', false)
        ->assertJsonPath('window_days', 30)
        ->assertJsonPath('editable', true);

    expect(ConfigCache::query()->where('k', 'pixelfed.discover.window_days')->value('v'))->toBe('30')
        ->and(DiscoverRankingService::windowDays())->toBe(30)
        ->and(DiscoverRankingService::includesRemote())->toBeTrue();

    Bus::fake([BuildDiscoverForYou::class]);
    Passport::actingAs($viewer, ['read']);

    $this->getJson('/api/v1.2/discover')->assertOk()
        ->assertJsonPath('state', 'off')
        ->assertJsonPath('settings.available', false);

    Bus::assertNotDispatched(BuildDiscoverForYou::class);

    expect((bool) config_cache('instance.discover.public'))->toBeTrue()
        ->and($this->getJson('/api/v1.2/discover/posts')->assertOk()->json('data.0.id'))->toBe((string) $post->id);
});

it('ranks the lists on demand', function () {
    Bus::fake([RankDiscover::class]);

    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/discover/rank')->assertStatus(202)->assertJsonPath('queued', true);

    Bus::assertDispatched(RankDiscover::class);
});

it('redirects old category links to the Discover page', function () {
    $this->get('/discover/c/film')->assertRedirect('/discover?feed=film');
});

it('refuses to remove things that do not exist', function () {
    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/discover/removals', ['kind' => 'post', 'id' => 999999])->assertNotFound();
    $this->postJson('/api/v1.2/admin/discover/removals', ['kind' => 'account', 'id' => Profile::query()->max('id') + 100])->assertNotFound();
    $this->postJson('/api/v1.2/admin/discover/removals', ['kind' => 'tag', 'id' => 1])->assertStatus(422);
});

it('keeps the config cache key list in step with the settings', function () {
    config(['instance.enable_cc' => true]);

    ConfigCacheService::put('instance.discover.public', true);

    expect((bool) config_cache('instance.discover.public'))->toBeTrue();
});
