<?php

use App\Models\Hashtag;
use App\Models\Media;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

it('leaves the posts people share their year with out of the count', function () {
    Redis::flushdb();
    Cache::flush();
    config(['instance.enable_cc' => false]);
    $this->travelTo('2026-12-27 12:00:00');

    $user = User::factory()->create()->refresh();
    Passport::actingAs($user, ['read', 'write']);

    $posts = collect(range(1, 6))->map(function (int $number) use ($user) {
        $post = Status::factory()->create(['profile_id' => $user->profile_id, 'type' => 'photo', 'likes_count' => $number, 'created_at' => '2026-08-10 18:00:00']);
        Media::create([
            'status_id' => $post->id,
            'profile_id' => $user->profile_id,
            'user_id' => $user->id,
            'media_path' => "public/m/{$post->id}.png",
            'mime' => 'image/png',
            'size' => 100,
            'order' => 1,
            'palette' => 'e32012',
            'remote_media' => false,
        ]);

        return $post;
    });

    $tag = Hashtag::create(['name' => 'PixelfedEveryColor', 'slug' => 'pixelfedeverycolor']);
    StatusHashtag::create(['status_id' => $posts[5]->id, 'hashtag_id' => $tag->id, 'profile_id' => $user->profile_id, 'status_visibility' => 'public']);
    StatusHashtag::create(['status_id' => $posts[4]->id, 'hashtag_id' => $tag->id, 'profile_id' => $user->profile_id + 1, 'status_visibility' => 'public']);

    $story = $this->postJson('/api/v1.2/year-reviews/2026')->assertOk()->json();

    expect($story['state'])->toBe('ready')
        ->and($story['totals'])->toMatchArray(['photos' => 5, 'posts' => 5])
        ->and(collect($story['cards'])->firstWhere('type', 'top_photo')['likes'])->toBe(5)
        ->and(array_column($story['cards'], 'type'))->not->toContain('hashtags');
});
