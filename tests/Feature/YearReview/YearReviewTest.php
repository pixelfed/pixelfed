<?php

use App\Jobs\DeletePipeline\DeleteAccountPipeline;
use App\Jobs\YearReviewPipeline\BuildYearReview;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Follower;
use App\Models\Hashtag;
use App\Models\Media;
use App\Models\Place;
use App\Models\Profile;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Models\Story;
use App\Models\User;
use App\Models\YearReview;
use App\Services\SnowflakeService;
use App\Services\YearReview\YearReviewService;
use App\Util\Media\Blurhash;
use App\Util\Media\ImageDriverManager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Encoders\PngEncoder;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    Cache::flush();
    Storage::fake('local');
    config(['instance.enable_cc' => false, 'filesystems.default' => 'local']);
    $this->travelTo('2026-12-27 12:00:00');
});

function yearUser(): User
{
    $user = User::factory()->create();
    $user->refresh();
    Passport::actingAs($user, ['read', 'write']);

    return $user;
}

function yearPost(User $user, array $status = [], array $media = [], int $photos = 1): Status
{
    $post = Status::factory()->create([
        'profile_id' => $user->profile_id,
        'type' => $photos > 1 ? 'photo:album' : 'photo',
        'created_at' => '2026-08-10 18:00:00',
        ...$status,
    ]);

    for ($order = 1; $order <= $photos; $order++) {
        Media::create([
            'status_id' => $post->id,
            'profile_id' => $user->profile_id,
            'user_id' => $user->id,
            'media_path' => 'public/m/'.$post->id.'-'.$order.'.png',
            'thumbnail_path' => 'public/m/'.$post->id.'-'.$order.'_thumb.png',
            'mime' => 'image/png',
            'size' => 100,
            'order' => $order,
            'palette' => 'e32012',
            'remote_media' => false,
            ...$media,
        ]);
    }

    return $post;
}

function yearPosts(User $user, int $count, array $status = [], array $media = []): array
{
    return array_map(fn () => yearPost($user, $status, $media), range(1, $count));
}

function yearPng(string $hex): string
{
    return ImageDriverManager::createImageManager()->createImage(64, 64)->fill($hex)->encode(new PngEncoder)->toString();
}

function yearBuild($test, array $body = []): array
{
    return $test->postJson('/api/v1.2/year-reviews/2026', $body)->assertOk()->json();
}

function yearCard(array $story, string $type): ?array
{
    return collect($story['cards'] ?? [])->firstWhere('type', $type);
}

it('builds a story from this year\'s photos', function () {
    $user = yearUser();
    yearPosts($user, 3, ['likes_count' => 2, 'reply_count' => 1]);
    yearPost($user, ['created_at' => '2026-05-02 08:00:00', 'likes_count' => 40], ['palette' => '3366cc', 'caption' => 'A boat']);
    yearPost($user, ['created_at' => '2026-02-02 08:00:00'], ['palette' => 'ffd23f166324']);
    yearPost($user, ['created_at' => '2025-12-31 08:00:00']);

    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk()->assertExactJson(['year' => 2026, 'state' => 'none', 'progress' => 0]);

    $story = yearBuild($this);

    expect($story['state'])->toBe('ready')
        ->and($story['totals'])->toBe(['photos' => 5, 'posts' => 5, 'likes' => 46, 'comments' => 3, 'alt_text' => 20])
        ->and(array_column($story['cards'], 'type'))->toBe(['intro', 'color', 'months', 'top_photo', 'sound', 'receipt', 'share'])
        ->and(yearCard($story, 'intro')['stripes'])->toBe(['ffd23f', '166324', '3366cc', 'e32012', 'e32012', 'e32012'])
        ->and(yearCard($story, 'color'))->toMatchArray(['name' => 'red', 'hex' => 'e32012', 'count' => 3, 'peak_month' => 8, 'peak_count' => 3])
        ->and(yearCard($story, 'color')['photos'])->toHaveCount(3)
        ->and(yearCard($story, 'months')['peak_month'])->toBe(8)
        ->and(array_column(yearCard($story, 'months')['months'], 'count'))->toBe([0, 1, 0, 0, 1, 0, 0, 3, 0, 0, 0, 0])
        ->and(yearCard($story, 'top_photo')['likes'])->toBe(40)
        ->and(yearCard($story, 'top_photo')['photo']['description'])->toBe('A boat')
        ->and(array_column(yearCard($story, 'receipt')['lines'], 'value', 'key'))->toBe(['photos' => 5, 'likes' => 46, 'comments' => 3, 'alt_text' => 20]);

    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk()->assertJsonPath('cards', $story['cards']);
});

it('fills in the cards for hashtags, places, hours, stories, collections, starter kits and followers', function () {
    $user = yearUser();
    $places = collect(['Portland', 'Banff'])->map(fn (string $name, int $index) => Place::create(['name' => $name, 'slug' => strtolower($name), 'country' => 'Canada', 'lat' => $index, 'long' => $index, 'status' => 'approved']));
    $tags = collect(['film', 'sea', 'birds', 'bad'])->map(fn (string $name) => Hashtag::create(['name' => $name, 'slug' => $name]));
    Hashtag::where('name', 'bad')->update(['is_banned' => true]);

    $early = yearPosts($user, 8, ['created_at' => '2026-06-01 06:30:00', 'place_id' => $places[0]->id]);
    $late = yearPosts($user, 3, ['created_at' => '2026-07-01 23:30:00', 'place_id' => $places[1]->id]);

    foreach ($early as $index => $post) {
        foreach ($tags->take($index === 0 ? 4 : ($index < 4 ? 2 : 1)) as $tag) {
            StatusHashtag::create(['status_id' => $post->id, 'hashtag_id' => $tag->id, 'profile_id' => $user->profile_id, 'status_visibility' => 'public']);
        }
    }

    foreach ([5, 90, 12] as $views) {
        $story = new Story;
        $story->forceFill(['profile_id' => $user->profile_id, 'type' => 'photo', 'path' => 'story_archives/'.$views.'.png', 'local' => true, 'view_count' => $views, 'mime' => 'image/png', 'duration' => 10, 'expires_at' => now()])->save();
    }

    $collection = new Collection;
    $collection->forceFill(['profile_id' => $user->profile_id, 'title' => 'Mornings', 'visibility' => 'public', 'published_at' => now()])->save();
    $secret = new Collection;
    $secret->forceFill(['profile_id' => $user->profile_id, 'title' => 'Secret', 'visibility' => 'private', 'published_at' => now()])->save();

    foreach ([$collection, $secret] as $item) {
        CollectionItem::create(['collection_id' => $item->id, 'object_type' => Status::class, 'object_id' => $early[2]->id, 'order' => 1]);
    }

    $friends = Profile::factory()->count(6)->create();
    $kit = StarterKit::create(['id' => SnowflakeService::next(), 'profile_id' => $user->profile_id, 'name' => 'Friends', 'follows_count' => 9]);

    foreach ($friends as $index => $friend) {
        Follower::create(['profile_id' => $friend->id, 'following_id' => $user->profile_id]);
        StarterKitItem::create(['id' => SnowflakeService::next(), 'starter_kit_id' => $kit->id, 'profile_id' => $friend->id, 'position' => $index, 'state' => $index < 4 ? StarterKitItem::STATE_ACCEPTED : StarterKitItem::STATE_PENDING]);
    }

    Follower::create(['profile_id' => $user->profile_id, 'following_id' => $friends[0]->id]);

    $story = yearBuild($this);

    expect(yearCard($story, 'hashtags'))->toBe(['type' => 'hashtags', 'total' => 3, 'hashtags' => [['name' => 'film', 'count' => 8], ['name' => 'sea', 'count' => 4], ['name' => 'birds', 'count' => 1]]])
        ->and(yearCard($story, 'places')['total'])->toBe(2)
        ->and(array_column(yearCard($story, 'places')['places'], 'count', 'name'))->toBe(['Portland' => 8, 'Banff' => 3])
        ->and(yearCard($story, 'places')['places'][1]['photo']['status_id'])->toBeIn(array_map(fn (Status $post) => (string) $post->id, $late))
        ->and(yearCard($story, 'hours'))->toMatchArray(['name' => 'early_bird', 'from' => 4, 'until' => 9, 'count' => 8, 'percent' => 73])
        ->and(yearCard($story, 'stories'))->toMatchArray(['total' => 3, 'top_views' => 90])
        ->and(yearCard($story, 'stories')['photo']['type'])->toBe('story')
        ->and(yearCard($story, 'collections')['total'])->toBe(1)
        ->and(yearCard($story, 'collections')['collections'][0])->toMatchArray(['title' => 'Mornings', 'count' => 1, 'colors' => ['e32012']])
        ->and(yearCard($story, 'collections')['collections'][0]['photo']['status_id'])->toBe((string) $early[2]->id)
        ->and(yearCard($story, 'starter_kits'))->toMatchArray(['total' => 1, 'people' => 4, 'follows' => 9])
        ->and(yearCard($story, 'followers'))->toBe(['type' => 'followers', 'followers' => 6, 'following' => 1])
        ->and(json_encode($story))->not->toContain('Secret');
});

it('picks a vivid color over a dull one that shows up a little more', function () {
    $user = yearUser();
    yearPosts($user, 4, [], ['palette' => 'c0ad7d']);
    yearPosts($user, 3, [], ['palette' => 'e32012']);

    expect(yearCard(yearBuild($this), 'color'))->toMatchArray(['name' => 'red', 'count' => 3]);

    yearPosts($user, 9, [], ['palette' => 'c0ad7d']);

    expect(yearCard(yearBuild($this), 'color'))->toMatchArray(['name' => 'yellow', 'count' => 13]);
});

it('says when there are not enough photos', function () {
    $user = yearUser();
    yearPosts($user, 2);

    $this->postJson('/api/v1.2/year-reviews/2026')
        ->assertOk()
        ->assertJsonPath('state', 'too_few')
        ->assertJsonPath('totals.photos', 2)
        ->assertJsonPath('needed', 3)
        ->assertJsonMissingPath('cards');
});

it('uses the timezone it was given', function () {
    $user = yearUser();
    yearPosts($user, 3, ['created_at' => '2026-06-01 12:00:00']);
    yearPost($user, ['created_at' => '2027-01-01 03:00:00']);
    yearPost($user, ['created_at' => '2026-01-01 03:00:00']);

    expect(yearBuild($this)['totals']['photos'])->toBe(4)
        ->and(yearBuild($this, ['timezone' => 'America/Edmonton'])['totals']['photos'])->toBe(4)
        ->and(yearCard(yearBuild($this, ['timezone' => 'America/Edmonton']), 'months')['months'][11]['count'] ?? null)->toBeNull();

    $months = YearReview::first()->payload['months'];

    expect($months[11]['photos'])->toBe(1)->and($months[0]['photos'])->toBe(0);

    expect(yearBuild($this, ['timezone' => 'Asia/Calcutta'])['timezone'])->toBe('Asia/Kolkata');
    $this->postJson('/api/v1.2/year-reviews/2026', ['timezone' => 'Moon/Base'])->assertStatus(422);
});

it('counts private and sensitive posts but never shows them', function () {
    $user = yearUser();
    $place = Place::create(['name' => 'Home', 'slug' => 'home', 'country' => 'Canada', 'status' => 'approved']);
    $open = yearPosts($user, 3);
    yearPosts($user, 2, ['scope' => 'private', 'visibility' => 'private', 'likes_count' => 90, 'place_id' => $place->id]);
    yearPost($user, ['is_nsfw' => true, 'likes_count' => 80]);
    yearPost($user, ['scope' => 'direct', 'visibility' => 'direct']);
    yearPost($user, ['scope' => 'archived']);
    yearPost($user, ['in_reply_to_id' => $open[0]->id]);

    $story = yearBuild($this);
    $shown = collect(yearCard($story, 'color')['photos'])->pluck('status_id')->sort()->values()->all();

    expect($story['totals']['photos'])->toBe(6)
        ->and($shown)->toBe(collect($open)->map(fn (Status $post) => (string) $post->id)->sort()->values()->all())
        ->and(yearCard($story, 'top_photo'))->toBeNull()
        ->and(YearReview::first()->payload['places']['total'])->toBe(0);
});

it('drops a photo when its post is deleted, archived or made private', function (array $change) {
    $user = yearUser();
    $posts = yearPosts($user, 5);
    yearBuild($this);

    $change === [] ? $posts[0]->delete() : $posts[0]->update($change);

    $photos = yearCard($this->getJson('/api/v1.2/year-reviews/2026')->assertOk()->json(), 'color')['photos'];

    expect($photos)->toHaveCount(4)
        ->and(array_column($photos, 'status_id'))->not->toContain((string) $posts[0]->id);
})->with([
    'deleted' => [[]],
    'archived' => [['scope' => 'archived']],
    'private' => [['scope' => 'private']],
    'sensitive' => [['is_nsfw' => true]],
]);

it('hides a photo from every card and brings it back', function () {
    $user = yearUser();
    $best = yearPost($user, ['likes_count' => 50], photos: 2);
    $next = yearPost($user, ['likes_count' => 20]);
    yearPosts($user, 4, ['likes_count' => 1]);
    $story = yearBuild($this);
    $id = yearCard($story, 'top_photo')['photo']['id'];

    $hidden = $this->postJson("/api/v1.2/year-reviews/2026/photos/{$id}/hide")->assertOk()->json();

    expect(yearCard($hidden, 'top_photo'))->toMatchArray(['likes' => 20])
        ->and(yearCard($hidden, 'top_photo')['photo']['status_id'])->toBe((string) $next->id)
        ->and(array_column(yearCard($hidden, 'color')['photos'], 'status_id'))->toHaveCount(4)->not->toContain((string) $best->id)
        ->and(yearCard($hidden, 'color')['count'])->toBe(7)
        ->and(array_column($hidden['hidden'], 'id'))->toBe([$id]);

    $this->getJson("/api/v1.2/year-reviews/2026/photos/{$id}")->assertNotFound();

    expect(yearCard(yearBuild($this), 'top_photo')['likes'])->toBe(20);

    $this->deleteJson("/api/v1.2/year-reviews/2026/photos/{$id}/hide")
        ->assertOk()
        ->assertJsonPath('hidden', []);

    expect(yearCard($this->getJson('/api/v1.2/year-reviews/2026')->json(), 'top_photo')['likes'])->toBe(50);

    $this->deleteJson("/api/v1.2/year-reviews/2026/photos/{$id}/hide")->assertNotFound();
    $this->postJson('/api/v1.2/year-reviews/2026/photos/999999/hide')->assertNotFound();
});

it('hides the top story', function () {
    $user = yearUser();
    yearPosts($user, 3);

    foreach (range(1, 3) as $views) {
        $story = new Story;
        $story->forceFill(['profile_id' => $user->profile_id, 'type' => 'photo', 'path' => 'story_archives/'.$views.'.png', 'local' => true, 'view_count' => $views, 'duration' => 10, 'expires_at' => now()])->save();
    }

    Storage::disk('local')->put('story_archives/3.png', yearPng('3366cc'));
    $photo = yearCard(yearBuild($this), 'stories')['photo'];

    $this->get($photo['image_url'])->assertOk()->assertHeader('Content-Type', 'image/png');

    $hidden = $this->postJson("/api/v1.2/year-reviews/2026/photos/{$photo['id']}/hide")->assertOk()->json();

    expect(yearCard($hidden, 'stories'))->toMatchArray(['total' => 3, 'photo' => null]);
    $this->getJson($photo['image_url'])->assertNotFound();
});

it('serves the photos on the cards and nothing else', function () {
    $user = yearUser();
    $posts = yearPosts($user, 3);
    $other = yearPost($user, ['created_at' => '2025-03-01 10:00:00']);
    $media = Media::whereStatusId($posts[0]->id)->first();
    Storage::disk('local')->put($media->media_path, yearPng('3366cc'));
    yearBuild($this);

    $this->get("/api/v1.2/year-reviews/2026/photos/{$media->id}")
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->getJson('/api/v1.2/year-reviews/2026/photos/'.Media::whereStatusId($other->id)->value('id'))->assertNotFound();

    yearUser();
    $this->getJson("/api/v1.2/year-reviews/2026/photos/{$media->id}")->assertNotFound();
});

it('reads old thumbnails from disk and saves their colors', function () {
    $user = yearUser();
    $posts = yearPosts($user, 3, [], ['palette' => null]);

    foreach ($posts as $post) {
        Storage::disk('local')->put(Media::whereStatusId($post->id)->value('thumbnail_path'), yearPng('3366cc'));
    }

    $updated = DB::table('media')->pluck('updated_at', 'id');
    $this->travel(1)->hours();

    expect(yearCard(yearBuild($this), 'color'))->toMatchArray(['name' => 'blue', 'count' => 3])
        ->and(Media::pluck('palette')->unique()->all())->toBe(['3366cc'])
        ->and(DB::table('media')->pluck('updated_at', 'id')->all())->toBe($updated->all());
});

it('downloads old thumbnails from cloud storage and falls back to the blurhash', function () {
    $user = yearUser();
    $hash = Blurhash::fromBinary(yearPng('166324'));
    yearPosts($user, 2, [], ['palette' => null, 'thumbnail_path' => null, 'thumbnail_url' => 'https://cdn.example.com/blue.png']);
    yearPost($user, [], ['palette' => null, 'thumbnail_path' => null, 'thumbnail_url' => 'https://cdn.example.com/gone.png', 'blurhash' => $hash]);
    yearPost($user, [], ['palette' => null, 'thumbnail_path' => null, 'thumbnail_url' => 'https://cdn.example.com/broken.png', 'blurhash' => Blurhash::DEFAULT_HASH]);

    Http::fake([
        'cdn.example.com/blue.png' => Http::response(yearPng('3366cc')),
        'cdn.example.com/gone.png' => Http::response('', 404),
        'cdn.example.com/broken.png' => Http::response('nope'),
    ]);

    $story = yearBuild($this);

    expect($story['totals']['photos'])->toBe(4)
        ->and(yearCard($story, 'color'))->toMatchArray(['name' => 'blue', 'count' => 2])
        ->and(yearCard($story, 'intro')['stripes'])->toHaveCount(3)
        ->and(Media::whereNotNull('palette')->count())->toBe(2);

    Http::assertSentCount(4);
});

it('reads no more thumbnails than the limit', function () {
    config(['pixelfed.year_review.max_thumbnails' => 4]);
    Http::fake(['*' => Http::response(yearPng('3366cc'))]);
    $user = yearUser();
    $hash = Blurhash::fromBinary(yearPng('166324'));
    yearPosts($user, 9, [], ['palette' => null, 'thumbnail_path' => null, 'thumbnail_url' => 'https://cdn.example.com/a.png', 'blurhash' => $hash]);

    expect(yearCard(yearBuild($this), 'intro')['stripes'])->toHaveCount(9);
    Http::assertSentCount(4);

    yearBuild($this);
    Http::assertSentCount(8);
});

it('queues one build at a time and reports progress', function () {
    Bus::fake([BuildYearReview::class]);
    $user = yearUser();

    $this->postJson('/api/v1.2/year-reviews/2026')->assertStatus(202)->assertExactJson(['year' => 2026, 'state' => 'queued', 'progress' => 0]);
    $this->postJson('/api/v1.2/year-reviews/2026')->assertStatus(202);
    $this->getJson('/api/v1.2/year-reviews/2026')->assertStatus(202);

    Bus::assertDispatchedTimes(BuildYearReview::class, 1);
    Bus::assertDispatched(BuildYearReview::class, fn (BuildYearReview $job) => $job->queue === 'recap');

    $this->travel(11)->minutes();
    $this->postJson('/api/v1.2/year-reviews/2026')->assertStatus(202);
    Bus::assertDispatchedTimes(BuildYearReview::class, 2);

    expect(YearReview::where('profile_id', $user->profile_id)->count())->toBe(1);
});

it('keeps the last story when a rebuild fails', function () {
    $user = yearUser();
    yearPosts($user, 3);
    yearBuild($this);
    $review = YearReview::first();

    $review->update(['state' => YearReview::STATE_BUILDING]);
    (new BuildYearReview($review->id))->failed(new RuntimeException('no'));
    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk()->assertJsonPath('state', 'ready');

    $review->update(['payload' => null]);
    (new BuildYearReview($review->id))->failed(null);
    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk()->assertExactJson(['year' => 2026, 'state' => 'failed', 'progress' => 0]);
});

it('rebuilds once when it is opened in the new year', function () {
    $user = yearUser();
    yearPosts($user, 3);
    yearBuild($this);

    yearPost($user, ['created_at' => '2026-12-31 20:00:00']);

    $this->travelTo('2026-12-31 23:00:00');
    expect($this->getJson('/api/v1.2/year-reviews/2026')->json('totals.photos'))->toBe(3);

    $this->travelTo('2027-01-02 10:00:00');
    expect($this->getJson('/api/v1.2/year-reviews/2026')->assertOk()->json('totals.photos'))->toBe(4);

    Bus::fake([BuildYearReview::class]);
    $this->travelTo('2027-01-05 10:00:00');
    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk();
    Bus::assertNothingDispatched();
});

it('opens in December and closes after March 1', function (string $now, ?int $year) {
    $this->travelTo($now);

    expect(YearReviewService::openYear())->toBe($year);
})->with([
    ['2026-11-30 23:59:59', null],
    ['2026-12-01 00:00:00', 2026],
    ['2027-01-15 00:00:00', 2026],
    ['2027-03-01 23:59:59', 2026],
    ['2027-03-02 11:59:59', 2026],
    ['2027-03-02 12:00:00', null],
    ['2027-12-01 00:00:00', 2027],
]);

it('keeps finished stories after the year closes', function () {
    $user = yearUser();
    yearPosts($user, 3);

    $this->getJson('/api/v1.2/year-reviews/2025')->assertNotFound();
    $this->postJson('/api/v1.2/year-reviews/2025')->assertNotFound();
    yearBuild($this);

    $this->travelTo('2027-06-01');
    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk()->assertJsonPath('state', 'ready');
    $this->postJson('/api/v1.2/year-reviews/2026')->assertNotFound();
});

it('can be turned off', function () {
    yearUser();
    $features = fn () => $this->getJson('/api/v2.1/config')->assertOk()->json('features.year_review');

    expect($features())->toBe(['enabled' => true, 'year' => 2026, 'last_day' => '2027-03-01', 'api_version' => '1.2']);

    config(['pixelfed.year_review.enabled' => false]);

    expect($features())->toBe(['enabled' => false, 'year' => null, 'last_day' => null, 'api_version' => '1.2']);
    $this->getJson('/api/v1.2/year-reviews/2026')->assertNotFound();
    $this->postJson('/api/v1.2/year-reviews/2026')->assertNotFound();
});

it('has a switch in the admin settings', function () {
    config(['instance.enable_cc' => true]);
    actingAsAdminApi();

    $this->getJson('/api/v1.2/admin/settings')->assertOk()->assertJsonPath('advanced.year_review', true);
    $this->putJson('/api/v1.2/admin/settings', ['advanced' => ['year_review' => false]])
        ->assertOk()
        ->assertJsonPath('advanced.year_review', false)
        ->assertJsonPath('changed', 1);

    expect(YearReviewService::enabled())->toBeFalse();
});

it('checks scopes and sign in', function () {
    $this->getJson('/api/v1.2/year-reviews/2026')->assertUnauthorized();

    $user = yearUser();
    Passport::actingAs($user, ['read']);

    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk();
    $this->postJson('/api/v1.2/year-reviews/2026')->assertForbidden();
    $this->deleteJson('/api/v1.2/year-reviews/2026')->assertForbidden();
});

it('does not let checking progress use up the build limit', function () {
    $user = yearUser();
    yearPosts($user, 3);

    foreach (range(1, 20) as $try) {
        $this->getJson('/api/v1.2/year-reviews/2026')->assertOk();
    }

    foreach (range(1, 5) as $try) {
        yearBuild($this);
    }

    $this->postJson('/api/v1.2/year-reviews/2026')->assertStatus(429);
});

it('deletes the story on request and with the account', function () {
    $user = yearUser();
    yearPosts($user, 3);
    yearBuild($this);

    $this->deleteJson('/api/v1.2/year-reviews/2026')->assertOk()->assertJsonPath('deleted', true);
    expect(YearReview::count())->toBe(0);

    yearBuild($this);
    (new DeleteAccountPipeline($user))->handle();
    expect(YearReview::count())->toBe(0);
});

it('loads a finished story with a fixed number of queries', function () {
    $user = yearUser();
    yearPosts($user, 12, ['likes_count' => 1]);
    yearBuild($this);
    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk();

    DB::enableQueryLog();
    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk();
    $few = count(DB::getQueryLog());
    DB::flushQueryLog();
    DB::disableQueryLog();

    yearPosts($user, 60, ['likes_count' => 2]);
    yearBuild($this);

    DB::enableQueryLog();
    $this->getJson('/api/v1.2/year-reviews/2026')->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual($few);
});
