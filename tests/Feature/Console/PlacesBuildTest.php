<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->placesDir = sys_get_temp_dir().'/pf-places-build-'.uniqid();
    File::makeDirectory($this->placesDir, 0755, true);
});

afterEach(function () {
    File::deleteDirectory($this->placesDir);
});

function pbCity(int $gid, string $name, string $lat, string $lng, string $country, string $admin1, int $population = 0, string $alts = '', string $feature = 'PPL'): string
{
    return implode("\t", [$gid, $name, $name, $alts, $lat, $lng, 'P', $feature, $country, '', $admin1, '', '', '', $population, '', '0', 'America/Edmonton', '2026-12-01']);
}

function pbWrite(string $dir, array $cities): array
{
    $legacy = $dir.'/cities.json';
    $geo = $dir.'/cities500.txt';
    $admin1 = $dir.'/admin1CodesASCII.txt';

    file_put_contents($legacy, json_encode([
        ['country' => 'CA', 'name' => 'Grande Prairie', 'lat' => '55.16667', 'lng' => '-118.80271'],
        ['country' => 'CA', 'name' => 'Beaverlodge', 'lat' => '55.2', 'lng' => '-119.4'],
        ['country' => 'DE', 'name' => 'Lübbenau', 'lat' => '51.86217', 'lng' => '13.95168'],
        ['country' => 'CA', 'name' => 'Etobicoke', 'lat' => '43.65421', 'lng' => '-79.56711'],
    ]));
    file_put_contents($geo, implode("\n", $cities)."\n");
    file_put_contents($admin1, "CA.01\tAlberta\tAlberta\t5883102\nCA.08\tOntario\tOntario\t6093943\nDE.11\tBrandenburg\tBrandenburg\t2945356\n");

    return [$legacy, $geo, $admin1];
}

function pbCities(): array
{
    return [
        pbCity(5964347, 'Grande Prairie', '55.16667', '-118.80271', 'CA', '01', 63166),
        pbCity(9000004, 'Grande Prairie', '55.16667', '-118.80271', 'CA', '01', 0, '', 'PPLX'),
        pbCity(5888001, 'Beaverlodge', '55.21664', '-119.43605', 'CA', '01', 2465),
        pbCity(2875601, 'Lubnjow', '51.86217', '13.95168', 'DE', '11', 16000, 'Lübbenau,Lübbenau/Spreewald'),
        pbCity(6167865, 'Toronto', '43.70011', '-79.4163', 'CA', '08', 2600000),
        pbCity(9000001, 'Clairmont', '55.26', '-118.78', 'CA', '01', 1000),
        pbCity(9000002, 'Old Fort', '55.3', '-118.9', 'CA', '01', 0, '', 'PPLH'),
    ];
}

function pbRows(string $path): array
{
    $lines = array_values(array_filter(explode("\n", (string) file_get_contents($path))));
    $header = explode("\t", array_shift($lines));
    $rows = [];

    foreach ($lines as $line) {
        $row = array_combine($header, explode("\t", $line));
        $rows[(int) ($row['id'] ?? count($rows))] = $row;
    }

    return $rows;
}

it('merges GeoNames into the legacy dataset without changing place IDs', function () {
    [$legacy, $geo, $admin1] = pbWrite($this->placesDir, pbCities());

    $this->artisan('places:build', ['cities' => $geo, 'admin1' => $admin1, '--base' => $legacy, '--out' => $this->placesDir])
        ->assertSuccessful();

    $rows = pbRows($this->placesDir.'/places.tsv');

    expect(array_keys($rows))->toBe([1, 2, 3, 4, 5, 6])
        ->and($rows[1])->toMatchArray(['geonames_id' => '5964347', 'name' => 'Grande Prairie', 'admin1_code' => '01', 'population' => '63166'])
        ->and($rows[2])->toMatchArray(['geonames_id' => '5888001', 'name' => 'Beaverlodge', 'lat' => '55.21664', 'lng' => '-119.43605'])
        ->and($rows[3])->toMatchArray(['geonames_id' => '2875601', 'name' => 'Lübbenau', 'admin1_code' => '11'])
        ->and($rows[4])->toMatchArray(['geonames_id' => '', 'name' => 'Etobicoke', 'admin1_code' => '08', 'lat' => '43.65421'])
        ->and($rows[5])->toMatchArray(['geonames_id' => '6167865', 'name' => 'Toronto', 'admin1_code' => '08'])
        ->and($rows[6])->toMatchArray(['geonames_id' => '9000001', 'name' => 'Clairmont', 'country_code' => 'CA', 'admin1_code' => '01']);

    $regions = array_values(array_filter(explode("\n", (string) file_get_contents($this->placesDir.'/places-admin1.tsv'))));

    expect($regions)->toBe([
        "country_code\tcode\tname",
        "CA\t01\tAlberta",
        "CA\t08\tOntario",
        "DE\t11\tBrandenburg",
    ]);
});

it('keeps IDs and adds new places when rebuilt from its own output', function () {
    [$legacy, $geo, $admin1] = pbWrite($this->placesDir, pbCities());

    $this->artisan('places:build', ['cities' => $geo, 'admin1' => $admin1, '--base' => $legacy, '--out' => $this->placesDir])->assertSuccessful();

    $next = pbCities();
    $next[5] = pbCity(9000001, 'Clairmont', '55.2611', '-118.7811', 'CA', '01', 1100);
    $next[] = pbCity(9000006, 'Hythe', '55.33', '-119.56', 'CA', '01', 800);
    file_put_contents($geo, implode("\n", $next)."\n");

    $this->artisan('places:build', ['cities' => $geo, 'admin1' => $admin1, '--base' => $this->placesDir.'/places.tsv', '--out' => $this->placesDir])
        ->assertSuccessful();

    $rows = pbRows($this->placesDir.'/places.tsv');

    expect(array_keys($rows))->toBe([1, 2, 3, 4, 5, 6, 7])
        ->and($rows[6])->toMatchArray(['name' => 'Clairmont', 'lat' => '55.26', 'population' => '1000'])
        ->and($rows[7])->toMatchArray(['geonames_id' => '9000006', 'name' => 'Hythe'])
        ->and($rows[3]['name'])->toBe('Lübbenau');
});

it('reads cities500 straight from the zip', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('zip extension missing');
    }

    [$legacy, $geo, $admin1] = pbWrite($this->placesDir, pbCities());
    $zip = new ZipArchive;
    $zip->open($this->placesDir.'/cities500.zip', ZipArchive::CREATE);
    $zip->addFile($geo, 'cities500.txt');
    $zip->close();

    $this->artisan('places:build', ['cities' => $this->placesDir.'/cities500.zip', 'admin1' => $admin1, '--base' => $legacy, '--out' => $this->placesDir])
        ->assertSuccessful();

    expect(pbRows($this->placesDir.'/places.tsv'))->toHaveCount(6);
});

it('stops before official places reach the community ID range', function () {
    [, $geo, $admin1] = pbWrite($this->placesDir, pbCities());
    $base = $this->placesDir.'/base.tsv';
    file_put_contents($base, "id\tgeonames_id\tname\tcountry_code\tadmin1_code\tlat\tlng\tpopulation\n999999\t5964347\tGrande Prairie\tCA\t01\t55.16667\t-118.80271\t63166\n");

    $this->artisan('places:build', ['cities' => $geo, 'admin1' => $admin1, '--base' => $base, '--out' => $this->placesDir])
        ->expectsOutputToContain('community places start')
        ->assertFailed();

    expect(is_file($this->placesDir.'/places.tsv'))->toBeFalse();
});

it('fails clearly when a file is missing or the wrong one', function () {
    [$legacy, $geo, $admin1] = pbWrite($this->placesDir, pbCities());

    $this->artisan('places:build', ['cities' => $this->placesDir.'/nope.txt', 'admin1' => $admin1, '--base' => $legacy, '--out' => $this->placesDir])
        ->assertFailed();

    $this->artisan('places:build', ['cities' => $geo, 'admin1' => $geo, '--base' => $legacy, '--out' => $this->placesDir])
        ->expectsOutputToContain('admin1CodesASCII.txt')
        ->assertFailed();
});

it('says why a GeoNames file cannot be read', function () {
    [$legacy, $geo, $admin1] = pbWrite($this->placesDir, pbCities());

    file_put_contents($admin1, "CA.01 Alberta Alberta 5883102\nCA.08 Ontario Ontario 6093943\n");
    $this->artisan('places:build', ['cities' => $geo, 'admin1' => $admin1, '--base' => $legacy, '--out' => $this->placesDir])
        ->expectsOutputToContain('has no tabs')
        ->assertFailed();

    file_put_contents($admin1, "<!DOCTYPE html>\n<html><body>Too many requests</body></html>\n");
    $this->artisan('places:build', ['cities' => $geo, 'admin1' => $admin1, '--base' => $legacy, '--out' => $this->placesDir])
        ->expectsOutputToContain('is a web page')
        ->assertFailed();

    file_put_contents($admin1, "\xEF\xBB\xBFCA.01\tAlberta\tAlberta\t5883102\nCA.08\tOntario\tOntario\t6093943\nDE.11\tBrandenburg\tBrandenburg\t2945356\n");
    $this->artisan('places:build', ['cities' => $geo, 'admin1' => $admin1, '--base' => $legacy, '--out' => $this->placesDir])
        ->assertSuccessful();

    expect(file_get_contents($this->placesDir.'/places-admin1.tsv'))->toContain("CA\t01\tAlberta");
});
