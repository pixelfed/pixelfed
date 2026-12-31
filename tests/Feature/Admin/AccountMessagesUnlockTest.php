<?php

use App\Models\DmConversation;
use App\Models\User;
use App\Services\DirectMessageService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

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

function amuUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function amuConversation(): array
{
    $owner = amuUser();
    $other = amuUser();
    $service = app(DirectMessageService::class);
    $conversation = $service->findOrCreateDm($other->profile, $owner->profile);
    $message = $service->storeMessage($conversation, $other->profile, ['body' => 'Meet me behind the station']);

    return [$owner, $conversation, $message];
}

function amuPath(User $owner, DmConversation $conversation): string
{
    return "/api/v1.2/admin/users/{$owner->id}/messages/{$conversation->id}";
}

function amuGrantKey(User $admin, DmConversation $conversation): string
{
    return 'pf:admin:dm-grant:'.$admin->id.':'.$conversation->id;
}

it('opens a conversation once a reason is given', function () {
    [$owner, $conversation] = amuConversation();
    actingAsAdminApi();

    $this->getJson(amuPath($owner, $conversation))
        ->assertForbidden()
        ->assertJsonPath('error', 'Open this conversation with a reason first.');

    $this->postJson(amuPath($owner, $conversation).'/unlock', [
        'reason' => 'investigation',
        'note' => 'Checking a harassment claim',
    ])->assertOk();

    $this->getJson(amuPath($owner, $conversation))
        ->assertOk()
        ->assertJsonPath('messages.0.text', 'Meet me behind the station');
});

it('still opens the conversation when the cache returns the time as a string, like Redis does', function () {
    [$owner, $conversation, $message] = amuConversation();
    $admin = actingAsAdminApi();

    $this->postJson(amuPath($owner, $conversation).'/unlock', [
        'reason' => 'legal',
        'note' => 'Court order 2291',
    ])->assertOk();

    Cache::put(amuGrantKey($admin, $conversation), (string) now()->addMinutes(30)->getTimestamp(), now()->addMinutes(30));

    $this->getJson(amuPath($owner, $conversation))
        ->assertOk()
        ->assertJsonPath('messages.0.text', 'Meet me behind the station');

    $this->getJson("/api/v1.2/admin/users/{$owner->id}/messages")
        ->assertOk()
        ->assertJsonPath('data.0.id', (string) $conversation->id)
        ->assertJsonPath('data.0.unlocked_until', fn ($value) => is_string($value) && $value !== '');

    $this->deleteJson(amuPath($owner, $conversation).'/'.$message->id)->assertOk();
});

it('asks for a reason again once the time is up', function () {
    [$owner, $conversation] = amuConversation();
    $admin = actingAsAdminApi();

    Cache::put(amuGrantKey($admin, $conversation), (string) now()->subMinute()->getTimestamp(), now()->addMinutes(5));

    $this->getJson(amuPath($owner, $conversation))
        ->assertForbidden()
        ->assertJsonPath('error', 'Open this conversation with a reason first.');
});
