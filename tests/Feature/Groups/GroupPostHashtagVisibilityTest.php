<?php

use App\Jobs\GroupsPipeline\NewPostPipeline;
use App\Models\Group;
use App\Models\GroupHashtag;
use App\Models\GroupPost;
use App\Models\GroupPostHashtag;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
});

function makeHashtagPost(string $visibility): GroupPost
{
    $user = User::factory()->create();
    $user->refresh();

    $group = new Group;
    $group->profile_id = $user->profile_id;
    $group->name = 'Test Group';
    $group->local = true;
    $group->is_private = false;
    $group->save();

    $post = new GroupPost;
    $post->group_id = $group->id;
    $post->profile_id = $user->profile_id;
    $post->type = 'text';
    $post->caption = 'Hello #visibilitytag';
    $post->visibility = $visibility;
    $post->reply_count = 0;
    $post->save();

    return $post;
}

it('stores the post visibility on the group hashtag row', function () {
    $post = makeHashtagPost('public');

    (new NewPostPipeline($post))->handle();

    $row = GroupPostHashtag::where('status_id', $post->id)->first();

    expect($row)->not->toBeNull();
    expect($row->status_visibility)->toBe('public');
});

it('does not insert a duplicate group hashtag row when the job runs twice', function () {
    $post = makeHashtagPost('public');

    (new NewPostPipeline($post))->handle();
    $post->visibility = 'private';
    $post->save();
    (new NewPostPipeline($post))->handle();

    expect(GroupPostHashtag::where('status_id', $post->id)->count())->toBe(1);
    expect(GroupHashtag::count())->toBe(1);
});
