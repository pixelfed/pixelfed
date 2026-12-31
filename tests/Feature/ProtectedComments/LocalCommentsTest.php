<?php

use App\Jobs\CommentPipeline\CommentPipeline;
use App\Jobs\StatusPipeline\StatusDelete;
use App\Jobs\StatusPipeline\StatusEntityLexer;
use App\Models\Follower;
use App\Models\GatedBlock;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Instance;
use App\Models\Media;
use App\Models\Mention;
use App\Models\Notification;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Models\UserFilter;
use App\Services\Federation\CapabilityService;
use App\Services\GatedConversationService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
    Bus::fake();

    config([
        'instance.enable_cc' => false,
        'federation.protected_comments.enabled' => true,
    ]);
});

function plcUser(): User
{
    $user = User::factory()->create();
    $user->last_active_at = now();
    $user->save();
    $user->refresh();

    return $user;
}

function plcOld(User $user): User
{
    $user->profile->created_at = now()->subMonth();
    $user->profile->save();

    return $user;
}

function plcRoot(User $owner, string $policy = 'followers', bool $hideNew = false, bool $locked = false): Status
{
    $root = Status::factory()->photo()->create(['profile_id' => $owner->profile_id]);

    GatedConversationService::protect($root, $policy, $hideNew, $locked);

    return $root->fresh();
}

function plcFollow(User $follower, User $target): void
{
    Follower::create(['profile_id' => $follower->profile_id, 'following_id' => $target->profile_id]);
}

function plcMedia(User $user): Media
{
    return Media::create([
        'profile_id' => $user->profile_id,
        'user_id' => $user->id,
        'media_path' => 'public/m/_v2/'.$user->profile_id.'/'.uniqid().'.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);
}

function plcComment(User $author, Status $parent, string $text = 'hello'): TestResponse
{
    Passport::actingAs($author, ['read', 'write']);

    return test()->postJson('/api/v1/statuses', ['status' => $text, 'in_reply_to_id' => $parent->id]);
}

function plcGated(int|string $statusId): GatedComment
{
    return GatedComment::where('status_id', $statusId)->firstOrFail();
}

function plcConversation(Status $root): GatedConversation
{
    return GatedConversation::where('status_id', $root->id)->firstOrFail();
}

describe('composing', function () {
    it('creates a protected post with the chosen policy', function () {
        $owner = plcUser();

        Passport::actingAs($owner, ['read', 'write']);

        $res = $this->postJson('/api/v1/statuses', [
            'status' => 'trail report',
            'media_ids' => [plcMedia($owner)->id],
            'protected_comments' => true,
            'comment_policy' => 'following',
            'hide_new_accounts' => true,
        ])->assertOk();

        $conversation = GatedConversation::where('status_id', $res->json('id'))->first();

        expect($conversation)->not->toBeNull()
            ->and($conversation->policyName())->toBe('following')
            ->and($conversation->hide_new_accounts)->toBeTrue()
            ->and($conversation->isLocked())->toBeFalse()
            ->and($res->json('protected_comments.enabled'))->toBeTrue();
    });

    it('turns Allow comments off into a lock', function () {
        $owner = plcUser();

        Passport::actingAs($owner, ['read', 'write']);

        $res = $this->postJson('/api/v1/statuses', [
            'status' => 'quiet one',
            'media_ids' => [plcMedia($owner)->id],
            'protected_comments' => true,
            'comments_disabled' => true,
        ])->assertOk();

        $conversation = GatedConversation::where('status_id', $res->json('id'))->firstOrFail();

        expect($conversation->isLocked())->toBeTrue()
            ->and($conversation->policyName())->toBe('followers')
            ->and((bool) Status::find($res->json('id'))->comments_disabled)->toBeFalse();
    });

    it('refuses followers-only posts and servers that turned it off', function () {
        $owner = plcUser();

        Passport::actingAs($owner, ['read', 'write']);

        $this->postJson('/api/v1/statuses', [
            'media_ids' => [plcMedia($owner)->id],
            'visibility' => 'private',
            'protected_comments' => true,
        ])->assertStatus(422);

        config(['federation.protected_comments.enabled' => false]);

        $this->postJson('/api/v1/statuses', [
            'media_ids' => [plcMedia($owner)->id],
            'protected_comments' => true,
        ])->assertStatus(422);

        expect(GatedConversation::count())->toBe(0);
    });
});

describe('commenting', function () {
    it('lets a follower in right away under the followers policy', function () {
        $owner = plcUser();
        $fan = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner);

        $res = plcComment($fan, $root)->assertOk();

        $comment = Status::find($res->json('id'));

        expect($comment->scope)->toBe('gated')
            ->and($comment->visibility)->toBe('direct')
            ->and(plcGated($comment->id)->stateName())->toBe('admitted')
            ->and(plcConversation($root)->comments_count)->toBe(1)
            ->and($res->json('visibility'))->toBe('public')
            ->and($res->json('comment_state'))->toBeNull();

        Bus::assertDispatched(CommentPipeline::class);
    });

    it('holds anyone else for approval and tells the owner', function () {
        $owner = plcUser();
        $stranger = plcUser();
        $root = plcRoot($owner);

        $res = plcComment($stranger, $root)->assertOk();

        expect(plcGated($res->json('id'))->stateName())->toBe('pending')
            ->and($res->json('comment_state'))->toBe('pending')
            ->and(plcConversation($root)->comments_count)->toBe(0)
            ->and(Notification::where('profile_id', $owner->profile_id)
                ->where('actor_id', $stranger->profile_id)
                ->where('action', GatedConversationService::REQUEST_ACTION)
                ->where('item_id', $root->id)
                ->exists())->toBeTrue();

        Bus::assertNotDispatched(CommentPipeline::class);
    });

    it('asks everyone under the anyone policy, except the owner', function () {
        $owner = plcUser();
        $fan = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner, 'anyone');

        expect(plcGated(plcComment($fan, $root)->assertOk()->json('id'))->stateName())->toBe('pending')
            ->and(plcGated(plcComment($owner, $root)->assertOk()->json('id'))->stateName())->toBe('admitted');
    });

    it('only lets mentioned people comment under the mentioned policy', function () {
        $owner = plcUser();
        $friend = plcUser();
        $stranger = plcUser();
        $root = plcRoot($owner, 'mentioned');

        Mention::create(['status_id' => $root->id, 'profile_id' => $friend->profile_id]);

        plcComment($stranger, $root)->assertStatus(422);

        expect(plcGated(plcComment($friend, $root)->assertOk()->json('id'))->stateName())->toBe('admitted');
    });

    it('holds new accounts when the owner asks for it', function () {
        $owner = plcUser();
        $fresh = plcUser();
        $settled = plcOld(plcUser());
        plcFollow($fresh, $owner);
        plcFollow($settled, $owner);
        $root = plcRoot($owner, 'followers', true);

        expect(plcGated(plcComment($fresh, $root)->assertOk()->json('id'))->stateName())->toBe('pending')
            ->and(plcGated(plcComment($settled, $root)->assertOk()->json('id'))->stateName())->toBe('admitted');
    });

    it('refuses comments when locked or blocked', function () {
        $owner = plcUser();
        $fan = plcUser();
        $blocked = plcUser();
        $hated = plcUser();
        plcFollow($fan, $owner);
        $locked = plcRoot($owner, 'followers', false, true);
        $open = plcRoot($owner);

        plcComment($fan, $locked)->assertStatus(422);

        GatedBlock::create(['owner_profile_id' => $owner->profile_id, 'target_profile_id' => $blocked->profile_id]);
        plcComment($blocked, $open)->assertStatus(422);

        UserFilter::create([
            'user_id' => $owner->profile_id,
            'filterable_id' => $hated->profile_id,
            'filterable_type' => Profile::class,
            'filter_type' => 'block',
        ]);
        plcComment($hated, $open)->assertStatus(422);

        expect(GatedComment::count())->toBe(0);
    });

    it('caps how many comments one person can have waiting on a post', function () {
        $owner = plcUser();
        $stranger = plcUser();
        $root = plcRoot($owner);

        foreach (range(1, GatedConversationService::PENDING_PER_COMMENTER) as $i) {
            plcComment($stranger, $root, "try {$i}")->assertOk();
        }

        plcComment($stranger, $root, 'one more')->assertStatus(429);
    });

    it('only allows replies to admitted comments', function () {
        $owner = plcUser();
        $stranger = plcUser();
        $fan = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner);

        $pending = Status::find(plcComment($stranger, $root)->assertOk()->json('id'));
        $admitted = Status::find(plcComment($fan, $root)->assertOk()->json('id'));

        plcComment($fan, $pending)->assertNotFound();

        $reply = plcComment($fan, $admitted)->assertOk()->json('id');

        expect(plcGated($reply)->parent_url)->toBe($admitted->url())
            ->and(plcGated($reply)->conversation_id)->toBe(plcConversation($root)->id);
    });
});

describe('reviewing', function () {
    it('lets the owner approve a request', function () {
        $owner = plcUser();
        $stranger = plcUser();
        $root = plcRoot($owner);
        $commentId = plcComment($stranger, $root)->assertOk()->json('id');

        Passport::actingAs($owner, ['read', 'write']);

        $requests = $this->getJson("/api/v1.2/statuses/{$root->id}/comment-requests")->assertOk()->json();

        expect($requests)->toHaveCount(1)
            ->and($requests[0]['status']['id'])->toBe((string) $commentId);

        $this->postJson("/api/v1.2/comment-requests/{$requests[0]['id']}/approve", ['comment_revision' => $requests[0]['comment_revision']])
            ->assertOk()
            ->assertJsonPath('state', 'admitted');

        expect(plcConversation($root)->comments_count)->toBe(1)
            ->and((int) $root->fresh()->reply_count)->toBe(1)
            ->and(Notification::where('action', GatedConversationService::REQUEST_ACTION)->exists())->toBeFalse()
            ->and(Notification::where('profile_id', $stranger->profile_id)->where('action', GatedConversationService::APPROVED_ACTION)->exists())->toBeTrue();

        Bus::assertDispatched(StatusEntityLexer::class);

        $this->postJson("/api/v1.2/comment-requests/{$requests[0]['id']}/approve", ['comment_revision' => 1])->assertStatus(409);
    });

    it('lets the owner decline a request, which only its author still sees', function () {
        $owner = plcUser();
        $stranger = plcUser();
        $other = plcUser();
        $root = plcRoot($owner);
        $commentId = plcComment($stranger, $root)->assertOk()->json('id');

        Passport::actingAs($owner, ['read', 'write']);
        $this->postJson('/api/v1.2/comment-requests/'.plcGated($commentId)->id.'/decline', ['comment_revision' => 1])
            ->assertOk()
            ->assertJsonPath('state', 'declined');

        Passport::actingAs($stranger, ['read']);
        $this->getJson("/api/v1/statuses/{$commentId}")->assertOk()->assertJsonPath('comment_state', 'declined');

        Passport::actingAs($other, ['read']);
        expect($this->getJson("/api/v1/statuses/{$commentId}")->status())->not->toBe(200);
    });

    it('keeps requests to the owner', function () {
        $owner = plcUser();
        $stranger = plcUser();
        $root = plcRoot($owner);
        $commentId = plcComment($stranger, $root)->assertOk()->json('id');

        Passport::actingAs($stranger, ['read', 'write']);

        $this->getJson("/api/v1.2/statuses/{$root->id}/comment-requests")->assertNotFound();
        $this->postJson('/api/v1.2/comment-requests/'.plcGated($commentId)->id.'/approve')->assertNotFound();

        expect(plcGated($commentId)->stateName())->toBe('pending');
    });

    it('lets the owner remove an admitted comment', function () {
        $owner = plcUser();
        $fan = plcUser();
        $other = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner);
        $commentId = plcComment($fan, $root)->assertOk()->json('id');

        Passport::actingAs($owner, ['read', 'write']);
        $this->deleteJson("/api/v1.2/statuses/{$root->id}/comments/{$commentId}")
            ->assertOk()
            ->assertJsonPath('state', 'removed');

        expect(plcConversation($root)->comments_count)->toBe(0);

        Passport::actingAs($other, ['read']);
        expect($this->getJson("/api/v1/statuses/{$commentId}")->status())->not->toBe(200);
    });

    it('declines waiting requests when the owner blocks someone from their posts', function () {
        $owner = plcUser();
        $stranger = plcUser();
        $root = plcRoot($owner);
        $commentId = plcComment($stranger, $root)->assertOk()->json('id');

        Passport::actingAs($owner, ['read', 'write']);

        $block = $this->postJson('/api/v1.2/comment-blocks', ['account_id' => $stranger->profile_id])
            ->assertOk()
            ->assertJsonPath('account.id', (string) $stranger->profile_id)
            ->assertJsonPath('status_id', null)
            ->json();

        expect(plcGated($commentId)->stateName())->toBe('declined');

        plcComment($stranger, plcRoot($owner))->assertStatus(422);

        Passport::actingAs($owner, ['read', 'write']);
        $this->getJson('/api/v1.2/comment-blocks')->assertOk()->assertJsonCount(1);
        $this->deleteJson("/api/v1.2/comment-blocks/{$block['id']}")->assertOk();

        expect(GatedBlock::count())->toBe(0);
    });
});

describe('reading', function () {
    it('lists admitted comments for everyone and waiting ones for their authors', function () {
        $owner = plcUser();
        $fan = plcUser();
        $stranger = plcUser();
        $other = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner);
        $admitted = plcComment($fan, $root)->assertOk()->json('id');
        $pending = plcComment($stranger, $root)->assertOk()->json('id');

        Passport::actingAs($other, ['read']);
        $ids = collect($this->getJson("/api/v1.2/statuses/{$root->id}/comments")->assertOk()->json('data'))->pluck('id')->all();

        expect($ids)->toBe([(string) $admitted]);

        Passport::actingAs($stranger, ['read']);
        $data = collect($this->getJson("/api/v1.2/statuses/{$root->id}/comments")->assertOk()->json('data'))->keyBy('id');

        expect($data->pluck('id')->all())->toBe([(string) $admitted, (string) $pending])
            ->and($data[(string) $pending]['comment_state'])->toBe('pending')
            ->and($data[(string) $admitted]['visibility'])->toBe('public');
    });

    it('shows admitted comments on the logged-out post page', function () {
        $owner = plcUser();
        $fan = plcUser();
        $stranger = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner);
        $admitted = plcComment($fan, $root)->assertOk()->json('id');
        plcComment($stranger, $root)->assertOk();

        app('auth')->forgetGuards();

        $ids = collect($this->getJson("/api/v1.2/public/statuses/{$root->id}/context")->assertOk()->json('descendants'))->pluck('id')->all();

        expect($ids)->toBe([(string) $admitted]);
    });

    it('lets people like admitted comments only', function () {
        $owner = plcUser();
        $fan = plcUser();
        $stranger = plcUser();
        $other = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner);
        $admitted = plcComment($fan, $root)->assertOk()->json('id');
        $pending = plcComment($stranger, $root)->assertOk()->json('id');

        Passport::actingAs($other, ['read', 'write']);

        $this->postJson("/api/v1/statuses/{$admitted}/favourite")->assertOk()->assertJsonPath('favourited', true);
        expect($this->postJson("/api/v1/statuses/{$pending}/favourite")->status())->not->toBe(200);
    });

    it('tells each viewer whether they can comment', function () {
        $owner = plcUser();
        $fan = plcUser();
        $stranger = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner);
        plcComment($stranger, $root)->assertOk();

        Passport::actingAs($fan, ['read']);
        $this->getJson("/api/v1.2/statuses/{$root->id}/comment-settings")
            ->assertOk()
            ->assertJsonPath('can_comment', 'yes')
            ->assertJsonMissingPath('pending_count');

        Passport::actingAs(plcUser(), ['read']);
        $this->getJson("/api/v1.2/statuses/{$root->id}/comment-settings")->assertOk()->assertJsonPath('can_comment', 'ask');

        Passport::actingAs($owner, ['read', 'write']);
        $this->getJson("/api/v1.2/statuses/{$root->id}/comment-settings")
            ->assertOk()
            ->assertJsonPath('pending_count', 1)
            ->assertJsonPath('hide_new_accounts', false);

        $this->patchJson("/api/v1.2/statuses/{$root->id}/comment-settings", ['policy' => 'anyone', 'locked' => true])
            ->assertOk()
            ->assertJsonPath('policy', 'anyone')
            ->assertJsonPath('locked', true);

        Passport::actingAs($fan, ['read', 'write']);
        $this->getJson("/api/v1.2/statuses/{$root->id}/comment-settings")->assertOk()->assertJsonPath('can_comment', 'no');
        $this->patchJson("/api/v1.2/statuses/{$root->id}/comment-settings", ['locked' => false])->assertNotFound();
    });

    it('counts followers the post would reach', function () {
        $owner = plcUser();
        plcFollow(plcUser(), $owner);

        Instance::create([
            'domain' => 'peer.example',
            'software' => 'pixelfed',
            'capabilities' => ['implements' => [CapabilityService::GATED_CONVERSATIONS]],
        ]);
        Instance::create(['domain' => 'other.example', 'software' => 'mastodon']);

        foreach (['peer.example', 'other.example'] as $domain) {
            $remote = Profile::factory()->remote()->create(['domain' => $domain, 'username' => "@bob@{$domain}"]);
            Follower::create(['profile_id' => $remote->id, 'following_id' => $owner->profile_id]);
        }

        Passport::actingAs($owner, ['read']);

        $this->getJson('/api/v1.2/compose/protected-reach')
            ->assertOk()
            ->assertJsonPath('followers', 3)
            ->assertJsonPath('reachable', 2);
    });
});

describe('sharing and quoting', function () {
    it('refuses shares and quotes of protected posts for now', function () {
        $owner = plcUser();
        $fan = plcUser();
        $root = plcRoot($owner);

        Passport::actingAs($fan, ['read', 'write']);

        $this->postJson("/api/v1/statuses/{$root->id}/reblog")->assertStatus(422);
        $this->postJson('/api/v1.2/statuses', ['status' => 'look', 'quoted_status_id' => $root->id])->assertStatus(422);
    });
});

describe('deleting', function () {
    it('withdraws a waiting comment without touching reply counts', function () {
        $owner = plcUser();
        $stranger = plcUser();
        $root = plcRoot($owner);
        $root->update(['reply_count' => 5]);
        $comment = Status::find(plcComment($stranger, $root)->assertOk()->json('id'));

        (new StatusDelete($comment))->handle();

        expect(plcGated($comment->id)->stateName())->toBe('withdrawn')
            ->and((int) $root->fresh()->reply_count)->toBe(5)
            ->and(Notification::where('action', GatedConversationService::REQUEST_ACTION)->exists())->toBeFalse();
    });

    it('takes an admitted comment out of the counts when its author deletes it', function () {
        $owner = plcUser();
        $fan = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner);
        $comment = Status::find(plcComment($fan, $root)->assertOk()->json('id'));
        $root->update(['reply_count' => 1]);

        (new StatusDelete($comment))->handle();

        expect(plcGated($comment->id)->stateName())->toBe('withdrawn')
            ->and(plcConversation($root)->comments_count)->toBe(0)
            ->and((int) $root->fresh()->reply_count)->toBe(0);
    });

    it('cleans up the conversation when the post is deleted', function () {
        $owner = plcUser();
        $fan = plcUser();
        plcFollow($fan, $owner);
        $root = plcRoot($owner);
        plcComment($fan, $root)->assertOk();

        (new StatusDelete($root))->handle();

        expect(GatedConversation::count())->toBe(0)
            ->and(GatedComment::count())->toBe(0);

        Bus::assertDispatched(StatusDelete::class);
    });
});
