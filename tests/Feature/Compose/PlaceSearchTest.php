<?php

use App\Models\User;
use App\Services\PlaceDataService;
use App\Services\PlaceService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Cache::forget(PlaceService::POPULAR_CACHE_KEY);
});

function psPlace(int $id, string $name, string $state, string $country, string $code, ?int $population = null): void
{
    DB::table('places')->insert([
        'id' => $id,
        'slug' => Str::slug($name),
        'name' => $name,
        'search_name' => PlaceDataService::searchName($name),
        'state' => $state,
        'country' => $country,
        'country_code' => $code,
        'population' => $population,
        'lat' => 40.0 + $id / 100,
        'long' => -80.0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function psUser(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

it('finds places by the start of the name and tells same names apart by province', function () {
    psPlace(1, 'Grove City', 'Florida', 'USA', 'US', 8000);
    psPlace(2, 'Grove City', 'Ohio', 'USA', 'US', 41000);
    psPlace(3, 'Grove City', 'Pennsylvania', 'USA', 'US', 7900);
    psPlace(4, 'Cottage Grove', 'Oregon', 'USA', 'US', 10000);

    $results = $this->actingAs(psUser(), 'api')
        ->getJson('/api/v1.1/compose/search/location?q=grove%20city')
        ->assertOk()
        ->json();

    expect(collect($results)->pluck('state')->all())->toBe(['Ohio', 'Florida', 'Pennsylvania'])
        ->and($results[0])->toMatchArray(['id' => 2, 'name' => 'Grove City', 'country' => 'USA', 'country_code' => 'US']);
});

it('narrows by province or country after a comma', function () {
    psPlace(1, 'Grove City', 'Florida', 'USA', 'US', 8000);
    psPlace(2, 'Grove City', 'Ohio', 'USA', 'US', 41000);
    psPlace(5, 'Grovedale', 'Victoria', 'Australia', 'AU', 13000);

    $user = psUser();

    expect($this->actingAs($user, 'api')->getJson('/api/v1.1/compose/search/location?q=grove%20city%2C%20flor')->json('*.id'))->toBe([1])
        ->and($this->actingAs($user, 'api')->getJson('/api/v1.1/compose/search/location?q=grove%2C%20AU')->json('*.id'))->toBe([5]);
});

it('matches names without their accents and keeps apostrophes', function () {
    psPlace(6, 'Montréal', 'Quebec', 'Canada', 'CA', 1600000);
    psPlace(7, "L'Assomption", 'Quebec', 'Canada', 'CA', 22000);

    $user = psUser();

    expect($this->actingAs($user, 'api')->getJson('/api/v1.1/compose/search/location?q=montreal')->json('0.name'))->toBe('Montréal')
        ->and($this->actingAs($user, 'api')->getJson('/api/v1.1/compose/search/location?q='.rawurlencode("L'Assom"))->json('0.id'))->toBe(7);
});

it('ranks places people post from above bigger ones', function () {
    psPlace(1, 'Grove City', 'Florida', 'USA', 'US', 8000);
    psPlace(2, 'Grove City', 'Ohio', 'USA', 'US', 41000);
    Cache::put(PlaceService::POPULAR_CACHE_KEY, [1 => 12], now()->addHour());

    expect($this->actingAs(psUser(), 'api')->getJson('/api/v1.1/compose/search/location?q=grove%20city')->json('*.id'))->toBe([1, 2]);
});
