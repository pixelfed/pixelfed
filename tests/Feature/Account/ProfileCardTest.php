<?php

use App\Models\Follower;
use App\Models\Profile;
use App\Models\ProfileAlias;
use App\Models\Status;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AccountService;
use App\Services\RelationshipService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    config(['instance.restricted.enabled' => false]);
});

afterEach(function () {
    Redis::flushdb();
});

function cardUser(array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->refresh();

    return $user;
}

function cardHost(): string
{
    return (string) (config('pixelfed.domain.app') ?: parse_url((string) config('app.url'), PHP_URL_HOST));
}

function cardRemote(string $name = 'mono'): Profile
{
    return Profile::factory()->remote()->create([
        'username' => '@'.$name.'@remote.test',
        'domain' => 'remote.test',
        'remote_url' => 'https://remote.test/users/'.$name,
    ]);
}

it('returns the account and stats for a hover card without the relationship', function () {
    $author = cardUser();
    $viewer = cardUser();

    Passport::actingAs($viewer, ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username.'/card')
        ->assertOk()
        ->assertJsonPath('account.id', (string) $author->profile_id)
        ->assertJsonPath('stats.followers.hidden', false)
        ->assertJsonPath('mutuals.count', 0)
        ->assertJsonMissingPath('relationship')
        ->assertJsonMissingPath('software')
        ->assertJsonMissingPath('posts');
});

it('leaves mutuals off the card for a private account', function () {
    $author = cardUser();
    Profile::whereKey($author->profile_id)->update(['is_private' => true]);
    AccountService::del($author->profile_id);

    Passport::actingAs(cardUser(), ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username.'/card')
        ->assertOk()
        ->assertJsonPath('account.locked', true)
        ->assertJsonPath('mutuals', null);
});

it('hides followers and mutuals on the card when the author hides their follower count', function () {
    $author = cardUser();
    $viewer = cardUser();
    UserSetting::updateOrCreate(['user_id' => $author->id], ['show_profile_follower_count' => false]);

    Passport::actingAs($viewer, ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username.'/card')
        ->assertOk()
        ->assertJsonPath('stats.followers.hidden', true)
        ->assertJsonPath('mutuals', null);
});

it('returns 404 for an unknown account', function () {
    Passport::actingAs(cardUser(), ['read']);

    $this->getJson('/api/v1.2/profiles/nobody-here/card')->assertNotFound();
    $this->getJson('/api/v1.2/profiles/nobody-here/details')->assertNotFound();
});

it('describes a local admin account', function () {
    $author = cardUser(['is_admin' => true]);
    Status::factory()->create(['profile_id' => $author->profile_id]);
    $last = Status::factory()->photo()->create(['profile_id' => $author->profile_id]);
    Status::factory()->create(['profile_id' => $author->profile_id, 'in_reply_to_id' => $last->id]);

    Passport::actingAs(cardUser(), ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username.'/details')
        ->assertOk()
        ->assertJsonPath('local', true)
        ->assertJsonPath('admin', true)
        ->assertJsonPath('first_seen_at', null)
        ->assertJsonPath('server.domain', cardHost())
        ->assertJsonPath('server.software', 'pixelfed')
        ->assertJsonPath('handle', $author->username.'@'.cardHost())
        ->assertJsonPath('last_post_at', $last->fresh()->created_at->toJSON())
        ->assertJsonPath('moved_from', [])
        ->assertJsonPath('verified_links', [])
        ->assertJson(fn ($json) => $json->whereType('joined_at', 'string')->etc());
});

it('leaves out the last post of a private account the viewer does not follow', function () {
    $author = cardUser();
    Profile::whereKey($author->profile_id)->update(['is_private' => true]);
    AccountService::del($author->profile_id);
    Status::factory()->private()->create(['profile_id' => $author->profile_id]);
    $viewer = cardUser();

    Passport::actingAs($viewer, ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username.'/details')
        ->assertOk()
        ->assertJsonPath('admin', false)
        ->assertJsonPath('last_post_at', null);

    $follow = new Follower;
    $follow->profile_id = $viewer->profile_id;
    $follow->following_id = $author->profile_id;
    $follow->save();
    RelationshipService::refresh($viewer->profile_id, $author->profile_id);

    $this->getJson('/api/v1.2/profiles/'.$author->username.'/details')
        ->assertOk()
        ->assertJson(fn ($json) => $json->whereType('last_post_at', 'string')->etc());
});

it('lists only aliases that actually moved to the account', function () {
    $author = cardUser();
    $moved = cardRemote('mono');
    Profile::whereKey($moved->id)->update(['moved_to_profile_id' => $author->profile_id]);
    cardRemote('other');
    ProfileAlias::create(['profile_id' => $author->profile_id, 'acct' => 'mono@remote.test', 'uri' => 'https://remote.test/users/mono']);
    ProfileAlias::create(['profile_id' => $author->profile_id, 'acct' => 'other@remote.test', 'uri' => 'https://remote.test/users/other']);

    Passport::actingAs(cardUser(), ['read']);

    $this->getJson('/api/v1.2/profiles/'.$author->username.'/details')
        ->assertOk()
        ->assertJsonPath('moved_from', ['mono@remote.test']);
});

it('says when a remote account was first seen instead of when it joined', function () {
    $remote = cardRemote();

    Passport::actingAs(cardUser(), ['read']);

    $this->getJson('/api/v1.2/profiles/mono@remote.test/details')
        ->assertOk()
        ->assertJsonPath('local', false)
        ->assertJsonPath('admin', false)
        ->assertJsonPath('joined_at', null)
        ->assertJsonPath('server.domain', 'remote.test')
        ->assertJsonPath('handle', 'mono@remote.test')
        ->assertJsonPath('moved_from', [])
        ->assertJson(fn ($json) => $json->whereType('first_seen_at', 'string')->etc());

    $this->getJson('/api/v1.2/profiles/mono@remote.test/card')
        ->assertOk()
        ->assertJsonPath('account.id', (string) $remote->id)
        ->assertJsonPath('stats', null)
        ->assertJsonMissingPath('software');
});
