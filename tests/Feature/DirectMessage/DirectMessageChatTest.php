<?php

use App\Jobs\Federation\DeliverDirectMessageActivity;
use App\Models\DmConversation;
use App\Models\DmMessage;
use App\Models\Media;
use App\Models\Profile;
use App\Models\User;
use App\Util\ActivityPub\Inbox;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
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

function dmcSoftware(string $domain, string $name): void
{
    Cache::put('instances:software:'.$domain, $name, 3600);
}

function dmcUpload(User $user): Media
{
    return Media::create([
        'status_id' => null,
        'profile_id' => $user->profile_id,
        'user_id' => $user->id,
        'media_path' => 'public/m/'.Str::random(12).'.jpg',
        'mime' => 'image/jpeg',
        'size' => 1000,
        'caption' => 'Fog [over] the river',
    ]);
}

function dmcChat(Profile $author, string $path, Profile $recipient, array $overrides = []): array
{
    return array_merge([
        'id' => "https://{$author->domain}/private_message/{$path}",
        'type' => 'ChatMessage',
        'attributedTo' => $author->remote_url,
        'to' => [$recipient->permalink()],
        'content' => '<p>Which lab did you use?</p>',
        'mediaType' => 'text/html',
        'source' => ['content' => 'Which lab did you use?', 'mediaType' => 'text/markdown'],
        'published' => now()->subMinute()->toAtomString(),
    ], $overrides);
}

function dmcDelivered(): array
{
    $activities = [];

    Queue::assertPushed(DeliverDirectMessageActivity::class, function ($job) use (&$activities) {
        $activities[] = ['inbox' => $job->inbox(), 'activity' => $job->activity()];

        return true;
    });

    return $activities;
}

it('takes Lemmy chat messages as direct messages, photos included', function () {
    $bob = dmProfile(dmLocalUser());
    $ana = dmRemoteProfile('ana', 'lemmy.example');
    dmSeedHosts(['lemmy.example']);

    dmDeliver($ana, dmcChat($ana, '1', $bob, [
        'content' => '<p>Here is the scan</p><p><img src="https://lemmy.example/pictrs/image/scan.jpg" alt="Scan"></p>',
    ]));

    $message = DmMessage::firstOrFail();

    expect($message->body)->toBe('Here is the scan')
        ->and($message->ap_type)->toBe('ChatMessage')
        ->and($message->media()->count())->toBe(1)
        ->and($message->media()->first()->remote_url)->toBe('https://lemmy.example/pictrs/image/scan.jpg')
        ->and($message->media()->first()->caption)->toBe('Scan');

    dmDeliver($ana, dmcChat($ana, '2', $bob, ['content' => '<p><img src="https://lemmy.example/pictrs/image/only.png" alt=""></p>']));

    expect(DmMessage::query()->where('ap_object_uri', 'https://lemmy.example/private_message/2')->first()?->media()->count())->toBe(1);
});

it('edits and deletes Lemmy chat messages', function () {
    $bob = dmProfile(dmLocalUser());
    $ana = dmRemoteProfile('ana', 'lemmy.example');
    dmSeedHosts(['lemmy.example']);

    dmDeliver($ana, dmcChat($ana, '1', $bob));
    dmDeliver($ana, dmcChat($ana, '1', $bob, ['content' => '<p>Which lab do you use?</p>']), 'Update');

    expect(DmMessage::firstOrFail()->body)->toBe('Which lab do you use?');

    $headers = [
        'signature' => ['keyId="'.$ana->key_id.'",algorithm="rsa-sha256",headers="(request-target) host date digest",signature="dGVzdA=="'],
        'date' => [now()->toRfc7231String()],
    ];
    (new Inbox($headers, null, [
        '@context' => 'https://www.w3.org/ns/activitystreams',
        'id' => 'https://lemmy.example/activities/delete/1',
        'type' => 'Delete',
        'actor' => $ana->remote_url,
        'to' => [$bob->permalink()],
        'object' => 'https://lemmy.example/private_message/1',
    ]))->handle();

    expect(DmMessage::count())->toBe(0);
});

it('answers chat messages with a chat message, photos inside', function () {
    $alice = dmLocalUser();
    $ana = dmRemoteProfile('ana', 'chat.example');
    dmSeedHosts(['chat.example']);

    dmDeliver($ana, dmcChat($ana, '1', dmProfile($alice)));
    $conversation = DmConversation::firstOrFail();
    $media = dmcUpload($alice);

    Passport::actingAs($alice, ['read', 'write']);
    $this->postJson("/api/v1.1/direct/conversations/{$conversation->id}/messages", [
        'message' => 'From the downtown lab.',
        'media_ids' => [$media->id],
    ])->assertCreated();

    $sent = dmcDelivered();
    $chat = $sent[0]['activity']['object'];

    expect($sent)->toHaveCount(1)
        ->and($sent[0]['inbox'])->toBe('https://chat.example/inbox')
        ->and($sent[0]['activity']['type'])->toBe('Create')
        ->and($sent[0]['activity']['to'])->toBe([$ana->remote_url])
        ->and($chat['type'])->toBe('ChatMessage')
        ->and($chat['to'])->toBe([$ana->remote_url])
        ->and($chat['source']['mediaType'])->toBe('text/markdown')
        ->and($chat['source']['content'])->toStartWith("From the downtown lab.\n\n![Fog over the river](")
        ->and($chat['content'])->toContain('<img src="')
        ->and($chat)->not->toHaveKey('attachment');
});

it('starts chats with people on Lemmy and PieFed but not Mastodon', function (string $software, string $type) {
    $alice = dmLocalUser();
    $ana = dmRemoteProfile('ana', 'remote.example');
    dmcSoftware('remote.example', $software);

    Passport::actingAs($alice, ['read', 'write']);
    $id = $this->postJson('/api/v1.1/direct/conversations', ['recipient_ids' => [$ana->id]])->json('id');
    $this->postJson("/api/v1.1/direct/conversations/{$id}/messages", ['message' => 'Hi'])->assertCreated();

    expect(dmcDelivered()[0]['activity']['object']['type'])->toBe($type);

    $chat = $this->getJson("/api/v1.2/direct/conversations/{$id}/chat")->assertOk();

    expect($chat->json('chat'))->toBe($type === 'ChatMessage');
})->with([
    'Lemmy' => ['lemmy', 'ChatMessage'],
    'PieFed' => ['piefed', 'ChatMessage'],
    'Mastodon' => ['mastodon', 'Note'],
]);

it('names the software in the chat note', function () {
    $alice = dmLocalUser();
    $ana = dmRemoteProfile('ana', 'lemmy.example');
    dmcSoftware('lemmy.example', 'lemmy');

    Passport::actingAs($alice, ['read', 'write']);
    $id = $this->postJson('/api/v1.1/direct/conversations', ['recipient_ids' => [$ana->id]])->json('id');

    $this->getJson("/api/v1.2/direct/conversations/{$id}/chat")
        ->assertOk()
        ->assertJsonPath('chat', true)
        ->assertJsonPath('software', 'Lemmy')
        ->assertJsonPath('host', 'lemmy.example');

    Passport::actingAs(dmLocalUser(), ['read', 'write']);
    $this->getJson("/api/v1.2/direct/conversations/{$id}/chat")->assertNotFound();
});

it('keeps group conversations as notes even with Lemmy people in them', function () {
    $alice = dmLocalUser();
    $ana = dmRemoteProfile('ana', 'lemmy.example');
    $bo = dmRemoteProfile('bo', 'lemmy.example');
    dmcSoftware('lemmy.example', 'lemmy');

    Passport::actingAs($alice, ['read', 'write']);
    $id = $this->postJson('/api/v1.1/direct/conversations', ['recipient_ids' => [$ana->id, $bo->id]])->json('id');
    $this->postJson("/api/v1.1/direct/conversations/{$id}/messages", ['message' => 'Hi both'])->assertCreated();

    expect(dmcDelivered()[0]['activity']['object']['type'])->toBe('Note');
});
