<?php

use App\Models\User;
use App\Models\YearReview;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Redis::flushdb();
    Cache::flush();
    config(['instance.enable_cc' => false]);
    $this->travelTo('2026-12-27 12:00:00');
});

it('lists the years someone has made, newest first', function () {
    $user = User::factory()->create()->refresh();
    Passport::actingAs($user, ['read']);

    $this->getJson('/api/v1.2/year-reviews')->assertOk()->assertExactJson([]);

    YearReview::create(['profile_id' => $user->profile_id, 'year' => 2025, 'state' => YearReview::STATE_READY, 'timezone' => 'UTC', 'payload' => ['big' => true], 'built_at' => '2025-12-20 10:00:00']);
    YearReview::create(['profile_id' => $user->profile_id, 'year' => 2026, 'state' => YearReview::STATE_TOO_FEW, 'timezone' => 'UTC', 'built_at' => '2026-12-20 10:00:00']);
    YearReview::create(['profile_id' => $user->profile_id + 1, 'year' => 2026, 'state' => YearReview::STATE_READY, 'timezone' => 'UTC']);

    $this->getJson('/api/v1.2/year-reviews')->assertOk()->assertExactJson([
        ['year' => 2026, 'state' => 'too_few', 'built_at' => '2026-12-20T10:00:00.000000Z'],
        ['year' => 2025, 'state' => 'ready', 'built_at' => '2025-12-20T10:00:00.000000Z'],
    ]);

    config(['pixelfed.year_review.enabled' => false]);
    $this->getJson('/api/v1.2/year-reviews')->assertNotFound();
});

it('opens the page for people who are signed in', function () {
    $this->get('/i/every-color')->assertRedirect('/login');
    $this->get('/i/every-color/2026')->assertRedirect('/login');

    $this->actingAs(User::factory()->create())->get('/i/every-color/2026')->assertOk();
    $this->get('/i/every-color/soon')->assertNotFound();
});
