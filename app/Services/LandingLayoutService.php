<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class LandingLayoutService
{
    public const DEFAULT_LAYOUT = 'gallery';

    public const GRID_SIZES = [6, 9, 12];

    public const DEFAULT_GRID = 9;

    public const OPEN_ON = ['popular', 'featured'];

    public const WHO = ['rotate', 'first'];

    /**
     * @var array<string, array<int, string>>
     */
    public const SECTIONS = [
        'gallery' => ['popular', 'creators', 'about', 'guidelines'],
        'server' => ['banner', 'details', 'run_by', 'popular', 'creators', 'guidelines'],
        'feed' => ['popular', 'featured', 'server', 'creators', 'guidelines'],
        'spotlight' => ['spotlight', 'popular', 'why', 'creators', 'join'],
    ];

    /**
     * @var array<string, array<string, int>>
     */
    public const COPY = [
        'gallery' => [
            'headline' => 80,
            'tagline' => 300,
            'popular_title' => 80,
            'creators_title' => 60,
            'about_title' => 60,
            'guidelines_title' => 60,
        ],
        'server' => [
            'headline' => 80,
            'tagline' => 300,
            'popular_title' => 60,
            'creators_title' => 60,
            'guidelines_title' => 60,
        ],
        'feed' => [
            'headline' => 80,
            'tagline' => 300,
            'creators_title' => 60,
            'guidelines_title' => 60,
        ],
        'spotlight' => [
            'headline' => 120,
            'tagline' => 300,
            'popular_title' => 60,
            'why_1_title' => 60,
            'why_1_text' => 200,
            'why_2_title' => 60,
            'why_2_text' => 200,
            'why_3_title' => 60,
            'why_3_text' => 200,
            'creators_title' => 60,
            'join_title' => 80,
        ],
    ];

    public static function layout(): string
    {
        $value = config_cache('instance.landing.layout');

        return is_string($value) && isset(self::SECTIONS[$value]) ? $value : self::DEFAULT_LAYOUT;
    }

    /**
     * @return array<string, array{sections: array<string, bool>, options: array<string, mixed>, copy: array<string, string>}>
     */
    public static function layouts(): array
    {
        $stored = json_decode((string) config_cache('instance.landing.layouts'), true);

        return self::normalize(is_array($stored) ? $stored : []);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, array{sections: array<string, bool>, options: array<string, mixed>, copy: array<string, string>}>
     */
    public static function merge(array $input): array
    {
        return self::normalize(array_replace_recursive(self::layouts(), $input));
    }

    /**
     * @param  array<mixed>  $input
     * @return array<string, array{sections: array<string, bool>, options: array<string, mixed>, copy: array<string, string>}>
     */
    public static function normalize(array $input): array
    {
        $out = [];

        foreach (self::SECTIONS as $layout => $keys) {
            $raw = is_array($input[$layout] ?? null) ? $input[$layout] : [];
            $rawSections = is_array($raw['sections'] ?? null) ? $raw['sections'] : [];
            $rawCopy = is_array($raw['copy'] ?? null) ? $raw['copy'] : [];
            $sections = [];
            $copy = [];

            foreach ($keys as $key) {
                $sections[$key] = is_bool($rawSections[$key] ?? null) ? $rawSections[$key] : self::sectionDefault($layout, $key);
            }

            foreach (self::COPY[$layout] as $key => $max) {
                $copy[$key] = self::text($rawCopy[$key] ?? null, $max);
            }

            $out[$layout] = [
                'sections' => $sections,
                'options' => self::options($layout, is_array($raw['options'] ?? null) ? $raw['options'] : []),
                'copy' => $copy,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $layouts
     */
    public static function encode(array $layouts): string
    {
        return (string) json_encode($layouts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(string $prefix): array
    {
        $rules = [$prefix => 'sometimes|array'];

        foreach (self::SECTIONS as $layout => $keys) {
            $rules[$prefix.'.'.$layout] = 'sometimes|array';

            foreach ($keys as $key) {
                $rules[$prefix.'.'.$layout.'.sections.'.$key] = 'sometimes|boolean';
            }

            foreach (self::COPY[$layout] as $key => $max) {
                $rules[$prefix.'.'.$layout.'.copy.'.$key] = 'sometimes|nullable|string|max:'.$max;
            }
        }

        $rules[$prefix.'.server.options.run_by'] = 'sometimes|nullable|string|regex:/^\d{1,20}$/';
        $rules[$prefix.'.server.options.grid'] = 'sometimes|integer|in:'.implode(',', self::GRID_SIZES);
        $rules[$prefix.'.feed.options.open_on'] = 'sometimes|string|in:'.implode(',', self::OPEN_ON);
        $rules[$prefix.'.spotlight.options.who'] = 'sometimes|string|in:'.implode(',', self::WHO);

        return $rules;
    }

    /**
     * @return array<int, string>
     */
    public static function adminIds(): array
    {
        $ids = Cache::remember('pf:landing:admins:v1', 600, function () {
            return User::query()
                ->where('is_admin', true)
                ->whereNull('status')
                ->whereNotNull('profile_id')
                ->orderBy('id')
                ->limit(100)
                ->pluck('profile_id')
                ->map(fn ($id) => (string) $id)
                ->all();
        });

        return is_array($ids) ? $ids : [];
    }

    public static function runById(mixed $id): ?string
    {
        $admins = self::adminIds();

        if (is_string($id) && in_array($id, $admins, true)) {
            return $id;
        }

        return $admins[0] ?? null;
    }

    protected static function sectionDefault(string $layout, string $key): bool
    {
        if ($layout === 'gallery' && $key === 'popular') {
            return (bool) config_cache('instance.landing.show_explore');
        }

        return true;
    }

    /**
     * @param  array<mixed>  $raw
     * @return array<string, mixed>
     */
    protected static function options(string $layout, array $raw): array
    {
        return match ($layout) {
            'server' => [
                'run_by' => is_string($raw['run_by'] ?? null) && preg_match('/^\d{1,20}$/', $raw['run_by']) ? $raw['run_by'] : null,
                'grid' => in_array($raw['grid'] ?? null, self::GRID_SIZES, true) ? $raw['grid'] : self::DEFAULT_GRID,
            ],
            'feed' => [
                'open_on' => in_array($raw['open_on'] ?? null, self::OPEN_ON, true) ? $raw['open_on'] : self::OPEN_ON[0],
            ],
            'spotlight' => [
                'who' => in_array($raw['who'] ?? null, self::WHO, true) ? $raw['who'] : self::WHO[0],
            ],
            default => [],
        };
    }

    protected static function text(mixed $value, int $max): string
    {
        if (! is_string($value)) {
            return '';
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));

        return mb_substr($clean, 0, $max);
    }
}
