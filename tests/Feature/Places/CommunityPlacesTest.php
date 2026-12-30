<?php

use App\Models\Place;
use App\Models\PlaceSuggestion;
use App\Models\User;
use App\Services\CommunityPlaceService;
use App\Services\PlaceDataService;
use App\Services\PlaceService;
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
        ['country_code' => 'US', 'code' => 'OH', 'name' => 'Ohio', 'lat' => 40.0, 'lng' => -83.0],
    ]);

    cpPlace(1, 'Grande Prairie', 'CA', '01', 55.17, -118.8, 63000);
    cpPlace(2, 'Beaverlodge', 'CA', '01', 55.21, -119.43, 2400);
    cpPlace(3, 'Toronto', 'CA', '08', 43.7, -79.4, 2600000);
    cpPlace(4, 'Grove City', 'US', 'OH', 39.88, -83.09, 41000);
});

function cpPlace(int $id, string $name, string $country, string $region, float $lat, float $lng, ?int $population = null, array $extra = []): void
{
    DB::table('places')->insert(array_merge([
        'id' => $id,
        'name' => $name,
        'slug' => Str::slug($name),
        'search_name' => PlaceDataService::searchName($name),
        'state' => CommunityPlaceService::regionName($country, $region),
        'country' => PlaceDataService::countryName($country),
        'country_code' => $country,
        'admin1_code' => $region,
        'lat' => $lat,
        'long' => $lng,
        'population' => $population,
        'created_at' => now(),
        'updated_at' => now(),
    ], $extra));
}

function cpUser(): User
{
    $user = User::factory()->create();
    $user->refresh();
    Passport::actingAs($user, ['read', 'write']);

    return $user;
}

function cpSearch(string $q): array
{
    return test()->getJson('/api/v1.1/compose/search/location?q='.rawurlencode($q))->assertOk()->json();
}

it('lists countries and their provinces', function () {
    cpUser();

    $countries = collect($this->getJson('/api/v1.2/places/countries')->assertOk()->json());

    expect($countries->firstWhere('code', 'CA'))->toBe(['code' => 'CA', 'name' => 'Canada']);

    $this->getJson('/api/v1.2/places/countries/ca/regions')
        ->assertOk()
        ->assertExactJson([['code' => '01', 'name' => 'Alberta'], ['code' => '08', 'name' => 'Ontario']]);
    $this->getJson('/api/v1.2/places/countries/zz/regions')->assertNotFound();
});

it('adds a community place pinned to the middle of its province', function () {
    $user = cpUser();

    $res = $this->postJson('/api/v1.2/places', ['name' => '  Grovedale ', 'country_code' => 'ca', 'admin1_code' => '01'])
        ->assertCreated()
        ->assertJsonPath('name', 'Grovedale')
        ->assertJsonPath('state', 'Alberta')
        ->assertJsonPath('community', true)
        ->assertJsonPath('pending', true);

    $place = Place::query()->findOrFail($res->json('id'));

    expect($place->id)->toBeGreaterThanOrEqual(Place::COMMUNITY_START_ID)
        ->and($place->source)->toBe(Place::COMMUNITY)
        ->and($place->status)->toBe(Place::PENDING)
        ->and($place->approximate)->toBeTrue()
        ->and((float) $place->lat)->toBe(55.0)
        ->and((float) $place->long)->toBe(-115.0)
        ->and((int) $place->created_by)->toBe((int) $user->profile_id)
        ->and($place->search_name)->toBe('grovedale');

    $second = $this->postJson('/api/v1.2/places', ['name' => 'Clairmont', 'country_code' => 'CA', 'admin1_code' => '01'])->assertCreated();

    expect((int) $second->json('id'))->toBe($place->id + 1);
});

it('keeps a shared location rounded to about a kilometre', function () {
    cpUser();

    $id = $this->postJson('/api/v1.2/places', ['name' => 'Wembley', 'country_code' => 'CA', 'admin1_code' => '01', 'lat' => 55.153456, 'lng' => -119.138654])
        ->assertCreated()
        ->json('id');

    $place = Place::query()->findOrFail($id);

    expect((float) $place->lat)->toBe(55.15)
        ->and((float) $place->long)->toBe(-119.14)
        ->and($place->approximate)->toBeFalse();
});

it('refuses a shared location in another country', function () {
    cpUser();

    $this->postJson('/api/v1.2/places', ['name' => 'Elsewhere', 'country_code' => 'CA', 'admin1_code' => '01', 'lat' => 39.9, 'lng' => -83.1])
        ->assertStatus(422)
        ->assertJsonPath('message', 'That location is not in Canada.');
});

it('points people to a place that already exists', function () {
    cpUser();

    $this->postJson('/api/v1.2/places', ['name' => 'Beaver Lodge', 'country_code' => 'CA', 'admin1_code' => '01'])
        ->assertStatus(409)
        ->assertJsonPath('error', 'exists')
        ->assertJsonPath('place.id', 2);

    $first = $this->postJson('/api/v1.2/places', ['name' => 'Grovedale', 'country_code' => 'CA', 'admin1_code' => '01'])->assertCreated()->json('id');

    cpUser();

    $this->postJson('/api/v1.2/places', ['name' => 'grovedale', 'country_code' => 'CA', 'admin1_code' => '01'])
        ->assertStatus(409)
        ->assertJsonPath('place.id', $first)
        ->assertJsonPath('place.pending', true);

    expect(Place::query()->where('source', Place::COMMUNITY)->count())->toBe(1);
});

it('checks the name, country and province', function () {
    cpUser();

    $this->postJson('/api/v1.2/places', ['name' => 'Grovedale', 'country_code' => 'CA'])->assertStatus(422)->assertJsonPath('message', 'Pick a state or province.');
    $this->postJson('/api/v1.2/places', ['name' => 'Grovedale', 'country_code' => 'CA', 'admin1_code' => '99'])->assertStatus(422);
    $this->postJson('/api/v1.2/places', ['name' => 'Grovedale', 'country_code' => 'ZZ', 'admin1_code' => '01'])->assertStatus(422)->assertJsonPath('message', 'Pick a country.');
    $this->postJson('/api/v1.2/places', ['name' => 'https://spam.example/x', 'country_code' => 'CA', 'admin1_code' => '01'])->assertStatus(422)->assertJsonPath('message', 'Place names cannot be links.');
    $this->postJson('/api/v1.2/places', ['name' => '!!', 'country_code' => 'CA', 'admin1_code' => '01'])->assertStatus(422);
    $this->postJson('/api/v1.2/places', ['name' => 'G', 'country_code' => 'CA', 'admin1_code' => '01'])->assertStatus(422);

    expect(Place::query()->where('source', Place::COMMUNITY)->exists())->toBeFalse();
});

it('limits how many places one person can have waiting', function () {
    $user = cpUser();

    foreach (range(1, CommunityPlaceService::PENDING_LIMIT) as $n) {
        CommunityPlaceService::create((int) $user->profile_id, 'Hamlet '.$n, 'CA', '01');
    }

    $this->postJson('/api/v1.2/places', ['name' => 'One more', 'country_code' => 'CA', 'admin1_code' => '01'])->assertStatus(429);
});

it('shows a pending place in search only to the person who added it', function () {
    $owner = cpUser();
    $place = CommunityPlaceService::create((int) $owner->profile_id, 'Grovedale', 'CA', '01');

    $mine = collect(cpSearch('grove'))->firstWhere('id', $place->id);

    expect($mine)->toMatchArray(['community' => true, 'pending' => true, 'state' => 'Alberta']);

    cpUser();

    expect(collect(cpSearch('grove'))->pluck('id'))->not->toContain($place->id);

    CommunityPlaceService::approve($place, 1);

    expect(collect(cpSearch('grove'))->firstWhere('id', $place->id))->toMatchArray(['pending' => false, 'community' => true]);
});

it('lets posts use pending places, follows merges, and refuses hidden ones', function () {
    $user = cpUser();
    $pending = CommunityPlaceService::create((int) $user->profile_id, 'Grovedale', 'CA', '01');
    $merged = CommunityPlaceService::create((int) $user->profile_id, 'Beaver Lodge', 'CA', '01');
    $hidden = CommunityPlaceService::create((int) $user->profile_id, 'Spam Town', 'CA', '01');

    CommunityPlaceService::merge($merged, Place::query()->findOrFail(2), 1);
    CommunityPlaceService::hide($hidden, 1);

    expect(PlaceService::usableId($pending->id))->toBe($pending->id)
        ->and(PlaceService::usableId($merged->id))->toBe(2)
        ->and(PlaceService::usableId($hidden->id))->toBeNull()
        ->and(PlaceService::usableId($hidden->id, $hidden->id))->toBe($hidden->id)
        ->and(PlaceService::usableId(999))->toBeNull()
        ->and(PlaceService::usableId(1))->toBe(1);
});

it('sends merged place pages to the place they joined and hides removed ones', function () {
    $user = cpUser();
    $merged = CommunityPlaceService::create((int) $user->profile_id, 'Beaver Lodge', 'CA', '01');
    $hidden = CommunityPlaceService::create((int) $user->profile_id, 'Spam Town', 'CA', '01');

    CommunityPlaceService::merge($merged, Place::query()->findOrFail(2), 1);
    CommunityPlaceService::hide($hidden, 1);

    $this->getJson('/api/v1.2/places/'.$merged->id)->assertOk()->assertJsonPath('merged_into.id', '2');
    $this->getJson('/api/v1.2/places/'.$hidden->id)->assertNotFound();
    $this->getJson('/api/v1.2/places/1')->assertOk()->assertJsonPath('community', false)->assertJsonPath('approximate', false);
});

it('takes edit suggestions, one open suggestion per person', function () {
    cpUser();

    $this->postJson('/api/v1.2/places/2/suggestions', ['name' => 'Beaverlodge'])->assertStatus(422);
    $this->postJson('/api/v1.2/places/2/suggestions', ['name' => 'Beaverlodge Town'])->assertCreated();
    $this->postJson('/api/v1.2/places/2/suggestions', ['country_code' => 'CA', 'admin1_code' => '08', 'note' => 'It moved'])->assertCreated();

    $suggestion = PlaceSuggestion::query()->sole();

    expect($suggestion->name)->toBeNull()
        ->and($suggestion->admin1_code)->toBe('08')
        ->and($suggestion->note)->toBe('It moved');
});
