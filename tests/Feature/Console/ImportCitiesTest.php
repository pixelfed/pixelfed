<?php

use App\Models\PlaceRegion;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->importDir = sys_get_temp_dir().'/pf-places-import-'.uniqid();
    File::makeDirectory($this->importDir, 0755, true);
    file_put_contents($this->importDir.'/places-admin1.tsv', "country_code\tcode\tname\nCA\t01\tAlberta\nCA\t08\tOntario\n");
});

afterEach(function () {
    File::deleteDirectory($this->importDir);
});

function icDataset(string $dir, array $rows): string
{
    $lines = ["id\tgeonames_id\tname\tcountry_code\tadmin1_code\tlat\tlng\tpopulation"];

    foreach ($rows as $row) {
        $lines[] = implode("\t", $row);
    }

    file_put_contents($dir.'/places.tsv', implode("\n", $lines)."\n");

    return $dir.'/places.tsv';
}

function icRows(): array
{
    return [
        [1, 5964347, 'Grande Prairie', 'CA', '01', '55.16667', '-118.80271', 63166],
        [2, 5888001, 'Beaverlodge', 'CA', '01', '55.21664', '-119.43605', 2465],
        [3, '', 'Etobicoke', 'CA', '08', '43.65421', '-79.56711', ''],
        [4, 6167865, 'Toronto', 'CA', '08', '43.70011', '-79.4163', 2600000],
        [1000002, 1, 'Not official', 'CA', '01', '55', '-118', ''],
    ];
}

function icCommunity(): void
{
    DB::table('places')->insert([
        'id' => 1000001,
        'slug' => 'grovedale',
        'name' => 'Grovedale',
        'state' => 'Alberta',
        'country' => 'Canada',
        'lat' => 55.0,
        'long' => -118.8,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('imports places with their province and leaves community places alone', function () {
    icCommunity();
    $dataset = icDataset($this->importDir, icRows());

    $this->artisan('import:cities', ['--dataset' => $dataset, '--regions' => $this->importDir.'/places-admin1.tsv'])
        ->assertSuccessful();

    $place = DB::table('places')->where('id', 1)->first();

    expect($place)->toMatchArray([
        'geonames_id' => 5964347,
        'name' => 'Grande Prairie',
        'slug' => 'grande-prairie',
        'search_name' => 'grande prairie',
        'state' => 'Alberta',
        'country' => 'Canada',
        'country_code' => 'CA',
        'admin1_code' => '01',
        'population' => 63166,
    ])
        ->and(DB::table('places')->where('id', 3)->value('state'))->toBe('Ontario')
        ->and(DB::table('places')->where('id', 3)->value('geonames_id'))->toBeNull()
        ->and(DB::table('places')->where('id', 1000002)->exists())->toBeFalse()
        ->and(DB::table('places')->where('id', 1000001)->value('name'))->toBe('Grovedale')
        ->and(DB::table('places')->count())->toBe(5);

    $alberta = PlaceRegion::query()->where('country_code', 'CA')->where('code', '01')->firstOrFail();

    expect($alberta->name)->toBe('Alberta')
        ->and(round($alberta->lat, 4))->toBe(round((55.16667 + 55.21664) / 2, 4))
        ->and(round($alberta->lng, 4))->toBe(round((-118.80271 + -119.43605) / 2, 4));
});

it('updates places in place when run again', function () {
    $rows = icRows();
    $dataset = icDataset($this->importDir, $rows);

    $this->artisan('import:cities', ['--dataset' => $dataset, '--regions' => $this->importDir.'/places-admin1.tsv'])->assertSuccessful();

    $rows[1][5] = '55.2';
    $rows[] = [5, 9000006, 'Hythe', 'CA', '01', '55.33', '-119.56', 800];
    icDataset($this->importDir, $rows);

    $this->artisan('import:cities', ['--dataset' => $dataset, '--regions' => $this->importDir.'/places-admin1.tsv'])->assertSuccessful();

    expect(DB::table('places')->count())->toBe(5)
        ->and((float) DB::table('places')->where('id', 2)->value('lat'))->toBe(55.2)
        ->and(DB::table('places')->where('id', 5)->value('state'))->toBe('Alberta')
        ->and(PlaceRegion::query()->count())->toBe(2);
});

it('refuses to overwrite places whose IDs do not line up unless forced', function () {
    DB::table('places')->insert([
        'id' => 1,
        'slug' => 'somewhere-else',
        'name' => 'Somewhere Else',
        'country' => 'Canada',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $dataset = icDataset($this->importDir, icRows());

    $this->artisan('import:cities', ['--dataset' => $dataset, '--regions' => $this->importDir.'/places-admin1.tsv'])
        ->expectsOutputToContain('do not line up')
        ->assertFailed();

    expect(DB::table('places')->where('id', 1)->value('name'))->toBe('Somewhere Else');

    $this->artisan('import:cities', ['--dataset' => $dataset, '--regions' => $this->importDir.'/places-admin1.tsv', '--force' => true])
        ->assertSuccessful();

    expect(DB::table('places')->where('id', 1)->value('name'))->toBe('Grande Prairie');
});

it('still imports the older cities.json format by row order', function () {
    icCommunity();
    file_put_contents($this->importDir.'/cities.json', json_encode([
        ['country' => 'CA', 'name' => 'Grande Prairie', 'lat' => '55.16667', 'lng' => '-118.80271'],
        ['country' => 'US', 'name' => 'Grove City', 'lat' => '39.88145', 'lng' => '-83.09296'],
    ]));

    $this->artisan('import:cities', ['--dataset' => $this->importDir.'/cities.json', '--regions' => $this->importDir.'/missing.tsv'])
        ->assertSuccessful();

    expect(DB::table('places')->where('id', 2)->value('country'))->toBe('USA')
        ->and(DB::table('places')->where('id', 2)->value('country_code'))->toBe('US')
        ->and(DB::table('places')->where('id', 2)->value('search_name'))->toBe('grove city')
        ->and(DB::table('places')->count())->toBe(3);
});
