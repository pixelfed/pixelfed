<?php

use App\Models\Media;
use App\Models\Status;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AccountService;
use App\Services\EmbedService;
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
        'federation.activitypub.enabled' => true,
    ]);
});

function embUser(array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['username' => 'mika'.fake()->unique()->numberBetween(100, 99999)], $attrs));
    $user->refresh();

    return $user;
}

function embPost(User $user, array $attrs = []): Status
{
    $status = Status::factory()->create(array_merge([
        'profile_id' => $user->profile_id,
        'type' => 'photo',
        'caption' => 'Golden hour along the pier',
    ], $attrs));

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $user->profile_id,
        'user_id' => $user->id,
        'media_path' => 'public/m/_v2/1/photo.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return $status;
}

function embPath(User $user, Status $status): string
{
    return '/p/'.$user->profile->username.'/'.$status->id.'/embed';
}

it('renders a public post embed that other sites can frame', function () {
    $user = embUser();
    $status = embPost($user);

    $res = $this->get(embPath($user, $status))->assertOk();

    expect($res->headers->get('Content-Security-Policy'))->toBe('frame-ancestors *')
        ->and($res->headers->has('X-Frame-Options'))->toBeFalse()
        ->and($res->headers->getCookies())->toBe([])
        ->and($res->headers->get('Cache-Control'))->toContain('public');

    $res->assertSee('Golden hour along the pier')
        ->assertSee('View on')
        ->assertSee('i/intent/follow?user='.$user->profile->username, false);
});

it('hides the caption and counts when asked', function () {
    $user = embUser();
    $status = embPost($user);

    $this->get(embPath($user, $status).'?caption=false&likes=false')
        ->assertOk()
        ->assertDontSee('Golden hour along the pier')
        ->assertDontSee(' likes</span>', false);

    $this->get(embPath($user, $status).'?layout=compact')
        ->assertOk()
        ->assertDontSee('Golden hour along the pier');
});

it('keeps old theme links working', function () {
    $user = embUser();
    $status = embPost($user);

    $this->get(embPath($user, $status).'?ui-mode=dark')->assertOk()->assertSee('class="dark">', false);
    $this->get(embPath($user, $status).'?theme=light')->assertOk()->assertSee('class="light">', false);
    $this->get(embPath($user, $status))->assertOk()->assertDontSee('class="dark">', false)->assertDontSee('class="light">', false);
});

it('shows the unavailable card for posts that can not be embedded', function () {
    $user = embUser();
    $private = embPost($user, ['scope' => 'private', 'visibility' => 'private']);
    $sensitive = embPost($user, ['is_nsfw' => true]);
    $text = Status::factory()->create(['profile_id' => $user->profile_id, 'type' => 'text']);

    foreach ([$private, $sensitive, $text] as $status) {
        $this->get(embPath($user, $status))
            ->assertNotFound()
            ->assertSee("This post isn't available", false)
            ->assertHeader('Content-Security-Policy', 'frame-ancestors *');
    }

    $this->get('/p/someone-else/'.embPost($user)->id.'/embed')->assertNotFound();
});

it('respects the author and server settings', function () {
    $user = embUser();
    $status = embPost($user);

    UserSetting::query()->updateOrCreate(['user_id' => $user->id], ['other' => ['disable_embeds' => true]]);
    AccountService::forgetAccountSettings($user->profile_id);

    $this->get(embPath($user, $status))->assertNotFound();

    UserSetting::query()->where('user_id', $user->id)->update(['other' => json_encode(['disable_embeds' => false])]);
    AccountService::forgetAccountSettings($user->profile_id);

    $this->get(embPath($user, $status))->assertOk();

    config(['instance.embed.post' => false]);

    $this->get(embPath($user, $status))->assertNotFound();
});

it('turns embeds off when the server is restricted', function () {
    expect(EmbedService::postsEnabled())->toBeTrue()
        ->and(EmbedService::profilesEnabled())->toBeTrue();

    config(['instance.restricted.enabled' => true]);

    expect(EmbedService::postsEnabled())->toBeFalse()
        ->and(EmbedService::profilesEnabled())->toBeFalse();
});

it('renders a profile embed with the chosen number of posts', function () {
    $user = embUser();

    foreach (range(1, 13) as $i) {
        embPost($user, ['caption' => 'Walk '.$i]);
    }

    $path = '/'.$user->profile->username.'/embed';

    expect(substr_count($this->get($path)->assertOk()->getContent(), 'class="tile"'))->toBe(9)
        ->and(substr_count($this->get($path.'?posts=6')->getContent(), 'class="tile"'))->toBe(6)
        ->and(substr_count($this->get($path.'?posts=12')->getContent(), 'class="tile"'))->toBe(12)
        ->and(substr_count($this->get($path.'?posts=50')->getContent(), 'class="tile"'))->toBe(9);

    $this->get($path)->assertHeader('Content-Security-Policy', 'frame-ancestors *')->assertSee('View profile');
});

it('does not embed private profiles', function () {
    $user = embUser();
    $user->profile->update(['is_private' => true]);
    AccountService::del($user->profile_id);

    $this->get('/'.$user->profile->username.'/embed')->assertNotFound()->assertSee("This profile isn't available", false);
});

it('answers oEmbed requests for posts and profiles', function () {
    $user = embUser();
    $status = embPost($user);
    $postUrl = url('/p/'.$user->profile->username.'/'.$status->id);

    $res = $this->getJson('/api/oembed?url='.urlencode($postUrl).'&maxwidth=350')->assertOk();

    expect($res->json('type'))->toBe('rich')
        ->and($res->json('version'))->toBe('1.0')
        ->and($res->json('width'))->toBe(350)
        ->and($res->json('author_url'))->toBe($user->profile->url())
        ->and($res->json('html'))->toContain(url(embPath($user, $status)))
        ->and($res->json('html'))->toContain('<iframe');

    $this->getJson('/api/oembed?url='.urlencode(url('/@'.$user->profile->username)))
        ->assertOk()
        ->assertJsonPath('type', 'rich');
});

it('refuses oEmbed for anything that can not be embedded', function () {
    $user = embUser();
    $private = embPost($user, ['scope' => 'private', 'visibility' => 'private']);
    $public = embPost($user);

    $this->getJson('/api/oembed?url='.urlencode(url('/p/'.$user->profile->username.'/'.$private->id)))->assertNotFound();
    $this->getJson('/api/oembed?url='.urlencode('https://elsewhere.example/p/'.$user->profile->username.'/'.$public->id))->assertNotFound();
    $this->getJson('/api/oembed?url='.urlencode(url('/p/'.$user->profile->username.'/'.$public->id)).'&format=xml')->assertStatus(501);
    $this->getJson('/api/oembed')->assertStatus(422);
});

it('advertises oEmbed on embeddable post pages', function () {
    $user = embUser();
    $public = embPost($user);
    $sensitive = embPost($user, ['is_nsfw' => true]);

    $this->get('/p/'.$user->profile->username.'/'.$public->id)
        ->assertOk()
        ->assertSee('type="application/json+oembed"', false);

    $this->get('/p/'.$user->profile->username.'/'.$sensitive->id)
        ->assertOk()
        ->assertDontSee('application/json+oembed', false);
});
