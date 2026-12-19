<?php

use App\Jobs\DiscoverPipeline\BuildDiscoverForYou;
use App\Models\Bookmark;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\DiscoverCategory;
use App\Models\DiscoverCategoryHashtag;
use App\Models\DiscoverFeedback;
use App\Models\DiscoverSetting;
use App\Models\Follower;
use App\Models\Hashtag;
use App\Models\Like;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Models\User;
use App\Models\UserFilter;
use App\Services\DiscoverFeedService;
use App\Services\DiscoverPersonalService;
use App\Services\DiscoverRankingService;
use App\Services\FollowerService;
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
    ]);
});

afterEach(function () {
    Redis::flushdb();
});

function dvUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function dvPost(User|Profile $author, array $attrs = []): Status
{
    $profileId = $author instanceof User ? $author->profile_id : $author->id;

    $status = Status::factory()->create(array_merge([
        'profile_id' => $profileId,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
    ], $attrs));

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $profileId,
        'user_id' => $author instanceof User ? $author->id : null,
        'media_path' => 'public/m/_v2/'.$profileId.'/'.$status->id.'.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return $status;
}

function dvFollow(User $follower, User $target): void
{
    Follower::create(['profile_id' => $follower->profile_id, 'following_id' => $target->profile_id]);
    FollowerService::add($follower->profile_id, $target->profile_id);
}

function dvTag(Status $status, Hashtag $tag): void
{
    StatusHashtag::create([
        'status_id' => $status->id,
        'hashtag_id' => $tag->id,
        'profile_id' => $status->profile_id,
        'status_visibility' => 'public',
    ]);
}

function dvIds(array $statuses): array
{
    return array_map(fn (array $status) => (string) $status['id'], $statuses);
}

describe('ranking', function () {
    it('only ranks public, safe, original photo and video posts from this server', function () {
        $author = dvUser();
        $ok = dvPost(dvUser());
        dvPost(dvUser(), ['is_nsfw' => true]);
        dvPost(dvUser(), ['cw_summary' => 'spoilers']);
        dvPost(dvUser(), ['scope' => 'unlisted', 'visibility' => 'unlisted']);
        dvPost(dvUser(), ['type' => 'text']);
        dvPost(dvUser(), ['in_reply_to_id' => $ok->id]);
        $locked = dvUser();
        $locked->profile->update(['is_private' => true]);
        dvPost($locked);
        dvPost(Profile::factory()->remote()->create(['is_private' => false]), ['uri' => 'https://remote.example/p/1', 'local' => false]);
        $video = dvPost($author, ['type' => 'video']);

        $lists = DiscoverRankingService::rebuild();

        expect($lists['for_you'])->toEqualCanonicalizing([$ok->id, $video->id]);
    });

    it('includes posts from other servers when turned on', function () {
        config(['pixelfed.discover.remote' => true]);
        $remote = dvPost(Profile::factory()->remote()->create(['is_private' => false]), ['uri' => 'https://remote.example/p/1', 'local' => false]);

        expect(DiscoverRankingService::rebuild()['for_you'])->toContain($remote->id);
    });

    it('keeps one post per author and ranks engagement higher', function () {
        $busy = dvUser();
        $quiet = dvPost(dvUser());
        $first = dvPost($busy, ['likes_count' => 2]);
        $best = dvPost($busy, ['likes_count' => 40]);
        $collected = dvPost(dvUser(), ['likes_count' => 5]);
        Bookmark::create(['status_id' => $collected->id, 'profile_id' => dvUser()->profile_id]);

        $lists = DiscoverRankingService::rebuild();

        expect($lists['for_you'])->toBe([$best->id, $collected->id, $quiet->id])
            ->and($lists['for_you'])->not->toContain($first->id)
            ->and($lists['authors'][$best->id])->toBe((int) $busy->profile_id);
    });

    it('lets newer posts catch up with older ones', function () {
        $old = dvPost(dvUser(), ['likes_count' => 6, 'created_at' => now()->subDays(6)]);
        $fresh = dvPost(dvUser(), ['likes_count' => 3]);

        expect(DiscoverRankingService::rebuild()['for_you'])->toBe([$fresh->id, $old->id]);
    });

    it('builds Trending from posts people engaged with this week', function () {
        $liked = dvPost(dvUser(), ['likes_count' => 3]);
        dvPost(dvUser());

        expect(DiscoverRankingService::rebuild()['trending'])->toBe([$liked->id]);
    });

    it('builds a list for each active category with posts', function () {
        $tag = Hashtag::create(['name' => 'film', 'slug' => 'film']);
        $category = DiscoverCategory::create(['name' => 'Film', 'slug' => 'film', 'active' => true, 'order' => 1]);
        DiscoverCategoryHashtag::create(['discover_category_id' => $category->id, 'hashtag_id' => $tag->id]);
        DiscoverCategory::create(['name' => 'Empty', 'slug' => 'empty', 'active' => true, 'order' => 2]);
        $tagged = dvPost(dvUser());
        dvTag($tagged, $tag);
        dvPost(dvUser());

        expect(DiscoverRankingService::rebuild()['categories'])->toBe(['film' => [$tagged->id]])
            ->and(DiscoverRankingService::activeCategories())->toBe([['slug' => 'film', 'name' => 'Film']]);
    });
});

describe('the feed', function () {
    it('leaves out people you follow, mute, block or who block you, and your own posts when that is off', function () {
        $viewer = dvUser();
        DiscoverSetting::query()->create(['profile_id' => $viewer->profile_id, 'personalized' => true, 'show_own_posts' => false]);
        $followed = dvUser();
        $muted = dvUser();
        $blocked = dvUser();
        $blocker = dvUser();
        $stranger = dvUser();
        dvFollow($viewer, $followed);
        UserFilter::create(['user_id' => $viewer->profile_id, 'filterable_id' => $muted->profile_id, 'filterable_type' => Profile::class, 'filter_type' => 'mute']);
        UserFilter::create(['user_id' => $viewer->profile_id, 'filterable_id' => $blocked->profile_id, 'filterable_type' => Profile::class, 'filter_type' => 'block']);
        UserFilter::create(['user_id' => $blocker->profile_id, 'filterable_id' => $viewer->profile_id, 'filterable_type' => Profile::class, 'filter_type' => 'block']);
        foreach ([$viewer, $followed, $muted, $blocked, $blocker] as $user) {
            dvPost($user);
        }
        $visible = dvPost($stranger);

        Passport::actingAs($viewer, ['read']);

        $res = $this->getJson('/api/v1.2/discover/posts')->assertOk();

        expect(dvIds($res->json('data')))->toBe([(string) $visible->id])
            ->and($res->json('meta.feed'))->toBe('for_you')
            ->and($res->json('meta.state'))->toBe('learning')
            ->and($res->json('meta.next_cursor'))->toBeNull();
    });

    it('shows your own posts by default', function () {
        $viewer = dvUser();
        $own = dvPost($viewer, ['likes_count' => 4]);
        $stranger = dvPost(dvUser(), ['likes_count' => 4]);

        Passport::actingAs($viewer, ['read']);

        $ids = dvIds($this->getJson('/api/v1.2/discover/posts')->assertOk()->json('data'));
        sort($ids);
        $expected = [(string) $own->id, (string) $stranger->id];
        sort($expected);

        expect($ids)->toBe($expected)
            ->and(dvIds($this->getJson('/api/v1.2/discover/posts?feed=trending')->assertOk()->json('data')))->toContain((string) $own->id);
    });

    it('pages through the list with a cursor', function () {
        $viewer = dvUser();
        $posts = collect(range(1, 5))->map(fn () => dvPost(dvUser()));

        Passport::actingAs($viewer, ['read']);

        $first = $this->getJson('/api/v1.2/discover/posts?limit=3')->assertOk();
        $second = $this->getJson('/api/v1.2/discover/posts?limit=3&cursor='.$first->json('meta.next_cursor'))->assertOk();

        expect($first->json('data'))->toHaveCount(3)
            ->and($first->json('meta.next_cursor'))->toBe('3')
            ->and($second->json('data'))->toHaveCount(2)
            ->and($second->json('meta.next_cursor'))->toBeNull()
            ->and(array_merge(dvIds($first->json('data')), dvIds($second->json('data'))))->toEqualCanonicalizing($posts->map(fn ($s) => (string) $s->id)->all());
    });

    it('hides a post, or everything from an author, and can undo it', function () {
        $viewer = dvUser();
        $ines = dvUser();
        $hidden = dvPost(dvUser());
        $fromInes = dvPost($ines);
        $kept = dvPost(dvUser());

        Passport::actingAs($viewer, ['read', 'write']);

        $this->postJson('/api/v1.2/discover/hide', ['status_id' => $hidden->id])->assertOk()->assertJsonPath('hidden', true);
        $this->postJson('/api/v1.2/discover/hide', ['status_id' => $fromInes->id, 'kind' => 'author'])->assertOk();

        expect(dvIds($this->getJson('/api/v1.2/discover/posts')->json('data')))->toBe([(string) $kept->id])
            ->and(DiscoverFeedback::query()->where('profile_id', $viewer->profile_id)->where('kind', 'author')->value('target_id'))->toBe((int) $ines->profile_id);

        $this->postJson('/api/v1.2/discover/unhide', ['status_id' => $hidden->id])->assertOk()->assertJsonPath('hidden', false);

        expect(dvIds($this->getJson('/api/v1.2/discover/posts')->json('data')))->toEqualCanonicalizing([(string) $kept->id, (string) $hidden->id]);
    });

    it('serves Trending and categories, and 404s an unknown feed', function () {
        $viewer = dvUser();
        $tag = Hashtag::create(['name' => 'film', 'slug' => 'film']);
        $category = DiscoverCategory::create(['name' => 'Film', 'slug' => 'film', 'active' => true, 'order' => 1]);
        DiscoverCategoryHashtag::create(['discover_category_id' => $category->id, 'hashtag_id' => $tag->id]);
        $tagged = dvPost(dvUser());
        dvTag($tagged, $tag);
        $liked = dvPost(dvUser(), ['likes_count' => 4]);

        Passport::actingAs($viewer, ['read']);

        expect(dvIds($this->getJson('/api/v1.2/discover/posts?feed=trending')->assertOk()->json('data')))->toBe([(string) $liked->id])
            ->and(dvIds($this->getJson('/api/v1.2/discover/posts?feed=film')->assertOk()->json('data')))->toBe([(string) $tagged->id]);

        $this->getJson('/api/v1.2/discover/posts?feed=nope')->assertNotFound();

        $this->getJson('/api/v1.2/discover')->assertOk()
            ->assertJsonPath('feeds', ['for_you', 'trending'])
            ->assertJsonPath('categories', [['slug' => 'film', 'name' => 'Film']])
            ->assertJsonPath('settings', ['personalized' => true, 'show_own_posts' => true, 'in_navigation' => false, 'intro_seen' => false, 'available' => true]);
    });

    it('keeps guests out unless Discover is public', function () {
        $post = dvPost(dvUser());

        $this->getJson('/api/v1.2/discover/posts')->assertForbidden();

        config(['instance.discover.public' => true]);

        $this->getJson('/api/v1.2/discover/posts')->assertOk()
            ->assertJsonPath('data.0.id', (string) $post->id)
            ->assertJsonPath('meta.state', 'popular');
        $this->getJson('/api/v1.2/discover')->assertOk()->assertJsonPath('settings', null);
        $this->postJson('/api/v1.2/discover/hide', ['status_id' => $post->id])->assertUnauthorized();
    });
});

describe('settings', function () {
    it('remembers the intro and the personalize switch outside the profile', function () {
        $viewer = dvUser();
        dvPost(dvUser());

        Passport::actingAs($viewer, ['read', 'write']);

        $this->getJson('/api/v1.2/discover/settings')->assertOk()->assertExactJson(['personalized' => true, 'show_own_posts' => true, 'in_navigation' => false, 'intro_seen' => false, 'available' => true]);
        $this->patchJson('/api/v1.2/discover/settings', ['intro_seen' => true])->assertOk()->assertJsonPath('intro_seen', true);
        $this->patchJson('/api/v1.2/discover/settings', ['personalized' => false])->assertOk()->assertExactJson(['personalized' => false, 'show_own_posts' => true, 'in_navigation' => false, 'intro_seen' => true, 'available' => true]);

        expect(DiscoverSetting::query()->where('profile_id', $viewer->profile_id)->first()->intro_seen_at)->not->toBeNull()
            ->and($this->getJson('/api/v1.2/discover/posts')->json('meta.state'))->toBe('off');
    });

    it('hides your own posts when you turn them off', function () {
        $viewer = dvUser();
        $own = dvPost($viewer, ['likes_count' => 4]);
        $stranger = dvPost(dvUser(), ['likes_count' => 4]);

        Passport::actingAs($viewer, ['read', 'write']);

        $this->patchJson('/api/v1.2/discover/settings', ['show_own_posts' => false])->assertOk()->assertJsonPath('show_own_posts', false);

        expect(dvIds($this->getJson('/api/v1.2/discover/posts')->assertOk()->json('data')))->toBe([(string) $stranger->id])
            ->and(dvIds($this->getJson('/api/v1.2/discover/posts?feed=trending')->assertOk()->json('data')))->not->toContain((string) $own->id);

        $this->patchJson('/api/v1.2/discover/settings', ['show_own_posts' => true])->assertOk()->assertJsonPath('show_own_posts', true);

        expect(dvIds($this->getJson('/api/v1.2/discover/posts')->assertOk()->json('data')))->toContain((string) $own->id);
    });

    it('starts over by forgetting hides', function () {
        $viewer = dvUser();
        $post = dvPost(dvUser());

        Passport::actingAs($viewer, ['read', 'write']);

        $this->postJson('/api/v1.2/discover/hide', ['status_id' => $post->id])->assertOk();
        $this->postJson('/api/v1.2/discover/reset')->assertOk()->assertJsonPath('personalized', true);

        expect(DiscoverFeedback::query()->where('profile_id', $viewer->profile_id)->count())->toBe(0)
            ->and(DiscoverSetting::query()->where('profile_id', $viewer->profile_id)->value('reset_at'))->not->toBeNull();
    });

    it('prunes hides older than six months', function () {
        $viewer = dvUser();
        $post = dvPost(dvUser());
        DiscoverFeedService::hide((int) $viewer->profile_id, (int) $post->id, (int) $post->profile_id, DiscoverFeedback::KIND_POST);
        DiscoverFeedback::query()->update(['created_at' => now()->subDays(200)]);

        expect(DiscoverFeedService::prune())->toBe(1);
    });
});

function dvLike(User $user, Status $status): void
{
    Like::create(['profile_id' => $user->profile_id, 'status_id' => $status->id, 'status_profile_id' => $status->profile_id]);
}

function dvCollect(User $user, Status $status): void
{
    $collection = new Collection;
    $collection->profile_id = $user->profile_id;
    $collection->title = 'Picks';
    $collection->visibility = 'public';
    $collection->sort = 'oldest';
    $collection->save();

    CollectionItem::create([
        'collection_id' => $collection->id,
        'object_type' => Status::class,
        'object_id' => $status->id,
        'order' => 0,
    ]);
}

function dvTaste(User $viewer, Hashtag $tag, int $count = 5): void
{
    foreach (range(1, $count) as $n) {
        $post = dvPost(dvUser());
        dvTag($post, $tag);
        dvLike($viewer, $post);
    }
}

describe('personalization', function () {
    it('learns from five signals, then picks posts with the hashtags you like', function () {
        $viewer = dvUser();
        $film = Hashtag::create(['name' => 'film', 'slug' => 'film']);
        dvTaste($viewer, $film, 4);
        $popular = dvPost(dvUser(), ['likes_count' => 50]);
        $match = dvPost(dvUser(), ['likes_count' => 1]);
        dvTag($match, $film);

        Passport::actingAs($viewer, ['read']);

        $learning = $this->getJson('/api/v1.2/discover/posts')->assertOk();

        expect($learning->json('meta.state'))->toBe('learning')
            ->and(dvIds($learning->json('data'))[0])->toBe((string) $popular->id);

        dvLike($viewer, dvPost(dvUser()));
        $this->travel(31)->minutes();

        $personal = $this->getJson('/api/v1.2/discover/posts')->assertOk();

        expect($personal->json('meta.state'))->toBe('personal')
            ->and(dvIds($personal->json('data')))->toBe([(string) $match->id, (string) $popular->id])
            ->and($this->getJson('/api/v1.2/discover')->json('state'))->toBe('personal');
    });

    it('counts likes, bookmarks and collection adds, but not your own posts', function () {
        $viewer = dvUser();
        dvLike($viewer, dvPost(dvUser()));
        dvLike($viewer, dvPost(dvUser()));
        dvLike($viewer, dvPost($viewer));
        Bookmark::create(['status_id' => dvPost(dvUser())->id, 'profile_id' => $viewer->profile_id]);
        dvCollect($viewer, dvPost(dvUser()));
        dvCollect($viewer, dvPost($viewer));

        expect(DiscoverPersonalService::build((int) $viewer->profile_id)['signals'])->toBe(4);

        dvCollect($viewer, dvPost(dvUser()));

        expect(DiscoverPersonalService::build((int) $viewer->profile_id)['signals'])->toBe(5);
    });

    it('boosts posts liked by people who like the same posts as you', function () {
        $viewer = dvUser();
        $peer = dvUser();
        foreach (range(1, 5) as $n) {
            $seed = dvPost(dvUser());
            dvLike($viewer, $seed);
            dvLike($peer, $seed);
        }
        $popular = dvPost(dvUser(), ['likes_count' => 50]);
        $theirs = dvPost(dvUser(), ['likes_count' => 1]);
        dvLike($peer, $theirs);

        Passport::actingAs($viewer, ['read']);

        $res = $this->getJson('/api/v1.2/discover/posts')->assertOk();

        expect($res->json('meta.state'))->toBe('personal')
            ->and(dvIds($res->json('data')))->toBe([(string) $theirs->id, (string) $popular->id]);
    });

    it('mixes one popular post in after every three picked ones', function () {
        expect(DiscoverPersonalService::mix([1, 2, 3, 4, 5], [9, 8, 7]))->toBe([1, 2, 3, 9, 4, 5, 8, 7])
            ->and(DiscoverPersonalService::mix([], [9, 8]))->toBe([9, 8]);
    });

    it('ranks posts lower when they share hashtags with posts you are not interested in', function () {
        $viewer = dvUser();
        $cars = Hashtag::create(['name' => 'cars', 'slug' => 'cars']);
        $top = dvPost(dvUser(), ['likes_count' => 50]);
        dvTag($top, $cars);
        $next = dvPost(dvUser(), ['likes_count' => 40]);
        $hidden = collect([30, 20, 10])->map(function (int $likes) use ($cars) {
            $post = dvPost(dvUser(), ['likes_count' => $likes]);
            dvTag($post, $cars);

            return $post;
        });

        Passport::actingAs($viewer, ['read', 'write']);

        expect(dvIds($this->getJson('/api/v1.2/discover/posts')->json('data'))[0])->toBe((string) $top->id);

        foreach ($hidden as $post) {
            $this->postJson('/api/v1.2/discover/hide', ['status_id' => $post->id])->assertOk();
        }

        $res = $this->getJson('/api/v1.2/discover/posts')->assertOk();

        expect(dvIds($res->json('data')))->toBe([(string) $next->id, (string) $top->id])
            ->and($res->json('meta.state'))->toBe('learning');
    });

    it('starts over without what it learned before', function () {
        $viewer = dvUser();
        $film = Hashtag::create(['name' => 'film', 'slug' => 'film']);
        dvTaste($viewer, $film);
        $popular = dvPost(dvUser(), ['likes_count' => 50]);
        $match = dvPost(dvUser(), ['likes_count' => 1]);
        dvTag($match, $film);

        Passport::actingAs($viewer, ['read', 'write']);

        expect($this->getJson('/api/v1.2/discover/posts')->json('meta.state'))->toBe('personal');

        $this->travel(1)->minutes();
        $this->postJson('/api/v1.2/discover/reset')->assertOk();

        expect(DiscoverPersonalService::cached((int) $viewer->profile_id))->toBeNull();

        $res = $this->getJson('/api/v1.2/discover/posts')->assertOk();

        expect($res->json('meta.state'))->toBe('learning')
            ->and(dvIds($res->json('data'))[0])->toBe((string) $popular->id);
    });

    it('forgets the picked list when personalizing is turned off', function () {
        $viewer = dvUser();
        dvTaste($viewer, Hashtag::create(['name' => 'film', 'slug' => 'film']));
        dvPost(dvUser());

        Passport::actingAs($viewer, ['read', 'write']);

        expect($this->getJson('/api/v1.2/discover/posts')->json('meta.state'))->toBe('personal');

        $this->patchJson('/api/v1.2/discover/settings', ['personalized' => false])->assertOk();

        expect(DiscoverPersonalService::cached((int) $viewer->profile_id))->toBeNull()
            ->and($this->getJson('/api/v1.2/discover/posts')->json('meta.state'))->toBe('off')
            ->and(DiscoverPersonalService::cached((int) $viewer->profile_id))->toBeNull();
    });

    it('builds the list in the background when someone opens Discover', function () {
        Bus::fake([BuildDiscoverForYou::class]);
        $viewer = dvUser();
        dvPost(dvUser());

        Passport::actingAs($viewer, ['read', 'write']);

        $this->getJson('/api/v1.2/discover')->assertOk()->assertJsonPath('state', 'learning');

        Bus::assertDispatched(BuildDiscoverForYou::class, fn (BuildDiscoverForYou $job) => $job->profileId === (int) $viewer->profile_id);

        Bus::fake([BuildDiscoverForYou::class]);
        DiscoverPersonalService::build((int) $viewer->profile_id);
        $this->getJson('/api/v1.2/discover')->assertOk();

        Bus::assertNotDispatched(BuildDiscoverForYou::class);
    });

    it('forgets the list when the account is deleted', function () {
        $viewer = dvUser();
        DiscoverPersonalService::build((int) $viewer->profile_id);

        DiscoverFeedService::purgeProfile((int) $viewer->profile_id);

        expect(DiscoverPersonalService::cached((int) $viewer->profile_id))->toBeNull();
    });
});
