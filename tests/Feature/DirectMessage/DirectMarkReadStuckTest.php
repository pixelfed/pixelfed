<?php

use App\Models\DmConversationParticipant;
use App\Models\DmMessage;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

require_once __DIR__.'/helpers.php';

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::spy();
    Queue::fake();
    Http::fake();

    $this->withoutMiddleware(ThrottleRequests::class);

    config([
        'instance.enable_cc' => false,
        'federation.activitypub.enabled' => true,
        'snowflake.datacenter_id' => 1,
        'snowflake.worker_id' => 1,
    ]);
});

function stuckThread($test, $sender, $recipient, string $text): string
{
    Passport::actingAs($sender, ['read', 'write']);

    $id = $test->postJson('/api/v1.1/direct/conversations', ['recipient_ids' => [$recipient->profile_id]])->json('id');
    $test->postJson("/api/v1.1/direct/conversations/{$id}/messages", ['message' => $text])->assertCreated();

    return (string) $id;
}

function stuckUnread(string $conversationId, $user): int
{
    return (int) DmConversationParticipant::where('conversation_id', $conversationId)
        ->where('profile_id', $user->profile_id)
        ->value('unread_count');
}

function stuckSetUnread(string $conversationId, $user, int $count): void
{
    DmConversationParticipant::where('conversation_id', $conversationId)
        ->where('profile_id', $user->profile_id)
        ->update(['unread_count' => $count]);
}

it('clears the unread count of a conversation with no messages left', function () {
    $alice = dmLocalUser();
    $bob = dmLocalUser();
    dmFollow(dmProfile($alice), dmProfile($bob));

    $id = stuckThread($this, $bob, $alice, 'hi');
    DmMessage::where('conversation_id', $id)->delete();
    stuckSetUnread($id, $alice, 2);

    Passport::actingAs($alice, ['read', 'write']);

    $this->postJson("/api/v1.1/direct/conversations/{$id}/read")->assertOk();

    expect(stuckUnread($id, $alice))->toBe(0);
});

it('clears empty conversations when marking everything as read', function () {
    $alice = dmLocalUser();
    $bob = dmLocalUser();
    dmFollow(dmProfile($alice), dmProfile($bob));

    $id = stuckThread($this, $bob, $alice, 'hi');
    DmMessage::where('conversation_id', $id)->delete();
    stuckSetUnread($id, $alice, 1);

    Passport::actingAs($alice, ['read', 'write']);

    $this->postJson('/api/v1.2/direct/conversations/read')
        ->assertOk()
        ->assertJsonPath('counts.primary', 0);

    expect(stuckUnread($id, $alice))->toBe(0);
});

it('corrects a count that drifted on a conversation already read', function () {
    $alice = dmLocalUser();
    $bob = dmLocalUser();
    dmFollow(dmProfile($alice), dmProfile($bob));

    $id = stuckThread($this, $bob, $alice, 'hi');

    Passport::actingAs($alice, ['read', 'write']);
    $this->postJson("/api/v1.1/direct/conversations/{$id}/read")->assertOk();

    stuckSetUnread($id, $alice, 3);

    $this->postJson("/api/v1.1/direct/conversations/{$id}/read")->assertOk();

    expect(stuckUnread($id, $alice))->toBe(0);
});

it('leaves newer messages unread when reading up to an earlier one', function () {
    $alice = dmLocalUser();
    $bob = dmLocalUser();
    dmFollow(dmProfile($alice), dmProfile($bob));

    $id = stuckThread($this, $bob, $alice, 'first');
    Passport::actingAs($bob, ['read', 'write']);
    $this->postJson("/api/v1.1/direct/conversations/{$id}/messages", ['message' => 'second'])->assertCreated();

    $first = (int) DmMessage::where('conversation_id', $id)->min('id');

    Passport::actingAs($alice, ['read', 'write']);
    $this->postJson("/api/v1.1/direct/conversations/{$id}/read", ['message_id' => $first])->assertOk();

    expect(stuckUnread($id, $alice))->toBe(1);
});
