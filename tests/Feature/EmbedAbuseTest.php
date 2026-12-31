<?php

use App\Models\AdminShadowFilter;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Status;
use App\Models\User;
use App\Services\AdminShadowFilterService;
use App\Services\EmbedService;
use App\Services\StatusService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Cache::flush();

    config([
        'instance.enable_cc' => false,
        'instance.embed.post' => true,
        'instance.embed.profile' => true,
        'instance.embed.per_minute' => 120,
        'federation.activitypub.enabled' => true,
    ]);
});

function eabUser(): User
{
    $user = User::factory()->create(['username' => 'lumen'.fake()->unique()->numberBetween(100, 99999)]);
    $user->refresh();

    return $user;
}

function eabPost(User $user): Status
{
    $status = Status::factory()->create([
        'profile_id' => $user->profile_id,
        'type' => 'photo',
        'caption' => 'Fog over the bridge',
    ]);

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $user->profile_id,
        'user_id' => $user->id,
        'media_path' => 'public/m/_v2/1/fog.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return $status;
}

function eabPath(User $user, Status|string $status): string
{
    return '/p/'.$user->profile->username.'/'.($status instanceof Status ? $status->id : $status).'/embed';
}

function eabOembed(string $path): string
{
    return '/api/oembed?url='.urlencode(url($path));
}

it('limits how often embeds and oEmbed can be loaded from one address', function () {
    config(['instance.embed.per_minute' => 2]);
    $user = eabUser();
    $status = eabPost($user);

    $this->get(eabPath($user, $status))->assertOk();
    $this->get('/'.$user->profile->username.'/embed')->assertOk();
    $this->get(eabPath($user, $status))->assertStatus(429);

    $this->getJson(eabOembed('/p/'.$user->profile->username.'/'.$status->id))->assertStatus(429);
});

it('counts a whole IPv6 network as one address', function () {
    expect(EmbedService::rateKey('2001:db8::1'))->toBe(EmbedService::rateKey('2001:db8::ffff:1'))
        ->and(EmbedService::rateKey('2001:db8::1'))->not->toBe(EmbedService::rateKey('2001:db8:0:1::1'))
        ->and(EmbedService::rateKey('::ffff:203.0.113.9'))->toBe(EmbedService::rateKey('203.0.113.9'))
        ->and(EmbedService::rateKey('203.0.113.9'))->not->toBe(EmbedService::rateKey('203.0.113.10'));
});

it('does not cache usernames or post ids that do not exist', function () {
    $user = eabUser();

    $this->get('/nosuchperson/embed')->assertNotFound();
    $this->getJson(eabOembed('/@nosuchperson'))->assertNotFound();
    $this->get(eabPath($user, '987654321987'))->assertNotFound();

    expect(Cache::forget('pf:embed:profile-id:nosuchperson'))->toBeFalse()
        ->and(Cache::forget(StatusService::key('987654321987')))->toBeFalse();
});

it('only takes plain post ids', function () {
    $user = eabUser();
    $status = eabPost($user);

    $this->get(eabPath($user, '0'.$status->id))->assertNotFound()->assertDontSee('Fog over the bridge');
    $this->get(eabPath($user, '1e3'))->assertNotFound();
    $this->getJson(eabOembed('/p/'.$user->profile->username.'/0'.$status->id))->assertNotFound();

    expect(EmbedService::isId('+'.$status->id))->toBeFalse()
        ->and(EmbedService::isId((string) $status->id))->toBeTrue();
});

it('stops embeds for an account an admin unlisted or put behind a content warning', function () {
    $user = eabUser();
    $status = eabPost($user);

    $this->get(eabPath($user, $status))->assertOk();

    Profile::whereKey($user->profile_id)->first()->forceFill(['unlisted' => true])->save();

    $this->get(eabPath($user, $status))->assertNotFound()->assertDontSee('Fog over the bridge');
    $this->get('/'.$user->profile->username.'/embed')->assertNotFound();
    $this->getJson(eabOembed('/p/'.$user->profile->username.'/'.$status->id))->assertNotFound();

    Profile::whereKey($user->profile_id)->first()->forceFill(['unlisted' => false, 'cw' => true])->save();

    $this->get('/'.$user->profile->username.'/embed')->assertNotFound();

    Profile::whereKey($user->profile_id)->first()->forceFill(['cw' => false])->save();

    $this->get(eabPath($user, $status))->assertOk();
});

it('stops embeds for an account with the hide embeds filter', function () {
    $user = eabUser();
    $status = eabPost($user);

    $this->get(eabPath($user, $status))->assertOk();

    AdminShadowFilter::query()->create([
        'item_type' => Profile::class,
        'item_id' => $user->profile_id,
        'is_local' => true,
        'active' => true,
        'hide_embeds' => true,
    ]);
    AdminShadowFilterService::refresh();

    $this->get(eabPath($user, $status))->assertNotFound();
    $this->getJson(eabOembed('/@'.$user->profile->username))->assertNotFound();
});
