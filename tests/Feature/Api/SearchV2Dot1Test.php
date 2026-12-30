<?php

use App\Models\Media;
use App\Models\Place;
use App\Models\Status;
use App\Models\User;
use App\Services\PlaceDataService;
use App\Services\PlaceService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Redis::flushdb();
    Cache::flush();

    $this->placeOwner = sv21User();

    sv21Place(1, 'Banff', 'CA', '01', 'Alberta', 7800);
    sv21Place(2, 'Banff', 'GB', 'SCT', 'Scotland', 4000);
    sv21Place(3, 'Banff Trail', 'CA', '01', 'Alberta');
    sv21Place(4, 'Canmore', 'CA', '01', 'Alberta', 15000);
    sv21Place(1000000, 'Banff Upper Hot Springs', 'CA', '01', 'Alberta', null, ['source' => Place::COMMUNITY]);
    sv21Place(1000001, 'Banff Lookout', 'CA', '01', 'Alberta', null, ['source' => Place::COMMUNITY, 'status' => Place::PENDING, 'created_by' => $this->placeOwner->profile_id]);
    sv21Place(1000002, 'Banff Spam', 'CA', '01', 'Alberta', null, ['source' => Place::COMMUNITY, 'status' => Place::HIDDEN]);

    sv21Post($this->placeOwner, 1);
    sv21Post($this->placeOwner, 1);
    sv21Post($this->placeOwner, 1, ['is_nsfw' => true]);
    sv21Post($this->placeOwner, 2);
    sv21Post($this->placeOwner, 1000000);
    sv21Post($this->placeOwner, 1000000);
    sv21Post($this->placeOwner, 1000002);
    sv21Post($this->placeOwner, 4);
});

function sv21User(): User
{
    $user = User::factory()->create();
    $user->refresh();

    return $user;
}

function sv21Place(int $id, string $name, string $country, string $region, string $state, ?int $population = null, array $extra = []): void
{
    DB::table('places')->insert(array_merge([
        'id' => $id,
        'name' => $name,
        'slug' => Str::slug($name),
        'search_name' => PlaceDataService::searchName($name),
        'state' => $state,
        'country' => PlaceDataService::countryName($country),
        'country_code' => $country,
        'admin1_code' => $region,
        'lat' => 51.18,
        'long' => -115.57,
        'population' => $population,
        'created_at' => now(),
        'updated_at' => now(),
    ], $extra));
}

function sv21Post(User $user, int $placeId, array $attrs = []): Status
{
    $status = Status::factory()->create([
        'profile_id' => $user->profile_id,
        'type' => 'photo',
        'scope' => 'public',
        'visibility' => 'public',
        'place_id' => $placeId,
        ...$attrs,
    ]);

    Media::create([
        'status_id' => $status->id,
        'profile_id' => $user->profile_id,
        'user_id' => $user->id,
        'media_path' => 'public/m/_v2/'.$user->profile_id.'/'.$status->id.'.jpg',
        'mime' => 'image/jpeg',
        'order' => 1,
    ]);

    return $status;
}

function sv21Places(string $query, array $params = []): array
{
    return test()->getJson('/api/v2.1/search?'.http_build_query(['q' => $query, ...$params]))->assertOk()->json('places');
}

describe('GET /api/v2.1/search', function () {
    it('requires authentication', function () {
        $this->getJson('/api/v2.1/search?q=banff')->assertUnauthorized();
    });

    it('returns everything v1.2 does plus places', function () {
        Passport::actingAs(sv21User(), ['read']);

        $this->getJson('/api/v2.1/search?q=banff')
            ->assertOk()
            ->assertJsonStructure(['accounts', 'hashtags', 'statuses', 'collections', 'groups', 'starter_kits', 'places', 'open', 'not_allowed']);

        $this->getJson('/api/v1.2/search?q=banff')->assertOk()->assertJsonMissingPath('places');
    });

    it('shows places with posts in mixed results, exact names first', function () {
        Passport::actingAs(sv21User(), ['read']);

        $places = sv21Places('banff');

        expect(array_column($places, 'id'))->toBe(['1', '2', '1000000'])
            ->and(array_column($places, 'posts_count'))->toBe([3, 1, 2])
            ->and($places[0])->toMatchArray(['name' => 'Banff', 'state' => 'Alberta', 'slug' => 'banff', 'community' => false, 'pending' => false, 'previews' => []])
            ->and($places[2]['community'])->toBeTrue();
    });

    it('lists places without posts and previews on the Places tab', function () {
        Passport::actingAs(sv21User(), ['read']);

        $places = sv21Places('banff', ['type' => 'places']);
        $previews = $places[0]['previews'];

        expect(array_column($places, 'id'))->toBe(['1', '2', '1000000', '3'])
            ->and($places[3]['posts_count'])->toBe(0)
            ->and($previews)->toHaveCount(2)
            ->and($previews[0])->toHaveKeys(['id', 'url', 'blurhash', 'description']);

        $this->getJson('/api/v2.1/search?q=banff&type=places')
            ->assertOk()
            ->assertJsonPath('accounts', [])
            ->assertJsonPath('statuses', []);
    });

    it('pages through the Places tab', function () {
        Passport::actingAs(sv21User(), ['read']);

        expect(array_column(sv21Places('banff', ['type' => 'places', 'limit' => 2, 'offset' => 2]), 'id'))->toBe(['1000000', '3']);
    });

    it('shows a pending place only to the person who added it', function () {
        Passport::actingAs(sv21User(), ['read']);

        expect(array_column(sv21Places('banff look', ['type' => 'places']), 'id'))->toBe([]);

        Passport::actingAs($this->placeOwner, ['read']);

        $places = sv21Places('banff look', ['type' => 'places']);

        expect(array_column($places, 'id'))->toBe(['1000001'])
            ->and($places[0]['pending'])->toBeTrue();
    });

    it('never shows hidden places', function () {
        Passport::actingAs(sv21User(), ['read']);

        expect(sv21Places('banff spam', ['type' => 'places']))->toBe([]);
    });

    it('narrows by province or country', function () {
        Passport::actingAs(sv21User(), ['read']);

        expect(array_column(sv21Places('banff, ab', ['type' => 'places']), 'id'))->toBe(['1', '1000000', '3'])
            ->and(array_column(sv21Places('banff alberta', ['type' => 'places']), 'id'))->toBe(['1', '1000000', '3'])
            ->and(array_column(sv21Places('banff scotland', ['type' => 'places']), 'id'))->toBe(['2'])
            ->and(array_column(sv21Places('banff, united kingdom', ['type' => 'places']), 'id'))->toBe(['2']);
    });

    it('leaves places out of handle, hashtag and short searches', function () {
        Passport::actingAs(sv21User(), ['read']);

        expect(sv21Places('#banff'))->toBe([])
            ->and(sv21Places('@banff'))->toBe([])
            ->and(sv21Places('b'))->toBe([]);
    });

    it('counts posts again when a place changes', function () {
        Passport::actingAs(sv21User(), ['read']);

        expect(sv21Places('canmore')[0]['posts_count'])->toBe(1);

        sv21Post($this->placeOwner, 4);

        expect(sv21Places('canmore')[0]['posts_count'])->toBe(1);

        PlaceService::clearStatusesByPlaceId(4);

        expect(sv21Places('canmore')[0]['posts_count'])->toBe(2);
    });
});
