<?php

namespace App\Console\Commands\Admin;

use App\Services\PlaceDataService;
use App\Support\MemoryLimit;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class BuildPlaces extends Command
{
    protected $signature = 'places:build
        {cities : Path to cities500.zip or cities500.txt from download.geonames.org}
        {admin1 : Path to admin1CodesASCII.txt from download.geonames.org}
        {--base= : Dataset to keep place IDs from. Defaults to storage/app/places.tsv, then storage/app/cities.json}
        {--out= : Folder to write places.tsv and places-admin1.tsv to. Defaults to storage/app}';

    protected $description = 'Merge GeoNames exports into the bundled places dataset without changing existing place IDs';

    public const SKIP_FEATURES = ['PPLCH', 'PPLH', 'PPLQ', 'PPLW'];

    public const EXACT_KM = 0.05;

    public const MATCH_KM = 10.0;

    public const RENAME_KM = 5.0;

    public const REGION_KM = 25.0;

    public const CELL = 0.5;

    public const ADMIN1_URL = 'https://download.geonames.org/export/dump/admin1CodesASCII.txt';

    public const CITIES_URL = 'https://download.geonames.org/export/dump/cities500.zip';

    protected array $geo = [];

    protected array $alts = [];

    protected array $names = [];

    protected array $grid = [];

    protected array $claimed = [];

    protected ?ZipArchive $zip = null;

    protected array $stats = [
        'base' => 0,
        'kept' => 0,
        'missing' => 0,
        'exact' => 0,
        'near' => 0,
        'renamed' => 0,
        'unmatched' => 0,
        'added' => 0,
        'duplicates' => 0,
    ];

    public function handle(): int
    {
        MemoryLimit::raise('2048M');

        $out = rtrim((string) ($this->option('out') ?: storage_path('app')), '/');

        if (! is_dir($out) || ! is_writable($out)) {
            $this->error("Cannot write to {$out}");

            return self::FAILURE;
        }

        try {
            $regions = $this->readRegions((string) $this->argument('admin1'));
            $this->info('Read '.number_format(count($regions)).' states and provinces.');

            $cities = $this->readCities((string) $this->argument('cities'));
            $this->info('Read '.number_format($cities).' GeoNames places.');

            [$basePath, $base] = $this->readBase();
            $this->stats['base'] = count($base);
            $this->info('Keeping IDs from '.$basePath.' ('.number_format(count($base)).' places).');

            $rows = $this->merge($base);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        PlaceDataService::writeTsv($out.'/places.tsv', PlaceDataService::DATASET_COLUMNS, $rows);
        PlaceDataService::writeTsv($out.'/places-admin1.tsv', PlaceDataService::REGION_COLUMNS, $regions);

        $this->line('');
        $this->table(['', 'Places'], [
            ['In the old dataset', number_format($this->stats['base'])],
            ['Kept by GeoNames ID', number_format($this->stats['kept'])],
            ['Matched by name and position', number_format($this->stats['exact'])],
            ['Matched by name nearby', number_format($this->stats['near'])],
            ['Matched by another name, name kept', number_format($this->stats['renamed'])],
            ['No longer in GeoNames, kept as is', number_format($this->stats['missing'] + $this->stats['unmatched'])],
            ['New places', number_format($this->stats['added'])],
            ['Skipped as duplicates', number_format($this->stats['duplicates'])],
            ['Total', number_format(count($rows))],
            ['Highest ID', number_format((int) array_key_last($rows))],
        ]);
        $this->line('');
        $this->info("Wrote {$out}/places.tsv and {$out}/places-admin1.tsv");
        $this->line('Commit both files, then run: php artisan import:cities');

        return self::SUCCESS;
    }

    protected function readRegions(string $path): array
    {
        $handle = $this->open($path);
        $regions = [];
        $first = null;

        while (($line = fgets($handle)) !== false) {
            $line = $this->clean($line, $first);
            $cells = explode("\t", $line);

            if (count($cells) < 2 || ! str_contains($cells[0], '.')) {
                continue;
            }

            [$country, $code] = explode('.', $cells[0], 2);
            $name = trim($cells[1]);

            if (strlen($country) !== 2 || $code === '' || $name === '') {
                continue;
            }

            $regions[$country.'.'.$code] = ['country_code' => $country, 'code' => $code, 'name' => $name];
        }

        fclose($handle);

        if ($regions === []) {
            throw new RuntimeException($this->explain($path, $first, 'admin1CodesASCII.txt', self::ADMIN1_URL));
        }

        ksort($regions);

        return array_values($regions);
    }

    protected function readCities(string $path): int
    {
        $handle = $this->open($path);
        $count = 0;
        $first = null;

        while (($line = fgets($handle)) !== false) {
            $cells = explode("\t", $this->clean($line, $first));

            if (count($cells) < 15 || ! ctype_digit($cells[0])) {
                continue;
            }

            [$gid, $name, $ascii, $alts, $lat, $lng, $class, $feature, $country] = $cells;
            $name = trim($name);

            if ($class !== 'P' || in_array($feature, self::SKIP_FEATURES, true) || $name === '' || strlen($country) !== 2 || ! is_numeric($lat) || ! is_numeric($lng)) {
                continue;
            }

            $gid = (int) $gid;
            $lat = (float) $lat;
            $lng = (float) $lng;
            $this->geo[$gid] = [$name, $country, trim($cells[10]), $lat, $lng, (int) $cells[14]];

            foreach (array_unique([PlaceDataService::matchKey($name), PlaceDataService::matchKey($ascii)]) as $key) {
                $this->names[$country][$key][] = $gid;
            }

            if ($alts !== '') {
                $this->alts[$gid] = $alts;
            }

            $this->grid[$country][$this->cell($lat, $lng)][] = $gid;
            $count++;
        }

        fclose($handle);

        if ($count === 0) {
            throw new RuntimeException($this->explain($path, $first, 'cities500.txt', self::CITIES_URL));
        }

        return $count;
    }

    protected function readBase(): array
    {
        $path = (string) ($this->option('base') ?: (is_file(PlaceDataService::datasetPath()) ? PlaceDataService::datasetPath() : PlaceDataService::legacyPath()));

        if (! is_file($path)) {
            throw new RuntimeException("Cannot find the current dataset at {$path}");
        }

        if (str_ends_with($path, '.json')) {
            $legacy = json_decode((string) file_get_contents($path), true);

            if (! is_array($legacy)) {
                throw new RuntimeException("Cannot read {$path}");
            }

            $rows = [];

            foreach (array_values($legacy) as $index => $city) {
                $rows[] = [
                    'id' => $index + 1,
                    'geonames_id' => '',
                    'name' => (string) ($city['name'] ?? ''),
                    'country_code' => (string) ($city['country'] ?? ''),
                    'admin1_code' => '',
                    'lat' => (string) ($city['lat'] ?? ''),
                    'lng' => (string) ($city['lng'] ?? ''),
                    'population' => '',
                ];
            }

            return [$path, $rows];
        }

        $rows = [];

        foreach (PlaceDataService::readTsv($path, PlaceDataService::DATASET_COLUMNS) as $row) {
            $row['id'] = (int) $row['id'];
            $rows[] = $row;
        }

        return [$path, $rows];
    }

    protected function merge(array $base): array
    {
        $out = [];
        $pending = [];
        $next = 1;

        foreach ($base as $row) {
            $id = (int) $row['id'];
            $next = max($next, $id + 1);
            $gid = $row['geonames_id'] === '' ? null : (int) $row['geonames_id'];

            if ($gid !== null && isset($this->geo[$gid]) && ! isset($this->claimed[$gid])) {
                $out[$id] = $this->claim($id, $gid, $row['name']);
                $this->stats['kept']++;
            } elseif ($gid !== null) {
                $out[$id] = $row;
                $this->stats['missing']++;
            } else {
                $pending[] = $row;
            }
        }

        foreach (['exact' => self::EXACT_KM, 'near' => self::MATCH_KM] as $stat => $limit) {
            $left = [];

            foreach ($pending as $row) {
                $gid = $this->byName($row, $limit);

                if ($gid === null) {
                    $left[] = $row;

                    continue;
                }

                $out[(int) $row['id']] = $this->claim((int) $row['id'], $gid, $row['name']);
                $this->stats[$stat]++;
            }

            $pending = $left;
        }

        foreach ($pending as $row) {
            $id = (int) $row['id'];
            $gid = $this->byAlias($row);

            if ($gid !== null) {
                $out[$id] = $this->claim($id, $gid, $row['name']);
                $this->stats['renamed']++;

                continue;
            }

            if ($row['admin1_code'] === '' && is_numeric($row['lat']) && is_numeric($row['lng'])) {
                $nearest = $this->nearest($row['country_code'], (float) $row['lat'], (float) $row['lng'], self::REGION_KM);
                $row['admin1_code'] = $nearest !== null ? $this->geo[$nearest][2] : '';
            }

            $row['id'] = $id;
            $out[$id] = $row;
            $this->stats['unmatched']++;
        }

        $seen = [];

        foreach ($out as $row) {
            $seen[$this->dedupeKey($row)] = true;
        }

        $fresh = array_diff_key($this->geo, $this->claimed);
        ksort($fresh);

        foreach (array_keys($fresh) as $gid) {
            $row = $this->claim($next, $gid);
            $key = $this->dedupeKey($row);

            if (isset($seen[$key])) {
                $this->stats['duplicates']++;

                continue;
            }

            if ($next > PlaceDataService::OFFICIAL_MAX_ID) {
                throw new RuntimeException('Official places would pass ID '.PlaceDataService::OFFICIAL_MAX_ID.', where community places start.');
            }

            $seen[$key] = true;
            $out[$next] = $row;
            $next++;
            $this->stats['added']++;
        }

        ksort($out);

        return $out;
    }

    protected function claim(int $id, int $gid, ?string $keepName = null): array
    {
        $this->claimed[$gid] = $id;
        [$name, $country, $admin1, $lat, $lng, $population] = $this->geo[$gid];

        return [
            'id' => $id,
            'geonames_id' => $gid,
            'name' => $keepName !== null && trim($keepName) !== '' ? $keepName : $name,
            'country_code' => $country,
            'admin1_code' => $admin1,
            'lat' => $this->coordinate($lat),
            'lng' => $this->coordinate($lng),
            'population' => $population > 0 ? $population : '',
        ];
    }

    protected function byName(array $row, float $limit): ?int
    {
        if (! is_numeric($row['lat']) || ! is_numeric($row['lng'])) {
            return null;
        }

        $best = null;
        $bestKm = $limit + 1e-9;

        foreach ($this->names[$row['country_code']][PlaceDataService::matchKey($row['name'])] ?? [] as $gid) {
            if (isset($this->claimed[$gid])) {
                continue;
            }

            $km = PlaceDataService::distanceKm((float) $row['lat'], (float) $row['lng'], $this->geo[$gid][3], $this->geo[$gid][4]);

            if ($km < $bestKm) {
                $best = $gid;
                $bestKm = $km;
            }
        }

        return $best;
    }

    protected function byAlias(array $row): ?int
    {
        if (! is_numeric($row['lat']) || ! is_numeric($row['lng'])) {
            return null;
        }

        $key = PlaceDataService::matchKey($row['name']);
        $near = $this->within($row['country_code'], (float) $row['lat'], (float) $row['lng'], self::RENAME_KM);
        asort($near);

        foreach (array_keys($near) as $gid) {
            if (isset($this->claimed[$gid]) || ! isset($this->alts[$gid])) {
                continue;
            }

            foreach (explode(',', $this->alts[$gid]) as $alias) {
                if ($alias !== '' && PlaceDataService::matchKey($alias) === $key) {
                    return $gid;
                }
            }
        }

        return null;
    }

    protected function nearest(string $country, float $lat, float $lng, float $km): ?int
    {
        $near = $this->within($country, $lat, $lng, $km);

        if ($near === []) {
            return null;
        }

        asort($near);

        return (int) array_key_first($near);
    }

    protected function within(string $country, float $lat, float $lng, float $km): array
    {
        if (! isset($this->grid[$country])) {
            return [];
        }

        $rows = (int) ceil($km / (self::CELL * 111.0));
        $cols = (int) min(720, ceil($km / (self::CELL * 111.0 * max(cos(deg2rad($lat)), 0.01))));
        $baseLat = (int) floor($lat / self::CELL);
        $baseLng = (int) floor($lng / self::CELL);
        $found = [];

        for ($y = $baseLat - $rows; $y <= $baseLat + $rows; $y++) {
            for ($x = $baseLng - $cols; $x <= $baseLng + $cols; $x++) {
                foreach ($this->grid[$country][$y.':'.$x] ?? [] as $gid) {
                    $distance = PlaceDataService::distanceKm($lat, $lng, $this->geo[$gid][3], $this->geo[$gid][4]);

                    if ($distance <= $km) {
                        $found[$gid] = $distance;
                    }
                }
            }
        }

        return $found;
    }

    protected function clean(string $line, ?string &$first): string
    {
        $line = rtrim($line, "\r\n");

        if ($first === null) {
            if (str_starts_with($line, "\xEF\xBB\xBF")) {
                $line = substr($line, 3);
            }

            if (trim($line) !== '') {
                $first = $line;
            }
        }

        return $line;
    }

    protected function explain(string $path, ?string $first, string $expected, string $url): string
    {
        $again = 'Download it again with: curl -o '.basename($url).' '.$url;

        if ($first === null) {
            return "{$path} is empty. {$again}";
        }

        if (str_starts_with(ltrim($first), '<')) {
            return "{$path} is a web page, not the GeoNames {$expected}. {$again}";
        }

        if (! str_contains($first, "\t")) {
            return "{$path} has no tabs between its fields, so it was probably copied from a browser or saved by an editor. {$again}";
        }

        return "{$path} does not look like GeoNames {$expected}. Its first line is: ".mb_substr($first, 0, 120);
    }

    protected function cell(float $lat, float $lng): string
    {
        return (int) floor($lat / self::CELL).':'.(int) floor($lng / self::CELL);
    }

    protected function coordinate(float $value): string
    {
        return rtrim(rtrim(sprintf('%.5f', $value), '0'), '.');
    }

    protected function dedupeKey(array $row): string
    {
        return Str::slug((string) $row['name']).'|'.$row['country_code'].'|'.sprintf('%.6f', (float) $row['lat']).'|'.sprintf('%.6f', (float) $row['lng']);
    }

    protected function open(string $path)
    {
        if (! is_file($path)) {
            throw new RuntimeException("Cannot find {$path}");
        }

        if (! str_ends_with(strtolower($path), '.zip')) {
            $handle = @fopen($path, 'rb');

            if ($handle === false) {
                throw new RuntimeException("Cannot read {$path}");
            }

            return $handle;
        }

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip extension is missing. Unzip the file and pass cities500.txt instead.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open {$path}");
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);

            if (str_ends_with(strtolower($entry), '.txt') && ! str_contains(strtolower($entry), 'readme')) {
                $stream = $zip->getStream($entry);

                if ($stream !== false) {
                    $this->zip = $zip;

                    return $stream;
                }
            }
        }

        throw new RuntimeException("No .txt file inside {$path}");
    }
}
