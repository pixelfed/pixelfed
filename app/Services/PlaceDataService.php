<?php

namespace App\Services;

use Generator;
use Illuminate\Support\Str;
use League\ISO3166\ISO3166;
use RuntimeException;
use Throwable;

class PlaceDataService
{
    public const OFFICIAL_MAX_ID = 999999;

    public const DATASET_COLUMNS = ['id', 'geonames_id', 'name', 'country_code', 'admin1_code', 'lat', 'lng', 'population'];

    public const REGION_COLUMNS = ['country_code', 'code', 'name'];

    public const COUNTRY_OVERRIDES = [
        'AE' => 'UAE',
        'BA' => 'Bosnia-Herzegovina',
        'BO' => 'Bolivia',
        'CD' => 'Democratic Republic of Congo',
        'CG' => 'Republic of Congo',
        'FM' => 'Micronesia',
        'GB' => 'United Kingdom',
        'IR' => 'Iran',
        'KP' => 'DRPK',
        'KR' => 'South Korea',
        'LA' => 'Laos',
        'MD' => 'Moldova',
        'PS' => 'Palestine',
        'RU' => 'Russia',
        'SH' => 'Saint Helena',
        'SY' => 'Syria',
        'TW' => 'Taiwan',
        'TZ' => 'Tanzania',
        'US' => 'USA',
        'VE' => 'Venezuela',
        'XK' => 'Kosovo',
    ];

    public const REGION_ABBREVIATIONS = [
        'CA' => [
            'AB' => '01',
            'BC' => '02',
            'MB' => '03',
            'NB' => '04',
            'NL' => '05',
            'NS' => '07',
            'ON' => '08',
            'PE' => '09',
            'QC' => '10',
            'SK' => '11',
            'YT' => '12',
            'NT' => '13',
            'NU' => '14',
        ],
    ];

    protected static array $countries = [];

    public static function datasetPath(): string
    {
        return storage_path('app/places.tsv');
    }

    public static function regionsPath(): string
    {
        return storage_path('app/places-admin1.tsv');
    }

    public static function legacyPath(): string
    {
        return storage_path('app/cities.json');
    }

    public static function countryName(string $code): string
    {
        $code = strtoupper(trim($code));

        if (isset(self::$countries[$code])) {
            return self::$countries[$code];
        }

        if (isset(self::COUNTRY_OVERRIDES[$code])) {
            return self::$countries[$code] = self::COUNTRY_OVERRIDES[$code];
        }

        try {
            $name = (new ISO3166)->alpha2($code)['name'] ?? $code;
        } catch (Throwable) {
            $name = $code;
        }

        return self::$countries[$code] = $name;
    }

    public static function matchKey(string $name): string
    {
        $ascii = strtolower(Str::ascii($name));
        $key = preg_replace('/[^a-z0-9]+/', '', $ascii) ?? '';

        return $key !== '' ? $key : mb_strtolower(trim($name));
    }

    public static function searchName(string $name): string
    {
        $ascii = strtolower(Str::ascii($name));
        $clean = trim(preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? '');

        return mb_substr($clean !== '' ? $clean : mb_strtolower(trim($name)), 0, 191);
    }

    public static function regionCodes(string $abbreviation): array
    {
        $code = strtoupper(trim($abbreviation));

        if (! preg_match('/^[A-Z]{2}$/', $code)) {
            return [];
        }

        $matches = [['US', $code]];

        foreach (self::REGION_ABBREVIATIONS as $country => $codes) {
            if (isset($codes[$code])) {
                $matches[] = [$country, $codes[$code]];
            }
        }

        return $matches;
    }

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371.0 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public static function readTsv(string $path, array $columns): Generator
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Cannot read {$path}");
        }

        try {
            $header = fgets($handle);

            if ($header === false || explode("\t", rtrim($header, "\r\n")) !== $columns) {
                throw new RuntimeException("Unexpected header in {$path}");
            }

            while (($line = fgets($handle)) !== false) {
                $line = rtrim($line, "\r\n");

                if ($line === '') {
                    continue;
                }

                $cells = explode("\t", $line);

                if (count($cells) !== count($columns)) {
                    throw new RuntimeException("Malformed row in {$path}: {$line}");
                }

                yield array_combine($columns, $cells);
            }
        } finally {
            fclose($handle);
        }
    }

    public static function writeTsv(string $path, array $columns, iterable $rows): int
    {
        $tmp = $path.'.tmp';
        $handle = @fopen($tmp, 'wb');

        if ($handle === false) {
            throw new RuntimeException("Cannot write {$tmp}");
        }

        $count = 0;

        try {
            fwrite($handle, implode("\t", $columns)."\n");

            foreach ($rows as $row) {
                $cells = [];

                foreach ($columns as $column) {
                    $cells[] = str_replace(["\t", "\r", "\n"], ' ', (string) ($row[$column] ?? ''));
                }

                fwrite($handle, implode("\t", $cells)."\n");
                $count++;
            }
        } finally {
            fclose($handle);
        }

        if (! @rename($tmp, $path)) {
            throw new RuntimeException("Cannot move {$tmp} to {$path}");
        }

        return $count;
    }

    public static function regions(?string $path = null): array
    {
        $path ??= self::regionsPath();

        if (! is_file($path)) {
            return [];
        }

        $regions = [];

        foreach (self::readTsv($path, self::REGION_COLUMNS) as $row) {
            $regions[$row['country_code'].'.'.$row['code']] = $row['name'];
        }

        return $regions;
    }
}
