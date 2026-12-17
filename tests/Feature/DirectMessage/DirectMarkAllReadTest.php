<?php

use App\Models\DmConversationParticipant;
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

function dmSendTo($test, $sender, $recipient, string $text): string
{
    Passport::actingAs($sender, ['read', 'write']);

    $id = $test->postJson('/api/v1.1/direct/conversations', ['recipient_ids' => [$recipient->profile_id]])->json('id');
    $test->postJson("/api/v1.1/direct/conversations/{$id}/messages", ['message' => $text])->assertCreated();

    return (string) $id;
}

describe('marking every conversation as read', function () {
    it('clears unread conversations in the primary inbox and leaves requests alone', function () {
        $alice = dmLocalUser(publicDm: false);
        $bob = dmLocalUser();
        $carol = dmLocalUser();
        $dave = dmLocalUser();

        dmFollow(dmProfile($alice), dmProfile($bob));
        dmFollow(dmProfile($alice), dmProfile($carol));

        $first = dmSendTo($this, $bob, $alice, 'hi');
        $second = dmSendTo($this, $carol, $alice, 'hello');
        $request = dmSendTo($this, $dave, $alice, 'hey there');

        Passport::actingAs($alice, ['read', 'write']);

        $this->getJson('/api/v1.1/direct/unread_count')
            ->assertJsonPath('primary', 2)
            ->assertJsonPath('requests', 1);

        $this->postJson('/api/v1.2/direct/conversations/read')
            ->assertOk()
            ->assertJsonPath('marked', 2)
            ->assertJsonPath('counts.primary', 0)
            ->assertJsonPath('counts.requests', 1);

        $unread = fn (string $id) => DmConversationParticipant::where('conversation_id', $id)
            ->where('profile_id', $alice->profile_id)
            ->value('unread_count');

        expect($unread($first))->toBe(0)
            ->and($unread($second))->toBe(0)
            ->and($unread($request))->toBe(1);
    });

    it('marks one inbox at a time when given a filter', function () {
        $alice = dmLocalUser(publicDm: false);
        $dave = dmLocalUser();

        $request = dmSendTo($this, $dave, $alice, 'hey there');

        Passport::actingAs($alice, ['read', 'write']);

        $this->postJson('/api/v1.2/direct/conversations/read', ['filter' => 'requests'])
            ->assertOk()
            ->assertJsonPath('marked', 1);

        expect(DmConversationParticipant::where('conversation_id', $request)->where('profile_id', $alice->profile_id)->value('unread_count'))->toBe(0)
            ->and(DmConversationParticipant::where('conversation_id', $request)->where('profile_id', $alice->profile_id)->value('state'))->toBe(DmConversationParticipant::STATE_REQUEST);
    });

    it('reports nothing to do when everything is already read', function () {
        $alice = dmLocalUser();

        Passport::actingAs($alice, ['read', 'write']);

        $this->postJson('/api/v1.2/direct/conversations/read')
            ->assertOk()
            ->assertJsonPath('marked', 0);
    });

    it('rejects an unknown inbox', function () {
        $alice = dmLocalUser();

        Passport::actingAs($alice, ['read', 'write']);

        $this->postJson('/api/v1.2/direct/conversations/read', ['filter' => 'archive'])->assertStatus(422);
    });

    it('needs the write scope', function () {
        $alice = dmLocalUser();

        Passport::actingAs($alice, ['read']);

        $this->postJson('/api/v1.2/direct/conversations/read')->assertForbidden();
    });
});
