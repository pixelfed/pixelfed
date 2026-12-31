<?php

use App\Jobs\DeletePipeline\DeleteAccountPipeline;
use App\Jobs\DeletePipeline\DeleteRemoteProfilePipeline;
use App\Models\Circle;
use App\Models\CircleProfile;
use App\Models\GatedBlock;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Instance;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\CircleService;
use App\Services\Federation\CapabilityService;
use App\Services\GatedConversationService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    config([
        'federation.activitypub.enabled' => true,
        'federation.protected_comments.enabled' => true,
    ]);
});

function pdelUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function pdelRemote(string $username = 'bob', string $domain = 'peer.example'): Profile
{
    Instance::query()->firstOrCreate(
        ['domain' => $domain],
        ['software' => 'pixelfed', 'capabilities' => ['implements' => [CapabilityService::GATED_CONVERSATIONS]]]
    );

    $actor = "https://{$domain}/users/{$username}";

    return Profile::factory()->remote()->create([
        'domain' => $domain,
        'username' => "@{$username}@{$domain}",
        'remote_url' => $actor,
        'inbox_url' => "{$actor}/inbox",
        'sharedInbox' => "https://{$domain}/inbox",
        'last_fetched_at' => now(),
    ])->fresh();
}

function pdelMirror(Profile $owner, array $members): Circle
{
    $circle = Circle::create([
        'profile_id' => $owner->id,
        'name' => 'Trail crew',
        'remote_url' => $owner->remote_url.'/circles/7',
        'scope' => 'private',
        'active' => true,
    ]);

    foreach ($members as $member) {
        CircleProfile::create(['circle_id' => $circle->id, 'profile_id' => $member->id, 'owner_id' => $owner->id]);
    }

    return $circle;
}

function pdelComment(Status $root, Profile $author, int $state): GatedComment
{
    $comment = Status::factory()->create([
        'profile_id' => $author->id,
        'in_reply_to_id' => $root->id,
        'in_reply_to_profile_id' => $root->profile_id,
        'scope' => GatedConversationService::SCOPE,
        'visibility' => GatedConversationService::VISIBILITY,
        'local' => true,
    ]);

    return GatedComment::create([
        'conversation_id' => GatedConversation::where('status_id', $root->id)->value('id'),
        'status_id' => $comment->id,
        'object_url' => $comment->url(),
        'profile_id' => $author->id,
        'state' => $state,
    ]);
}

function pdelRoot(User $owner): Status
{
    $root = Status::factory()->photo()->create(['profile_id' => $owner->profile_id, 'local' => true]);

    GatedConversationService::protect($root, 'followers', false, false);

    return $root->fresh();
}

describe('deleting a local account', function () {
    it('deletes its circles and takes it out of other circles', function () {
        $owner = pdelUser();
        $member = pdelUser();
        $other = pdelUser();

        $mine = CircleService::create($owner->profile, 'Close friends');
        CircleService::add($mine, $member->profile);
        $theirs = CircleService::create($other->profile, 'Trail crew');
        CircleService::add($theirs, $owner->profile);
        CircleService::add($theirs, $member->profile);

        (new DeleteAccountPipeline($owner))->handle();

        expect(Circle::whereKey($mine->id)->exists())->toBeFalse()
            ->and(CircleProfile::where('circle_id', $mine->id)->exists())->toBeFalse()
            ->and(CircleProfile::where('profile_id', $owner->profile_id)->exists())->toBeFalse()
            ->and($theirs->fresh()->members_count)->toBe(1)
            ->and(CircleService::memberIds($theirs->id))->toBe([(int) $member->profile_id]);
    });

    it('drops a circle mirrored from another server once nobody here is in it', function () {
        $bob = pdelRemote();
        $carol = pdelUser();
        $dave = pdelUser();
        $lonely = pdelMirror($bob, [$carol->profile, pdelRemote('erin')]);
        $shared = pdelMirror(pdelRemote('fay'), [$carol->profile, $dave->profile]);

        (new DeleteAccountPipeline($carol))->handle();

        expect(Circle::whereKey($lonely->id)->exists())->toBeFalse()
            ->and(CircleProfile::where('circle_id', $lonely->id)->exists())->toBeFalse()
            ->and(Circle::whereKey($shared->id)->exists())->toBeTrue()
            ->and(CircleService::memberIds($shared->id))->toBe([(int) $dave->profile_id]);
    });

    it('removes its comment blocks and finished comment records', function () {
        $owner = pdelUser();
        $author = pdelUser();
        $root = pdelRoot($owner);
        $conversationId = (int) GatedConversation::where('status_id', $root->id)->value('id');

        GatedBlock::create(['owner_profile_id' => $author->profile_id, 'target_profile_id' => $owner->profile_id]);
        GatedBlock::create(['owner_profile_id' => $owner->profile_id, 'conversation_id' => $conversationId, 'target_profile_id' => $author->profile_id]);
        $kept = GatedBlock::create(['owner_profile_id' => $owner->profile_id, 'target_domain' => 'spam.example']);

        pdelComment($root, $author->profile, GatedComment::STATE_DECLINED);
        pdelComment($root, $author->profile, GatedComment::STATE_WITHDRAWN);
        $pending = pdelComment($root, $author->profile, GatedComment::STATE_PENDING);

        (new DeleteAccountPipeline($author))->handle();

        expect(GatedBlock::query()->pluck('id')->map(fn ($id) => (string) $id)->all())->toBe([(string) $kept->id])
            ->and(GatedComment::where('profile_id', $author->profile_id)->pluck('id')->map(fn ($id) => (string) $id)->all())
            ->toBe([(string) $pending->id]);
    });

    it('forgets a waiting comment when its author is being deleted', function () {
        $owner = pdelUser();
        $author = pdelUser();
        $gated = pdelComment(pdelRoot($owner), $author->profile, GatedComment::STATE_PENDING);

        $author->profile->forceFill(['status' => 'delete'])->saveQuietly();

        GatedConversationService::withdrawn(Status::findOrFail($gated->status_id));

        expect(GatedComment::whereKey($gated->id)->exists())->toBeFalse();
    });

    it('keeps the record when a comment is withdrawn by someone still here', function () {
        $owner = pdelUser();
        $author = pdelUser();
        $gated = pdelComment(pdelRoot($owner), $author->profile, GatedComment::STATE_PENDING);

        GatedConversationService::withdrawn(Status::findOrFail($gated->status_id));

        expect($gated->fresh()->state)->toBe(GatedComment::STATE_WITHDRAWN);
    });
});

describe('deleting a remote account', function () {
    it('takes it out of circles here and drops the circles it owns', function () {
        $owner = pdelUser();
        $carol = pdelUser();
        $bob = pdelRemote();

        $circle = CircleService::create($owner->profile, 'Close friends');
        CircleService::add($circle, $bob);
        CircleService::add($circle, $carol->profile);
        $mirror = pdelMirror($bob, [$owner->profile]);

        (new DeleteRemoteProfilePipeline($bob))->handle();

        expect($circle->fresh()->members_count)->toBe(1)
            ->and(CircleService::isMember($circle->id, $bob->id))->toBeFalse()
            ->and(Circle::whereKey($mirror->id)->exists())->toBeFalse()
            ->and(CircleProfile::where('circle_id', $mirror->id)->exists())->toBeFalse();
    });

    it('removes comment blocks aimed at it', function () {
        $owner = pdelUser();
        $bob = pdelRemote();

        GatedBlock::create(['owner_profile_id' => $owner->profile_id, 'target_profile_id' => $bob->id]);

        (new DeleteRemoteProfilePipeline($bob))->handle();

        expect(GatedBlock::query()->exists())->toBeFalse();
    });
});
