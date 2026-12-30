<?php

namespace App\Console\Commands\Admin;

use App\Services\PlaceDataService;
use App\Support\MemoryLimit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ImportCities extends Command
{
    protected $signature = 'import:cities
        {chunk=1000}
        {--dataset= : places.tsv, or a legacy cities.json, to import. Defaults to storage/app/places.tsv, then storage/app/cities.json}
        {--regions= : places-admin1.tsv to import. Defaults to storage/app/places-admin1.tsv}
        {--force : Import even when existing place IDs do not line up with the dataset}';

    protected $description = 'Import the bundled places dataset into the database';

    const CHECKSUM = 'e203c0247538788b2a91166c7cf4b95f58291d998f514e9306d315aa72b09e48bfd3ddf310bf737afc4eefadca9083b8ff796c67796c6bd8e882a3d268bd16af';

    const SAMPLE_EVERY = 2500;

    const MISMATCH_LIMIT = 0.1;

    public function handle(): int
    {
        MemoryLimit::raise('512M');

        $chunk = max(1, (int) $this->argument('chunk'));
        $option = (string) ($this->option('dataset') ?? '');
        $dataset = $option !== '' ? $option : (is_file(PlaceDataService::datasetPath()) ? PlaceDataService::datasetPath() : PlaceDataService::legacyPath());

        if (! is_file($dataset)) {
            $this->error("Missing {$dataset}");

            return self::FAILURE;
        }

        try {
            $regions = $this->importRegions();
            $rows = str_ends_with($dataset, '.json')
                ? $this->legacyRows($dataset, $option === '')
                : $this->datasetRows($dataset, $regions);

            if (! $this->option('force') && ! $this->linesUp($rows())) {
                return self::FAILURE;
            }

            $count = $this->write($rows(), $chunk);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->updateRegionCenters();

        $this->line('');
        $this->info('Imported '.number_format($count).' places and '.number_format(count($regions)).' states and provinces.');

        return self::SUCCESS;
    }

    protected function importRegions(): array
    {
        $path = (string) ($this->option('regions') ?: PlaceDataService::regionsPath());

        if (! is_file($path)) {
            return [];
        }

        $regions = PlaceDataService::regions($path);
        $rows = [];

        foreach ($regions as $key => $name) {
            [$country, $code] = explode('.', $key, 2);
            $rows[] = ['country_code' => $country, 'code' => $code, 'name' => $name];
        }

        foreach (array_chunk($rows, 500) as $batch) {
            DB::table('place_regions')->upsert($batch, ['country_code', 'code'], ['name']);
        }

        return $regions;
    }

    protected function datasetRows(string $path, array $regions): callable
    {
        return function () use ($path, $regions) {
            foreach (PlaceDataService::readTsv($path, PlaceDataService::DATASET_COLUMNS) as $row) {
                $id = (int) $row['id'];

                if ($id < 1 || $id > PlaceDataService::OFFICIAL_MAX_ID || $row['name'] === '') {
                    continue;
                }

                $country = strtoupper($row['country_code']);
                $admin1 = $row['admin1_code'] !== '' ? $row['admin1_code'] : null;

                yield [
                    'id' => $id,
                    'geonames_id' => $row['geonames_id'] !== '' ? (int) $row['geonames_id'] : null,
                    'name' => $row['name'],
                    'country_code' => $country,
                    'admin1_code' => $admin1,
                    'state' => $admin1 !== null ? ($regions[$country.'.'.$admin1] ?? null) : null,
                    'lat' => is_numeric($row['lat']) ? $row['lat'] : null,
                    'long' => is_numeric($row['lng']) ? $row['lng'] : null,
                    'population' => ctype_digit($row['population']) ? (int) $row['population'] : null,
                ];
            }
        };
    }

    protected function legacyRows(string $path, bool $verify): callable
    {
        if ($verify && hash_file('sha512', $path) !== self::CHECKSUM) {
            throw new RuntimeException('Invalid or corrupt storage/app/cities.json data. Run: git checkout storage/app/cities.json');
        }

        $cities = json_decode((string) file_get_contents($path), true);

        if (! is_array($cities)) {
            throw new RuntimeException("Cannot read {$path}");
        }

        return function () use ($cities) {
            foreach (array_values($cities) as $index => $city) {
                yield [
                    'id' => $index + 1,
                    'geonames_id' => null,
                    'name' => (string) $city['name'],
                    'country_code' => strtoupper((string) $city['country']),
                    'admin1_code' => null,
                    'state' => null,
                    'lat' => $city['lat'] ?? null,
                    'long' => $city['lng'] ?? null,
                    'population' => null,
                ];
            }
        };
    }

    protected function linesUp(iterable $rows): bool
    {
        $sample = [];

        foreach ($rows as $row) {
            if ($row['id'] % self::SAMPLE_EVERY === 1) {
                $sample[$row['id']] = $row;
            }
        }

        if ($sample === []) {
            return true;
        }

        $existing = DB::table('places')
            ->whereIn('id', array_keys($sample))
            ->get(['id', 'name', 'country']);

        if ($existing->isEmpty()) {
            return true;
        }

        $mismatched = $existing->filter(function ($place) use ($sample) {
            $row = $sample[(int) $place->id];

            return PlaceDataService::matchKey((string) $place->name) !== PlaceDataService::matchKey($row['name'])
                || (string) $place->country !== PlaceDataService::countryName($row['country_code']);
        });

        if ($mismatched->count() / $existing->count() <= self::MISMATCH_LIMIT) {
            return true;
        }

        $first = $mismatched->first();
        $this->error("Existing place IDs do not line up with this dataset ({$mismatched->count()} of {$existing->count()} checked differ).");
        $this->line("For example place {$first->id} is {$first->name}, {$first->country} here but {$sample[(int) $first->id]['name']} in the dataset.");
        $this->line('Run again with --force to overwrite them anyway.');

        return false;
    }

    protected function write(iterable $rows, int $chunk): int
    {
        $now = now();
        $buffer = [];
        $count = 0;
        $bar = $this->output->createProgressBar();
        $bar->start();

        foreach ($rows as $row) {
            $buffer[] = $row + [
                'slug' => Str::slug($row['name']),
                'search_name' => PlaceDataService::searchName($row['name']),
                'country' => PlaceDataService::countryName($row['country_code']),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($buffer) >= $chunk) {
                $count += $this->flush($buffer);
                $bar->advance(count($buffer));
                $buffer = [];
            }
        }

        $count += $this->flush($buffer);
        $bar->advance(count($buffer));
        $bar->finish();

        return $count;
    }

    protected function flush(array $buffer): int
    {
        if ($buffer === []) {
            return 0;
        }

        DB::table('places')->upsert($buffer, ['id'], [
            'geonames_id',
            'name',
            'slug',
            'search_name',
            'country',
            'country_code',
            'admin1_code',
            'state',
            'lat',
            'long',
            'population',
            'updated_at',
        ]);

        return count($buffer);
    }

    protected function updateRegionCenters(): void
    {
        $long = DB::getQueryGrammar()->wrap('long');

        DB::table('places')
            ->where('id', '<=', PlaceDataService::OFFICIAL_MAX_ID)
            ->whereNotNull('country_code')
            ->whereNotNull('admin1_code')
            ->whereNotNull('lat')
            ->whereNotNull('long')
            ->groupBy('country_code', 'admin1_code')
            ->selectRaw("country_code, admin1_code, avg(lat) as center_lat, avg({$long}) as center_lng")
            ->get()
            ->each(function ($center) {
                DB::table('place_regions')
                    ->where('country_code', $center->country_code)
                    ->where('code', $center->admin1_code)
                    ->update(['lat' => round((float) $center->center_lat, 6), 'lng' => round((float) $center->center_lng, 6)]);
            });
    }
}
