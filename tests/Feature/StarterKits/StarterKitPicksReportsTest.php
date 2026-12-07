<?php

use App\Models\AdminAuditLog;
use App\Models\Follower;
use App\Models\Notification;
use App\Models\StarterKit;
use App\Models\StarterKitReport;
use App\Models\User;
use App\Services\ConfigCacheService;
use App\Services\StarterKitPickService;
use App\Services\StarterKitReportService;
use App\Services\StarterKitService;
use App\Transformer\Api\NotificationTransformer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Redis::flushdb();
    Cache::flush();

    config([
        'instance.enable_cc' => true,
        'federation.activitypub.enabled' => true,
        'pixelfed.starter_kits.enabled' => true,
        'pixelfed.starter_kits.create_mode' => 'everyone',
        'pixelfed.starter_kits.max_items' => 25,
        'pixelfed.starter_kits.max_per_account' => 10,
        'pixelfed.starter_kits.picks' => '',
    ]);

    Cache::put('instances:banned:domains', [], 1209600);
});

function skpUser(array $attrs = []): User
{
    $user = User::factory()->create(array_merge(['is_admin' => false, 'created_at' => now()->subMonth()], $attrs));
    $user->refresh();

    return $user;
}

function skpKit(User $owner, ?array $members = null, string $name = 'Film shooters'): StarterKit
{
    $members ??= [skpUser(), skpUser()];

    return StarterKitService::create($owner->profile, ['name' => $name], array_map(fn (User $u) => (string) $u->profile_id, $members));
}

function skpAdmin($test, User $admin, string $method, string $uri, array $body = [])
{
    Passport::actingAs($admin, ['admin:read', 'admin:write']);

    return $test->json($method, '/api/v1.2/admin/starter-kits'.$uri, $body);
}

function skpReport($test, User $user, StarterKit $kit, array $body)
{
    Passport::actingAs($user, ['read', 'write']);

    return $test->postJson("/api/v1.2/starter-kits/{$kit->id}/report", $body);
}

it('picks a kit, tells the owner and lists it', function () {
    $admin = skpUser(['is_admin' => true]);
    $owner = skpUser();
    $kit = skpKit($owner);

    skpAdmin($this, $admin, 'POST', "/{$kit->id}/action", ['action' => 'pick'])
        ->assertOk()
        ->assertJsonPath('picked', true);

    expect(StarterKitPickService::ids())->toBe([(int) $kit->id]);

    $notice = Notification::query()->where('profile_id', $owner->profile_id)->where('action', 'starter_kit:picked')->first();
    expect($notice)->not->toBeNull();

    $json = (new NotificationTransformer)->transform($notice);
    expect($json['type'])->toBe('starter_kit_staff')
        ->and($json['starter_kit_staff']['action'])->toBe('picked')
        ->and($json['starter_kit_staff']['current'])->toBeTrue();

    $index = skpAdmin($this, $admin, 'GET', '?filter=picked')->assertOk();
    expect($index->json('data'))->toHaveCount(1)
        ->and($index->json('picks.0.id'))->toBe((string) $kit->id);

    skpAdmin($this, $admin, 'POST', "/{$kit->id}/action", ['action' => 'unpick'])->assertOk()->assertJsonPath('picked', false);
    expect(StarterKitPickService::ids())->toBe([]);
});

it('refuses to pick kits new people should not see', function () {
    $admin = skpUser(['is_admin' => true]);

    $sensitive = skpKit(skpUser(), null, 'Sensitive');
    $sensitive->update(['sensitive' => true]);
    $unlisted = skpKit(skpUser(), null, 'Unlisted');
    $unlisted->update(['discoverable' => false]);
    $hidden = skpKit(skpUser(), null, 'Hidden');
    $hidden->update(['hidden_at' => now()]);
    $empty = skpKit(skpUser(), [], 'Empty');

    foreach ([$sensitive, $unlisted, $hidden, $empty] as $kit) {
        skpAdmin($this, $admin, 'POST', "/{$kit->id}/action", ['action' => 'pick'])->assertStatus(422);
    }

    expect(StarterKitPickService::ids())->toBe([]);
});

it('shows up to five kits to new people', function () {
    $admin = skpUser(['is_admin' => true]);
    $kits = collect(range(1, 6))->map(fn ($i) => skpKit(skpUser(), null, 'Kit '.$i));

    $kits->take(5)->each(fn (StarterKit $kit) => skpAdmin($this, $admin, 'POST', "/{$kit->id}/action", ['action' => 'pick'])->assertOk());

    skpAdmin($this, $admin, 'POST', "/{$kits->last()->id}/action", ['action' => 'pick'])->assertStatus(422);
    skpAdmin($this, $admin, 'PUT', '/picks', ['ids' => $kits->pluck('id')->all()])->assertUnprocessable();

    expect(StarterKitPickService::ids())->toHaveCount(5);
});

it('saves the order of picks and only tells owners of new ones', function () {
    $admin = skpUser(['is_admin' => true]);
    $first = skpKit($ownerA = skpUser(), null, 'First');
    $second = skpKit($ownerB = skpUser(), null, 'Second');

    skpAdmin($this, $admin, 'PUT', '/picks', ['ids' => [$first->id]])->assertOk();
    $res = skpAdmin($this, $admin, 'PUT', '/picks', ['ids' => [$second->id, $first->id]])->assertOk();

    expect(StarterKitPickService::ids())->toBe([(int) $second->id, (int) $first->id])
        ->and($res->json('picks.0.name'))->toBe('Second')
        ->and(Notification::query()->where('profile_id', $ownerA->profile_id)->where('action', 'starter_kit:picked')->count())->toBe(1)
        ->and(Notification::query()->where('profile_id', $ownerB->profile_id)->where('action', 'starter_kit:picked')->count())->toBe(1)
        ->and(AdminAuditLog::query()->where('action', 'kit.picks')->count())->toBe(2);

    $sensitive = skpKit(skpUser(), null, 'Sensitive');
    $sensitive->update(['sensitive' => true]);

    skpAdmin($this, $admin, 'PUT', '/picks', ['ids' => [$first->id, $sensitive->id]])->assertStatus(422);
    skpAdmin($this, $admin, 'PUT', '/picks', ['ids' => []])->assertOk();

    expect(StarterKitPickService::ids())->toBe([]);
});

it('drops a pick and closes its reports when staff hide it', function () {
    $admin = skpUser(['is_admin' => true]);
    $kit = skpKit(skpUser());
    StarterKitPickService::add($kit);
    skpReport($this, skpUser(), $kit, ['type' => 'spam'])->assertOk();

    skpAdmin($this, $admin, 'POST', "/{$kit->id}/action", ['action' => 'hide'])->assertOk();

    $report = StarterKitReport::query()->where('starter_kit_id', $kit->id)->first();

    expect(StarterKitPickService::ids())->toBe([])
        ->and($report->open)->toBeFalse()
        ->and($report->outcome)->toBe('hidden')
        ->and($report->handled_at)->not->toBeNull();
});

it('lets people report a kit once', function () {
    $kit = skpKit(skpUser());
    $reporter = skpUser();

    skpReport($this, $reporter, $kit, ['type' => 'scam', 'note' => '  Links to a paid followers site  '])
        ->assertOk()
        ->assertJsonPath('reported', true);

    $report = StarterKitReport::query()->where('starter_kit_id', $kit->id)->first();
    expect($report->profile_id)->toBe($reporter->profile_id)
        ->and($report->type)->toBe('scam')
        ->and($report->note)->toBe('Links to a paid followers site')
        ->and($report->open)->toBeTrue();

    skpReport($this, $reporter, $kit, ['type' => 'spam'])->assertStatus(409);
    skpReport($this, $reporter, $kit, ['type' => 'nope'])->assertUnprocessable();
    skpReport($this, skpUser(), $kit, ['type' => 'other', 'note' => str_repeat('a', StarterKitReportService::NOTE_LIMIT + 1)])->assertUnprocessable();
});

it('does not let owners report their own kit or anyone report a hidden one', function () {
    $owner = skpUser();
    $kit = skpKit($owner);

    skpReport($this, $owner, $kit, ['type' => 'spam'])->assertStatus(422);

    $kit->update(['hidden_at' => now()]);
    skpReport($this, skpUser(), $kit, ['type' => 'spam'])->assertNotFound();

    expect(StarterKitReport::query()->count())->toBe(0);
});

it('limits how many kit reports one person sends in an hour', function () {
    $reporter = skpUser();
    $kits = collect(range(1, StarterKitReportService::HOURLY_LIMIT + 1))->map(fn ($i) => skpKit(skpUser(), null, 'Kit '.$i));

    $kits->take(StarterKitReportService::HOURLY_LIMIT)->each(fn (StarterKit $kit) => skpReport($this, $reporter, $kit, ['type' => 'spam'])->assertOk());

    skpReport($this, $reporter, $kits->last(), ['type' => 'spam'])->assertStatus(429);
});

it('shows staff the reports on a kit and closes them', function () {
    $admin = skpUser(['is_admin' => true]);
    $kit = skpKit(skpUser(), null, 'Cheap followers here');
    skpReport($this, skpUser(), $kit, ['type' => 'spam', 'note' => 'Every account is a bot'])->assertOk();
    skpReport($this, skpUser(), $kit, ['type' => 'spam'])->assertOk();
    skpReport($this, skpUser(), $kit, ['type' => 'scam'])->assertOk();

    $index = skpAdmin($this, $admin, 'GET', '?filter=reported')->assertOk();
    expect($index->json('data'))->toHaveCount(1)
        ->and($index->json('data.0.reports'))->toBe(3)
        ->and($index->json('stats.open_reports'))->toBe(3);

    $res = skpAdmin($this, $admin, 'GET', "/{$kit->id}/reports")->assertOk();
    expect($res->json('reasons'))->toBe([
        ['type' => 'spam', 'label' => 'Spam', 'count' => 2],
        ['type' => 'scam', 'label' => 'Scam or fraud', 'count' => 1],
    ])
        ->and($res->json('reports'))->toHaveCount(3)
        ->and(collect($res->json('reports'))->pluck('note')->filter()->values()->all())->toBe(['Every account is a bot']);

    skpAdmin($this, $admin, 'POST', "/{$kit->id}/reports/close")->assertOk()->assertJsonPath('reports', 0);

    expect(StarterKitReport::query()->where('open', true)->count())->toBe(0)
        ->and(StarterKitReport::query()->where('outcome', 'dismissed')->count())->toBe(3)
        ->and(AdminAuditLog::query()->where('action', 'kit.reports.close')->first()?->meta)->toMatchArray(['closed' => 3]);
});

it('keeps kit reports from people without kit access', function () {
    $kit = skpKit(skpUser());

    Passport::actingAs(skpUser(), ['admin:read', 'admin:write']);
    $this->getJson("/api/v1.2/admin/starter-kits/{$kit->id}/reports")->assertForbidden();
    $this->putJson('/api/v1.2/admin/starter-kits/picks', ['ids' => [$kit->id]])->assertForbidden();
});

it('welcomes new accounts with picked kits once', function () {
    $kit = skpKit(skpUser(), null, 'Weekend walkers');
    StarterKitPickService::store([$kit->id]);
    $fresh = skpUser(['created_at' => now()->subDay()]);

    expect(StarterKitPickService::shouldWelcome($fresh))->toBeTrue();

    Passport::actingAs($fresh, ['read', 'write', 'follow']);
    $res = $this->getJson('/api/v1.2/starter-kits/welcome')->assertOk();

    expect($res->json('show'))->toBeTrue()
        ->and($res->json('data'))->toHaveCount(1)
        ->and($res->json('data.0.id'))->toBe((string) $kit->id)
        ->and($res->json('data.0.follow_all_count'))->toBe(2)
        ->and($res->json('data.0.account.id'))->toBe((string) $kit->profile_id);

    $this->postJson('/api/v1.2/starter-kits/welcome/seen')->assertOk()->assertJsonPath('seen', true);

    expect(StarterKitPickService::shouldWelcome($fresh->fresh()))->toBeFalse()
        ->and($this->getJson('/api/v1.2/starter-kits/welcome')->json('show'))->toBeFalse();
});

it('does not welcome older accounts that follow people or when no picks can be shown', function () {
    $kit = skpKit(skpUser());
    $fresh = skpUser(['created_at' => now()->subDay()]);
    $older = skpUser(['created_at' => now()->subDays(StarterKitPickService::WELCOME_DAYS + 1)]);
    Follower::create(['profile_id' => $older->profile_id, 'following_id' => skpUser()->profile_id]);

    expect(StarterKitPickService::shouldWelcome($fresh))->toBeFalse();

    StarterKitPickService::store([$kit->id]);
    expect(StarterKitPickService::shouldWelcome($older))->toBeFalse();

    $kit->update(['hidden_at' => now()]);
    expect(StarterKitPickService::shouldWelcome($fresh))->toBeFalse();

    $kit->update(['hidden_at' => null]);
    expect(StarterKitPickService::shouldWelcome($fresh))->toBeTrue();

    ConfigCacheService::put('pixelfed.starter_kits.enabled', false);
    expect(StarterKitPickService::shouldWelcome($fresh))->toBeFalse();
});

it('welcomes older accounts that follow nobody once', function () {
    $kit = skpKit(skpUser(), null, 'Weekend walkers');
    StarterKitPickService::store([$kit->id]);
    $quiet = skpUser(['created_at' => now()->subYear()]);

    Passport::actingAs($quiet, ['read', 'write']);
    $this->getJson('/api/v1.2/starter-kits/welcome')->assertOk()->assertJsonPath('show', true);
    $this->postJson('/api/v1.2/starter-kits/welcome/seen')->assertOk();

    expect(StarterKitPickService::shouldWelcome($quiet->fresh()))->toBeFalse()
        ->and($this->getJson('/api/v1.2/starter-kits/welcome')->json('show'))->toBeFalse();
});
