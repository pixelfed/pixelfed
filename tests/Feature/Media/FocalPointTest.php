<?php

use App\Jobs\MediaPipeline\ProcessImage;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\Media\FocalPoint;
use App\Services\MediaService;
use App\Services\StatusService;
use App\Transformer\ActivityPub\Verb\CreateNote;
use App\Transformer\ActivityPub\Verb\Note;
use App\Util\ActivityPub\Helpers;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use League\Fractal;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Storage::fake(config('filesystems.default'));
    Bus::fake([ProcessImage::class]);
    Queue::fake();
    Http::fake();

    config([
        'instance.enable_cc' => false,
        'pixelfed.enforce_account_limit' => false,
        'federation.activitypub.enabled' => true,
    ]);
});

function focusUser(): User
{
    $user = User::factory()->create(['last_active_at' => now()]);
    $user->refresh();
    Passport::actingAs($user, ['read', 'write']);

    return $user;
}

function focusMedia(User $user, array $attributes = []): Media
{
    return Media::create([
        'profile_id' => $user->profile_id,
        'user_id' => $user->id,
        'media_path' => 'public/m/_v2/'.$user->profile_id.'/'.uniqid().'.jpg',
        'mime' => 'image/jpeg',
        'caption' => 'A lighthouse',
        'width' => 1200,
        'height' => 800,
        'order' => 1,
        ...$attributes,
    ]);
}

function focusPost(array $media = []): Status
{
    $user = User::factory()->create();
    $user->refresh();
    $status = Status::factory()->photo()->create(['profile_id' => $user->profile_id]);
    focusMedia($user, ['status_id' => $status->id, ...$media]);

    return $status;
}

function focusRemoteStatus(): Status
{
    $profile = Profile::factory()->remote()->create([
        'domain' => 'photos.example',
        'username' => '@ana@photos.example',
        'remote_url' => 'https://photos.example/users/ana',
    ]);

    return Status::factory()->photo()->create([
        'profile_id' => $profile->id,
        'local' => false,
        'uri' => 'https://photos.example/statuses/9',
        'url' => 'https://photos.example/@ana/9',
    ]);
}

it('parses and clamps focal points', function (mixed $input, ?array $expected) {
    expect(FocalPoint::parse($input))->toBe($expected);
})->with([
    'mastodon string' => ['0.5,-0.25', [0.5, -0.25]],
    'spaces' => [' -1 , 1 ', [-1.0, 1.0]],
    'rounded' => ['0.123,0.987', [0.12, 0.99]],
    'clamped' => ['3,-9', [1.0, -1.0]],
    'activitypub list' => [[0.4, '0.2'], [0.4, 0.2]],
    'negative zero' => ['-0.001,0', [0.0, 0.0]],
    'too few' => ['0.5', null],
    'words' => ['left,top', null],
    'three values' => [[0.1, 0.2, 0.3], null],
    'object' => [['x' => 0.1, 'y' => 0.2], null],
    'nothing' => [null, null],
]);

it('saves a focal point sent with an upload', function (string $endpoint) {
    focusUser();

    $id = $this->post($endpoint, [
        'file' => UploadedFile::fake()->image('photo.jpg', 12, 8),
        'focus' => '0.6,-0.4',
    ], ['Accept' => 'application/json'])
        ->assertSuccessful()
        ->assertJsonPath('meta.focus.x', 0.6)
        ->assertJsonPath('meta.focus.y', -0.4)
        ->json('id');

    $media = Media::find($id);

    expect($media->focus_x)->toBe(0.6)->and($media->focus_y)->toBe(-0.4);
})->with(['v1' => '/api/v1/media', 'v2' => '/api/v2/media']);

it('rejects a malformed focal point on upload', function () {
    focusUser();

    $this->post('/api/v1/media', [
        'file' => UploadedFile::fake()->image('photo.jpg', 12, 8),
        'focus' => 'center',
    ], ['Accept' => 'application/json'])->assertStatus(422);
});

it('updates the focal point without touching the description', function () {
    $media = focusMedia(focusUser());

    $this->putJson("/api/v1/media/{$media->id}", ['focus' => '-0.5,0.75'])
        ->assertOk()
        ->assertJsonPath('meta.focus.x', -0.5)
        ->assertJsonPath('meta.focus.y', 0.75)
        ->assertJsonPath('description', 'A lighthouse');

    $media->refresh();

    expect($media->caption)->toBe('A lighthouse')
        ->and($media->focus_x)->toBe(-0.5)
        ->and($media->focus_y)->toBe(0.75);
});

it('puts the focal point back in the middle with 0,0', function () {
    $media = focusMedia(focusUser(), ['focus_x' => 0.3, 'focus_y' => 0.3]);

    $this->putJson("/api/v1/media/{$media->id}", ['focus' => '0,0'])
        ->assertOk()
        ->assertJsonPath('meta.focus.x', 0)
        ->assertJsonPath('meta.focus.y', 0);

    expect($media->fresh()->focus_x)->toBeNull();
});

it('still saves descriptions alone and rejects bad focal points on update', function () {
    $media = focusMedia(focusUser(), ['focus_x' => 0.3, 'focus_y' => 0.3]);

    $this->putJson("/api/v1/media/{$media->id}", ['description' => 'Fog over the bay'])->assertOk();
    $this->putJson("/api/v1/media/{$media->id}", ['focus' => '0.5;0.5'])->assertStatus(422);

    $media->refresh();

    expect($media->caption)->toBe('Fog over the bay')->and($media->focus_x)->toBe(0.3);
});

it('refreshes a published post when its focal point changes', function () {
    $user = focusUser();
    $status = Status::factory()->photo()->create(['profile_id' => $user->profile_id]);
    $media = focusMedia($user, ['status_id' => $status->id]);

    expect(StatusService::get($status->id, false)['media_attachments'][0]['meta']['focus'])->toBe(['x' => 0.0, 'y' => 0.0]);

    $this->putJson("/api/v1/media/{$media->id}", ['focus' => '0.8,0.1'])->assertOk();

    expect(StatusService::get($status->id, false)['media_attachments'][0]['meta']['focus'])->toBe(['x' => 0.8, 'y' => 0.1])
        ->and(StatusService::get($status->id, false, true)['media_attachments'][0]['meta']['focus'])->toBe(['x' => 0.8, 'y' => 0.1]);
});

it('returns the focal point even before the photo is measured', function () {
    $media = focusMedia(focusUser(), ['width' => null, 'height' => null, 'focus_x' => -0.2, 'focus_y' => 0.4]);

    $this->getJson("/api/v1/media/{$media->id}")
        ->assertOk()
        ->assertJsonPath('meta.focus.x', -0.2)
        ->assertJsonPath('meta.focus.y', 0.4)
        ->assertJsonMissingPath('meta.original');
});

it('sends the focal point as focalPoint', function (string $transformer) {
    $status = focusPost(['focus_x' => 0.9, 'focus_y' => 0.25]);
    MediaService::del($status->id);

    $note = (new Fractal\Manager)->createData(new Fractal\Resource\Item($status, new $transformer))->toArray()['data'];
    $object = $note['object'] ?? $note;

    expect($object['attachment'][0]['focalPoint'])->toBe([0.9, 0.25])
        ->and(json_encode($note['@context'], JSON_UNESCAPED_SLASHES))
        ->toContain('"focalPoint":{"@container":"@list","@id":"http://joinmastodon.org/ns#focalPoint"}');
})->with(['note' => Note::class, 'create' => CreateNote::class]);

it('sends the middle when no focal point is set', function () {
    $status = focusPost();
    $note = (new Fractal\Manager)->createData(new Fractal\Resource\Item($status, new Note))->toArray()['data'];

    expect($note['attachment'][0]['focalPoint'])->toBe([0.0, 0.0]);
});

it('stores focal points from remote posts', function (mixed $focalPoint, ?float $x, ?float $y) {
    $media = Helpers::createMediaAttachment([
        'type' => 'Image',
        'mediaType' => 'image/jpeg',
        'url' => 'https://photos.example/media/9.jpg',
        'focalPoint' => $focalPoint,
    ], focusRemoteStatus(), 0);

    expect($media->focus_x)->toBe($x)->and($media->focus_y)->toBe($y);
})->with([
    'mastodon list' => [[-0.42, 0.67], -0.42, 0.67],
    'out of range' => [[2, -2], 1.0, -1.0],
    'middle' => [[0, 0], null, null],
    'not a list' => ['0.5,0.5', 0.5, 0.5],
    'garbage' => [['a', 'b'], null, null],
]);
