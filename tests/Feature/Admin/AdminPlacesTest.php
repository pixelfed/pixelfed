<?php

use App\Models\Place;
use App\Models\PlaceSuggestion;
use App\Models\Status;
use App\Models\User;
use App\Services\CommunityPlaceService;
use App\Services\PlaceDataService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    DB::table('place_regions')->insert([
        ['country_code' => 'CA', 'code' => '01', 'name' => 'Alberta', 'lat' => 55.0, 'lng' => -115.0],
        ['country_code' => 'CA', 'code' => '08', 'name' => 'Ontario', 'lat' => 45.0, 'lng' => -80.0],
    ]);

    foreach ([[1, 'Grande Prairie', '01', 55.17, -118.8], [2, 'Beaverlodge', '01', 55.21, -119.43], [3, 'Toronto', '08', 43.7, -79.4]] as [$id, $name, $region, $lat, $lng]) {
        DB::table('places')->insert([
            'id' => $id,
            'name' => $name,
            'slug' => Str::slug($name),
            'search_name' => PlaceDataService::searchName($name),
            'state' => $region === '01' ? 'Alberta' : 'Ontario',
            'country' => 'Canada',
            'country_code' => 'CA',
            'admin1_code' => $region,
            'lat' => $lat,
            'long' => $lng,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $this->placeOwner = User::factory()->create();
    $this->placeOwner->refresh();
});

function apCommunity(User $owner, string $name, string $region = '01'): Place
{
    return CommunityPlaceService::create((int) $owner->profile_id, $name, 'CA', $region);
}

function apPost(User $owner, Place $place): Status
{
    return Status::factory()->create(['profile_id' => $owner->profile_id, 'type' => 'photo', 'scope' => 'public', 'visibility' => 'public', 'place_id' => $place->id]);
}

it('lists places waiting for review with a likely match', function () {
    $place = apCommunity($this->placeOwner, 'Beaver Lodge');
    apCommunity($this->placeOwner, 'Grovedale');

    actingAsAdminApi();

    $res = $this->getJson('/api/v1.2/admin/places?tab=review')->assertOk();
    $row = collect($res->json('data'))->firstWhere('id', (string) $place->id);

    expect($res->json('counts.review'))->toBe(2)
        ->and($row['looks_like']['id'])->toBe('2')
        ->and($row['created_by']['id'])->toBe((string) $this->placeOwner->profile_id)
        ->and($row['approximate'])->toBeTrue();

    $this->getJson('/api/v1.2/admin/places/'.$place->id)
        ->assertOk()
        ->assertJsonPath('lookalikes.0.name', 'Beaverlodge');
});

it('approves a place so everyone can find it', function () {
    $place = apCommunity($this->placeOwner, 'Grovedale');

    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/places/'.$place->id.'/approve')->assertOk()->assertJsonPath('status', 'approved');
    $this->postJson('/api/v1.2/admin/places/'.$place->id.'/approve')->assertStatus(422);

    expect($place->fresh()->status)->toBe(Place::APPROVED)
        ->and($place->fresh()->reviewed_at)->not->toBeNull();
});

it('merges a place, moving its posts and keeping its name searchable', function () {
    $place = apCommunity($this->placeOwner, 'Beaver Lodge');
    $post = apPost($this->placeOwner, $place);

    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/places/'.$place->id.'/merge', ['into' => 2])
        ->assertOk()
        ->assertJsonPath('posts', 1)
        ->assertJsonPath('into.aliases', []);

    expect((int) $post->fresh()->place_id)->toBe(2)
        ->and($place->fresh()->status)->toBe(Place::MERGED)
        ->and((int) $place->fresh()->merged_into)->toBe(2);

    $viewer = User::factory()->create();
    $viewer->refresh();
    Passport::actingAs($viewer, ['read']);

    expect($this->getJson('/api/v1.1/compose/search/location?q=beaver%20lod')->json('*.id'))->toBe([2]);
});

it('hides a place and takes it off posts', function () {
    $place = apCommunity($this->placeOwner, 'Spam Town');
    $post = apPost($this->placeOwner, $place);

    actingAsAdminApi();

    $this->postJson('/api/v1.2/admin/places/'.$place->id.'/hide')->assertOk()->assertJsonPath('posts', 1);
    $this->postJson('/api/v1.2/admin/places/1/hide')->assertStatus(422);

    expect($post->fresh()->place_id)->toBeNull()
        ->and($place->fresh()->status)->toBe(Place::HIDDEN);
});

it('edits the name, province and exact spot', function () {
    $place = apCommunity($this->placeOwner, 'Grovdale');

    actingAsAdminApi();

    $this->patchJson('/api/v1.2/admin/places/'.$place->id, ['name' => 'Grovedale', 'country_code' => 'CA', 'admin1_code' => '08', 'lat' => 44.5, 'lng' => -79.1])
        ->assertOk()
        ->assertJsonPath('name', 'Grovedale')
        ->assertJsonPath('state', 'Ontario')
        ->assertJsonPath('approximate', false)
        ->assertJsonPath('lat', 44.5);

    $this->patchJson('/api/v1.2/admin/places/'.$place->id, ['lat' => null, 'lng' => null])
        ->assertOk()
        ->assertJsonPath('approximate', true)
        ->assertJsonPath('lat', 45);

    $this->patchJson('/api/v1.2/admin/places/'.$place->id, ['country_code' => 'CA', 'admin1_code' => '42'])->assertStatus(422);

    expect($place->fresh()->search_name)->toBe('grovedale');
});

it('accepts and dismisses edit suggestions', function () {
    $first = PlaceSuggestion::query()->create(['place_id' => 2, 'profile_id' => $this->placeOwner->profile_id, 'name' => 'Beaverlodge Town', 'status' => PlaceSuggestion::OPEN]);
    $second = PlaceSuggestion::query()->create(['place_id' => 1, 'profile_id' => $this->placeOwner->profile_id, 'note' => 'Wrong spot', 'status' => PlaceSuggestion::OPEN]);

    actingAsAdminApi();

    $this->getJson('/api/v1.2/admin/places?tab=suggestions')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('counts.suggestions', 2);

    $this->postJson('/api/v1.2/admin/places/suggestions/'.$first->id.'/accept')->assertOk()->assertJsonPath('place.name', 'Beaverlodge Town');
    $this->postJson('/api/v1.2/admin/places/suggestions/'.$second->id.'/dismiss')->assertOk();
    $this->postJson('/api/v1.2/admin/places/suggestions/'.$second->id.'/dismiss')->assertNotFound();

    expect(Place::query()->find(2)->name)->toBe('Beaverlodge Town')
        ->and($first->fresh()->status)->toBe(PlaceSuggestion::ACCEPTED)
        ->and($second->fresh()->status)->toBe(PlaceSuggestion::DISMISSED);
});

it('counts places and suggestions waiting for staff', function () {
    apCommunity($this->placeOwner, 'Grovedale');
    PlaceSuggestion::query()->create(['place_id' => 1, 'profile_id' => $this->placeOwner->profile_id, 'note' => 'Wrong spot', 'status' => PlaceSuggestion::OPEN]);

    actingAsAdminApi();

    $this->getJson('/api/v1.2/admin/counts')->assertOk()->assertJsonPath('places', 2);
});

it('keeps places admin to staff with the places area', function () {
    $user = User::factory()->create();
    $user->refresh();
    Passport::actingAs($user, ['admin:read', 'admin:write']);

    $this->getJson('/api/v1.2/admin/places')->assertForbidden();
    $this->postJson('/api/v1.2/admin/places/1/approve')->assertForbidden();
});
