<?php

use App\Jobs\Federation\DeliverGroupActivity;
use App\Jobs\Federation\DeliverMemberActivity;
use App\Jobs\GroupsPipeline\RemoteGroupSyncPipeline;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\GroupReport;
use App\Models\Profile;
use App\Models\User;
use App\Services\GroupService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    config([
        'instance.enable_cc' => false,
        'instance.restricted.enabled' => false,
        'groups.enabled' => true,
        'groups.federation' => true,
        'groups.federation_remote' => true,
        'federation.activitypub.enabled' => true,
    ]);

    Bus::fake([DeliverGroupActivity::class, DeliverMemberActivity::class, RemoteGroupSyncPipeline::class]);
});

afterEach(function () {
    Redis::flushdb();
});

function grfUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function grfJoin(Group $group, User $user, string $role = 'member'): void
{
    $member = new GroupMember;
    $member->group_id = $group->id;
    $member->profile_id = $user->profile_id;
    $member->role = $role;
    $member->local_group = $group->local;
    $member->local_profile = true;
    $member->join_request = false;
    $member->approved_at = now();
    $member->save();
}

function grfLocal(User $owner): Group
{
    $group = new Group;
    $group->profile_id = $owner->profile_id;
    $group->name = 'Film Talk';
    $group->local = true;
    $group->is_private = false;
    $group->local_only = false;
    $group->discoverable = true;
    $group->save();

    grfJoin($group, $owner, 'founder');
    GroupService::del($group->id);

    return $group->fresh();
}

function grfRemote(): Group
{
    $actor = Profile::factory()->remote()->create([
        'username' => '@film@lemmy.example',
        'domain' => 'lemmy.example',
        'remote_url' => 'https://lemmy.example/c/film',
        'inbox_url' => 'https://lemmy.example/c/film/inbox',
        'last_fetched_at' => now(),
    ]);

    $group = new Group;
    $group->local = false;
    $group->remote_url = 'https://lemmy.example/c/film';
    $group->inbox_url = 'https://lemmy.example/c/film/inbox';
    $group->acct = 'film@lemmy.example';
    $group->domain = 'lemmy.example';
    $group->actor_id = $actor->id;
    $group->name = 'Film';
    $group->activitypub = true;
    $group->discoverable = true;
    $group->is_private = false;
    $group->local_only = false;
    $group->metadata = [
        'url' => 'https://lemmy.example/c/film',
        'software' => 'lemmy',
        'backfilled_at' => now()->toAtomString(),
    ];
    $group->remote_fetched_at = now();
    $group->save();

    GroupService::del($group->id);

    return $group->fresh();
}

function grfAuthor(): Profile
{
    return Profile::factory()->remote()->create([
        'username' => '@seller@spam.example',
        'domain' => 'spam.example',
        'remote_url' => 'https://spam.example/u/seller',
        'inbox_url' => 'https://spam.example/u/seller/inbox',
    ]);
}

function grfPost(Group $group, int $profileId, ?string $remoteUrl = null): GroupPost
{
    $post = new GroupPost;
    $post->group_id = $group->id;
    $post->profile_id = $profileId;
    $post->type = 'text';
    $post->caption = 'Cheap lenses, DM me';
    $post->visibility = 'public';
    $post->remote_url = $remoteUrl;
    $post->save();

    return $post;
}

it('sends a report on a post in a group on another server to that group', function () {
    $user = grfUser();
    $group = grfRemote();
    grfJoin($group, $user);
    $post = grfPost($group, grfAuthor()->id, 'https://lemmy.example/post/41');

    Passport::actingAs($user, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/reports", [
        'item_type' => 'post',
        'item_id' => $post->id,
        'type' => 'spam',
        'comment' => 'Same link in every thread',
    ])->assertCreated()->assertJsonPath('forwarded_to', 'lemmy.example');

    Bus::assertDispatched(DeliverMemberActivity::class, function (DeliverMemberActivity $job) use ($user, $group) {
        $activity = $job->activity();

        return $activity['type'] === 'Flag'
            && $job->profileId() === (int) $user->profile_id
            && $job->inboxes() === ['https://lemmy.example/c/film/inbox']
            && $activity['actor'] === $user->profile->permalink()
            && $activity['object'] === 'https://lemmy.example/post/41'
            && $activity['to'] === [$group->remote_url]
            && ! array_key_exists('cc', $activity)
            && $activity['summary'] === 'Spam: Same link in every thread';
    });

    $report = GroupReport::firstOrFail();
    $metadata = json_decode($report->metadata, true);

    expect($metadata['comment'])->toBe('Same link in every thread')
        ->and($metadata['forwarded_to'])->toBe('lemmy.example')
        ->and($metadata)->not->toHaveKey('domain');
});

it('sends a comment report with the comment\'s own id', function () {
    $user = grfUser();
    $group = grfRemote();
    grfJoin($group, $user);
    $author = grfAuthor();
    $post = grfPost($group, $author->id, 'https://lemmy.example/post/41');
    $comment = GroupComment::create([
        'group_id' => $group->id,
        'profile_id' => $author->id,
        'status_id' => $post->id,
        'caption' => 'Buy now',
        'type' => 'text',
        'remote_url' => 'https://lemmy.example/comment/7',
    ]);

    Passport::actingAs($user, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/reports", [
        'item_type' => 'comment',
        'item_id' => $comment->id,
        'type' => 'scam',
    ])->assertCreated();

    Bus::assertDispatched(DeliverMemberActivity::class, fn (DeliverMemberActivity $job) => $job->activity()['type'] === 'Flag'
        && $job->activity()['object'] === 'https://lemmy.example/comment/7'
        && $job->activity()['summary'] === 'Scam or fraud');
});

it('keeps reports in groups hosted here on this server, with the note for moderators', function () {
    $owner = grfUser();
    $user = grfUser();
    $group = grfLocal($owner);
    grfJoin($group, $user);
    $post = grfPost($group, $owner->profile_id);

    Passport::actingAs($user, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/reports", [
        'item_type' => 'post',
        'item_id' => $post->id,
        'type' => 'abusive',
        'comment' => 'Mocking a new member',
    ])->assertCreated()->assertJsonPath('forwarded_to', null);

    Bus::assertNotDispatched(DeliverMemberActivity::class);

    Passport::actingAs($owner, ['read', 'write']);

    $this->getJson("/api/v1.2/groups/{$group->id}/reports")
        ->assertOk()
        ->assertJsonPath('data.0.notes.0.text', 'Mocking a new member')
        ->assertJsonPath('data.0.notes.0.domain', null);
});

it('refuses a note longer than 500 characters', function () {
    $user = grfUser();
    $group = grfRemote();
    grfJoin($group, $user);
    $post = grfPost($group, grfAuthor()->id, 'https://lemmy.example/post/41');

    Passport::actingAs($user, ['read', 'write']);

    $this->postJson("/api/v1.2/groups/{$group->id}/reports", [
        'item_type' => 'post',
        'item_id' => $post->id,
        'type' => 'spam',
        'comment' => str_repeat('a', 501),
    ])->assertUnprocessable();

    Bus::assertNotDispatched(DeliverMemberActivity::class);
    expect(GroupReport::count())->toBe(0);
});

it('reads the reason back from a report sent by another server', function () {
    expect(GroupReport::fromSummary('Harassment or abuse: called me names'))->toBe(['type' => 'abusive', 'note' => 'called me names'])
        ->and(GroupReport::fromSummary('Spam'))->toBe(['type' => 'spam', 'note' => null])
        ->and(GroupReport::fromSummary('this account is spam'))->toBe(['type' => 'spam', 'note' => 'this account is spam'])
        ->and(GroupReport::fromSummary('off topic'))->toBe(['type' => 'other', 'note' => 'off topic'])
        ->and(GroupReport::summary('copyright', null))->toBe('Copyright');
});
