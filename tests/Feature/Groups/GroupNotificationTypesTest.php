<?php

use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupInvitation;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Notification;
use App\Models\User;
use App\Services\Groups\GroupNotificationService;
use App\Services\GroupService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    config([
        'instance.enable_cc' => false,
        'groups.enabled' => true,
        'instance.restricted.enabled' => false,
        'pixelfed.cloud_storage' => false,
        'groups.notifications.busy' => [
            'minutes' => 60, 'comments' => 3, 'likes' => 50, 'thread' => 4,
            'per_thousand' => ['comments' => 0, 'likes' => 0, 'thread' => 0],
        ],
    ]);
});

afterEach(function () {
    Redis::flushdb();
});

function ntMember(Group $group, ?User $user = null, string $role = 'member'): User
{
    $user ??= User::factory()->create();
    $user->refresh();

    $member = new GroupMember;
    $member->group_id = $group->id;
    $member->profile_id = $user->profile_id;
    $member->role = $role;
    $member->local_group = true;
    $member->local_profile = true;
    $member->join_request = false;
    $member->save();

    return $user;
}

function ntGroup(bool $private = false): array
{
    $owner = User::factory()->create();
    $owner->refresh();

    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = 'Film Talk';
    $group->local = true;
    $group->is_private = $private;
    $group->save();

    ntMember($group, $owner, 'founder');

    GroupService::del($group->id);

    return [$owner, $group];
}

function ntPost(Group $group, User $author, string $caption = 'Which lens would you never sell?'): GroupPost
{
    $post = new GroupPost;
    $post->group_id = $group->id;
    $post->profile_id = $author->profile_id;
    $post->type = 'text';
    $post->caption = $caption;
    $post->visibility = 'public';
    $post->reply_count = 0;
    $post->save();

    return $post;
}

function ntComment(Group $group, GroupPost $post, User $user, string $content = 'Mine too.', ?int $parent = null)
{
    Passport::actingAs($user, ['read', 'write']);

    return test()->postJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/comments", array_filter([
        'content' => $content,
        'in_reply_to_id' => $parent,
    ]))->assertCreated();
}

function ntRows(User $user, string $action)
{
    return Notification::query()->where('profile_id', $user->profile_id)->where('action', $action)->get();
}

it('bundles likes on a comment and hands them back on unlike', function () {
    [$owner, $group] = ntGroup();
    $post = ntPost($group, $owner);
    $writer = ntMember($group);
    $comment = GroupComment::query()->findOrFail(ntComment($group, $post, $writer)->json('id'));
    $first = ntMember($group);
    $second = ntMember($group);

    foreach ([$first, $second] as $fan) {
        Passport::actingAs($fan, ['read', 'write']);
        $this->postJson("/api/v1.2/groups/{$group->id}/comments/{$comment->id}/like")->assertOk();
    }

    $rows = ntRows($writer, 'group:comment:like');
    expect($rows)->toHaveCount(1);
    expect((int) $rows->first()->actor_id)->toBe((int) $second->profile_id);

    Passport::actingAs($writer, ['read']);
    $this->getJson('/api/v1.2/groups/notifications?kind=likes')
        ->assertOk()
        ->assertJsonPath('data.0.type', 'group:comment:like')
        ->assertJsonPath('data.0.count', 2)
        ->assertJsonPath('data.0.comment_id', (string) $comment->id);

    Passport::actingAs($second, ['read', 'write']);
    $this->deleteJson("/api/v1.2/groups/{$group->id}/comments/{$comment->id}/like")->assertOk();

    expect((int) ntRows($writer, 'group:comment:like')->first()->actor_id)->toBe((int) $first->profile_id);
});

it('tells people they were mentioned in a post', function () {
    [$owner, $group] = ntGroup();
    $member = ntMember($group);
    $outsider = User::factory()->create();
    $outsider->refresh();

    Passport::actingAs($owner, ['read', 'write']);
    $this->postJson("/api/v1.2/groups/{$group->id}/posts", [
        'content' => "Ask @{$member->username} and @{$outsider->username} about the lab",
    ])->assertCreated();

    expect(ntRows($member, 'group:mention'))->toHaveCount(1);
    expect(ntRows($outsider, 'group:mention'))->toHaveCount(1);
    expect(ntRows($owner, 'group:mention'))->toHaveCount(0);
});

it('only tells members about mentions in private groups', function () {
    [$owner, $group] = ntGroup(true);
    $member = ntMember($group);
    $outsider = User::factory()->create();
    $outsider->refresh();

    Passport::actingAs($owner, ['read', 'write']);
    $this->postJson("/api/v1.2/groups/{$group->id}/posts", [
        'content' => "Ask @{$member->username} and @{$outsider->username}",
    ])->assertCreated();

    expect(ntRows($member, 'group:mention'))->toHaveCount(1);
    expect(ntRows($outsider, 'group:mention'))->toHaveCount(0);
});

it('does not mention someone who already gets the reply', function () {
    [$owner, $group] = ntGroup();
    $post = ntPost($group, $owner);
    $writer = ntMember($group);
    $replier = ntMember($group);
    $parent = ntComment($group, $post, $writer)->json('id');

    ntComment($group, $post, $replier, "@{$writer->username} same here", (int) $parent);

    expect(ntRows($writer, 'group:reply'))->toHaveCount(1);
    expect(ntRows($writer, 'group:mention'))->toHaveCount(0);
});

it('bundles new comments for people already in the thread', function () {
    [$owner, $group] = ntGroup();
    $post = ntPost($group, $owner);
    $first = ntMember($group);
    $second = ntMember($group);
    $third = ntMember($group);

    ntComment($group, $post, $first, 'One');
    ntComment($group, $post, $second, 'Two');

    expect(ntRows($first, 'group:thread'))->toHaveCount(1);
    expect(ntRows($owner, 'group:thread'))->toHaveCount(0);

    ntComment($group, $post, $third, 'Three');

    expect(ntRows($first, 'group:thread'))->toHaveCount(1);
    expect(ntRows($second, 'group:thread'))->toHaveCount(1);

    Passport::actingAs($first, ['read']);
    $this->getJson('/api/v1.2/groups/notifications?kind=replies')
        ->assertOk()
        ->assertJsonPath('data.0.type', 'group:thread')
        ->assertJsonPath('data.0.count', 2);
});

it('flags a busy post once for its author and its commenters', function () {
    [$owner, $group] = ntGroup();
    $post = ntPost($group, $owner);
    $people = collect(range(1, 4))->map(fn () => ntMember($group));

    $people->take(3)->each(fn (User $user, int $i) => ntComment($group, $post, $user, 'Comment '.$i));

    $own = ntRows($owner, 'group:busy');
    expect($own)->toHaveCount(1);
    expect(json_decode($own->first()->message, true))->toMatchArray(['own' => true, 'comments' => 3]);
    expect(ntRows($people[0], 'group:busy'))->toHaveCount(0);

    ntComment($group, $post, $people[3], 'Comment 4');

    expect(ntRows($owner, 'group:busy'))->toHaveCount(1);
    expect(ntRows($people[0], 'group:busy'))->toHaveCount(1);
    expect(json_decode(ntRows($people[0], 'group:busy')->first()->message, true))->toMatchArray(['own' => false, 'comments' => 4]);

    Passport::actingAs($owner, ['read']);
    $this->getJson('/api/v1.2/groups/notifications?kind=busy')
        ->assertOk()
        ->assertJsonPath('data.0.busy.own', true)
        ->assertJsonPath('data.0.account', null);
});

it('raises the busy bar for bigger groups', function () {
    config(['groups.notifications.busy' => [
        'minutes' => 60, 'comments' => 10, 'likes' => 25, 'thread' => 25,
        'per_thousand' => ['comments' => 2, 'likes' => 5, 'thread' => 4],
    ]]);

    expect(GroupNotificationService::busyThresholds(300))->toBe(['comments' => 10, 'likes' => 25, 'thread' => 25, 'minutes' => 60]);
    expect(GroupNotificationService::busyThresholds(12400))->toBe(['comments' => 25, 'likes' => 62, 'thread' => 50, 'minutes' => 60]);
});

it('tells members about pinned posts and takes it back on unpin', function () {
    [$owner, $group] = ntGroup();
    $post = ntPost($group, $owner);
    $member = ntMember($group);
    $quiet = ntMember($group);
    GroupMember::query()->where('profile_id', $quiet->profile_id)->update(['notify_level' => 'replies']);

    Passport::actingAs($owner, ['read', 'write']);
    $this->postJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/pin")->assertOk();

    expect(ntRows($member, 'group:pin'))->toHaveCount(1);
    expect(ntRows($quiet, 'group:pin'))->toHaveCount(0);
    expect(ntRows($owner, 'group:pin'))->toHaveCount(0);

    $this->deleteJson("/api/v1.2/groups/{$group->id}/posts/{$post->id}/pin")->assertOk();

    expect(ntRows($member, 'group:pin'))->toHaveCount(0);
});

it('tells the inviter when an invite is accepted', function () {
    [$owner, $group] = ntGroup();
    $guest = User::factory()->create();
    $guest->refresh();

    $invite = new GroupInvitation;
    $invite->group_id = $group->id;
    $invite->from_profile_id = $owner->profile_id;
    $invite->to_profile_id = $guest->profile_id;
    $invite->to_local = true;
    $invite->from_local = true;
    $invite->save();

    Passport::actingAs($guest, ['read', 'write']);
    $this->postJson("/api/v1.2/groups/invites/{$invite->id}/accept")->assertOk();

    $rows = ntRows($owner, 'group:invite:accepted');
    expect($rows)->toHaveCount(1);
    expect((int) $rows->first()->actor_id)->toBe((int) $guest->profile_id);
});

it('bundles reports for admins and moderators without naming who reported', function () {
    [$owner, $group] = ntGroup();
    $moderator = ntMember($group, null, 'moderator');
    $author = ntMember($group);
    $post = ntPost($group, $author, 'Cheap lenses, click here');
    $first = ntMember($group);
    $second = ntMember($group);

    foreach ([[$first, 'spam'], [$second, 'scam']] as [$user, $type]) {
        Passport::actingAs($user, ['read', 'write']);
        $this->postJson("/api/v1.2/groups/{$group->id}/reports", ['item_type' => 'post', 'item_id' => $post->id, 'type' => $type])->assertCreated();
    }

    expect(ntRows($owner, 'group:report'))->toHaveCount(1);
    expect(ntRows($moderator, 'group:report'))->toHaveCount(1);
    expect(ntRows($author, 'group:report'))->toHaveCount(0);

    Passport::actingAs($moderator, ['read']);
    $res = $this->getJson('/api/v1.2/groups/notifications?kind=requests')->assertOk();

    expect($res->json('data.0.type'))->toBe('group:report');
    expect($res->json('data.0.count'))->toBe(2);
    expect($res->json('data.0.account'))->toBeNull();
    expect($res->json('data.0.reasons'))->toHaveCount(2);
});

it('tells authors when moderators remove their post, with the report reason', function () {
    [$owner, $group] = ntGroup();
    $author = ntMember($group);
    $reporter = ntMember($group);
    $reported = ntPost($group, $author, 'Cheap lenses, click here');
    $offTopic = ntPost($group, $author, 'Selling my car');
    $mine = ntPost($group, $author, 'Never mind');

    Passport::actingAs($reporter, ['read', 'write']);
    $report = $this->postJson("/api/v1.2/groups/{$group->id}/reports", ['item_type' => 'post', 'item_id' => $reported->id, 'type' => 'spam'])->json('id');

    Passport::actingAs($owner, ['read', 'write']);
    $this->postJson("/api/v1.2/groups/{$group->id}/reports/{$report}", ['action' => 'delete'])->assertOk();
    $this->deleteJson("/api/v1.2/groups/{$group->id}/posts/{$offTopic->id}")->assertOk();

    Passport::actingAs($author, ['read', 'write']);
    $this->deleteJson("/api/v1.2/groups/{$group->id}/posts/{$mine->id}")->assertOk();

    expect(ntRows($author, 'group:removed'))->toHaveCount(2);

    Passport::actingAs($author, ['read']);
    $res = $this->getJson('/api/v1.2/groups/notifications')->assertOk();
    $removed = collect($res->json('data'))->where('type', 'group:removed')->values();

    expect($removed)->toHaveCount(2);
    expect($removed[0]['account'])->toBeNull();
    expect($removed[0]['removed'])->toBe(['kind' => 'post', 'excerpt' => 'Selling my car', 'reason' => null]);
    expect($removed[1]['removed'])->toBe(['kind' => 'post', 'excerpt' => 'Cheap lenses, click here', 'reason' => 'spam']);
});

it('marks member milestones for founders and admins once', function () {
    config(['groups.notifications.milestones' => [3]]);
    [$owner, $group] = ntGroup();
    $admin = ntMember($group, null, 'admin');

    expect(ntRows($owner, 'group:milestone'))->toHaveCount(0);

    $third = ntMember($group);

    expect(ntRows($owner, 'group:milestone'))->toHaveCount(1);
    expect(ntRows($admin, 'group:milestone'))->toHaveCount(1);
    expect(ntRows($third, 'group:milestone'))->toHaveCount(0);

    ntMember($group);
    expect(ntRows($owner, 'group:milestone'))->toHaveCount(1);

    Passport::actingAs($owner, ['read']);
    $this->getJson('/api/v1.2/groups/notifications')
        ->assertOk()
        ->assertJsonPath('data.0.type', 'group:milestone')
        ->assertJsonPath('data.0.milestone', 3);
});

it('finds local people in mention links from other servers', function () {
    $alice = User::factory()->create(['username' => 'alice']);
    $bob = User::factory()->create(['username' => 'bob']);
    $host = config('pixelfed.domain.app');

    $found = GroupNotificationService::localProfiles([
        "https://{$host}/users/alice",
        "https://{$host}/@bob",
        'https://evil.example/users/alice',
        null,
    ]);

    expect(collect($found)->pluck('username')->sort()->values()->all())->toBe(['alice', 'bob']);
});

it('respects the switch for mentions', function () {
    [$owner, $group] = ntGroup();
    $member = ntMember($group);

    Passport::actingAs($member, ['read', 'write']);
    $this->putJson('/api/v1.2/groups/notifications/settings', ['types' => ['mentions' => false]])
        ->assertOk()
        ->assertJsonPath('types.mentions', false);

    Passport::actingAs($owner, ['read', 'write']);
    $this->postJson("/api/v1.2/groups/{$group->id}/posts", ['content' => "Hi @{$member->username}"])->assertCreated();

    expect(ntRows($member, 'group:mention'))->toHaveCount(0);
});
