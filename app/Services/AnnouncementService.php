<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AnnouncementResponse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;

class AnnouncementService
{
    public const array ACTIONS = ['dismiss', 'discover.show', 'discover.hide', 'link'];

    public const int MAX_BUTTONS = 2;

    public const string VERSION_KEY = 'pf:announcements:version';

    public const string BODY_TAGS = '<p><br><strong><em><a><ul><ol><li><code>';

    public static function enabled(): bool
    {
        return (bool) config('announcements.enabled', true);
    }

    public static function sync(?string $file = null): array
    {
        $result = ['created' => 0, 'updated' => 0, 'retired' => 0, 'errors' => []];
        $file ??= (string) config('announcements.file');

        if (! Schema::hasTable('announcements')) {
            $result['errors']['table'] = 'The announcements table does not exist yet.';

            return $result;
        }

        if (! is_file($file) || ! is_readable($file)) {
            $result['errors']['file'] = "Cannot read {$file}.";

            return $result;
        }

        $data = json_decode((string) file_get_contents($file), true);

        if (! is_array($data) || ! isset($data['announcements']) || ! is_array($data['announcements']) || ! array_is_list($data['announcements'])) {
            $result['errors']['file'] = 'The file must hold an "announcements" list.';

            return $result;
        }

        $keys = [];

        foreach ($data['announcements'] as $index => $entry) {
            $label = is_array($entry) && is_string($entry['key'] ?? null) ? $entry['key'] : "announcements.{$index}";

            if (is_array($entry) && is_string($entry['key'] ?? null)) {
                if (in_array($entry['key'], $keys, true)) {
                    $result['errors'][$label] = 'This key is used more than once.';

                    continue;
                }
                $keys[] = $entry['key'];
            }

            $error = is_array($entry) ? self::invalid($entry) : 'Each announcement must be an object.';

            if ($error !== null) {
                $result['errors'][$label] = $error;

                continue;
            }

            $announcement = Announcement::query()->updateOrCreate(['key' => $entry['key']], self::attributes($entry));

            if ($announcement->wasRecentlyCreated) {
                $result['created']++;
            } elseif ($announcement->wasChanged()) {
                $result['updated']++;
            }
        }

        $result['retired'] = Announcement::query()
            ->where('active', true)
            ->when($keys !== [], fn (Builder $query) => $query->whereNotIn('key', $keys))
            ->update(['active' => false]);

        if ($result['created'] || $result['updated'] || $result['retired']) {
            Cache::forever(self::VERSION_KEY, Str::random(12));
        }

        return $result;
    }

    public static function next(User $user): ?Announcement
    {
        if (! self::enabled() || $user->status) {
            return null;
        }

        $id = Cache::remember(self::cacheKey($user), 3600, fn () => (int) (self::eligible($user)->orderBy('id')->value('id') ?? 0));

        return $id ? Announcement::query()->find($id) : null;
    }

    public static function respond(User $user, Announcement $announcement, int $index): ?array
    {
        $button = $announcement->buttons[$index] ?? null;

        if (! is_array($button) || ! self::enabled() || ! self::eligible($user)->whereKey($announcement->id)->exists()) {
            return null;
        }

        try {
            AnnouncementResponse::query()->create([
                'announcement_id' => $announcement->id,
                'user_id' => $user->id,
                'action' => $button['action'],
            ]);
        } catch (QueryException) {
            return null;
        }

        if ($button['action'] === 'discover.show' || $button['action'] === 'discover.hide') {
            DiscoverFeedService::update((int) $user->profile_id, ['in_navigation' => $button['action'] === 'discover.show']);
        }

        Cache::forget(self::cacheKey($user));

        return [
            'action' => $button['action'],
            'url' => $button['action'] === 'link' ? ($button['url'] ?? null) : null,
            'discover_in_nav' => DiscoverFeedService::inNavigation((int) $user->profile_id),
        ];
    }

    public static function present(Announcement $announcement): array
    {
        $buttons = array_values($announcement->buttons ?? []);

        return [
            'id' => (string) $announcement->id,
            'key' => $announcement->key,
            'title' => $announcement->title,
            'body' => self::renderBody($announcement->body),
            'image' => $announcement->image ? [
                'url' => self::mediaUrl($announcement->image),
                'dark_url' => $announcement->image_dark ? self::mediaUrl($announcement->image_dark) : null,
                'alt' => (string) ($announcement->image_alt ?? ''),
            ] : null,
            'buttons' => array_map(fn (array $button, int $index) => [
                'label' => $button['label'],
                'action' => $button['action'],
                'url' => $button['action'] === 'link' ? ($button['url'] ?? null) : null,
                'style' => $index === 0 ? 'primary' : 'plain',
            ], $buttons, array_keys($buttons)),
        ];
    }

    public static function renderBody(string $body): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        $html = Str::markdown($body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 5,
            'external_link' => [
                'internal_hosts' => array_filter([$host]),
                'open_in_new_window' => true,
                'nofollow' => '',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ], [new ExternalLinkExtension]);

        return trim(strip_tags($html, self::BODY_TAGS));
    }

    public static function mediaUrl(string $file): string
    {
        return asset(trim((string) config('announcements.media'), '/').'/'.$file);
    }

    private static function eligible(User $user): Builder
    {
        $now = Carbon::now();

        return Announcement::query()
            ->where('active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->when($user->created_at, fn (Builder $query) => $query->where(
                fn (Builder $inner) => $inner->whereNull('accounts_created_before')->orWhere('accounts_created_before', '>', $user->created_at)
            ))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('announcement_responses')
                ->whereColumn('announcement_responses.announcement_id', 'announcements.id')
                ->where('announcement_responses.user_id', $user->id));
    }

    private static function cacheKey(User $user): string
    {
        return 'pf:announcements:'.Cache::get(self::VERSION_KEY, '0').':next:'.$user->id;
    }

    private static function attributes(array $entry): array
    {
        return [
            'title' => $entry['title'],
            'body' => $entry['body'],
            'image' => $entry['image'] ?? null,
            'image_dark' => $entry['image_dark'] ?? null,
            'image_alt' => $entry['image_alt'] ?? null,
            'buttons' => array_map(fn (array $button) => array_filter([
                'label' => $button['label'],
                'action' => $button['action'],
                'url' => $button['action'] === 'link' ? $button['url'] : null,
            ], fn ($value) => $value !== null), array_values($entry['buttons'])),
            'accounts_created_before' => self::date($entry['accounts_created_before'] ?? null),
            'starts_at' => self::date($entry['starts_at'] ?? null),
            'ends_at' => self::date($entry['ends_at'] ?? null),
            'active' => true,
        ];
    }

    private static function date(?string $value): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value)->utc();
    }

    private static function invalid(array $entry): ?string
    {
        $image = ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*\.(png|jpe?g|webp|avif|gif)$/'];

        $validator = Validator::make($entry, [
            'key' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9][a-z0-9._-]*$/'],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'image' => [...$image, 'required_with:image_dark'],
            'image_dark' => $image,
            'image_alt' => ['nullable', 'string', 'max:500', 'required_with:image'],
            'accounts_created_before' => ['nullable', 'date'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'buttons' => ['required', 'array', 'min:1', 'max:'.self::MAX_BUTTONS],
            'buttons.*' => ['array'],
            'buttons.*.label' => ['required', 'string', 'max:40'],
            'buttons.*.action' => ['required', 'string', 'in:'.implode(',', self::ACTIONS)],
            'buttons.*.url' => ['nullable', 'string', 'max:500', 'required_if:buttons.*.action,link'],
        ]);

        if ($validator->fails()) {
            return $validator->errors()->first();
        }

        if (! array_is_list($entry['buttons'])) {
            return 'The buttons field must be a list.';
        }

        foreach (['image', 'image_dark'] as $field) {
            if (! empty($entry[$field]) && ! is_file(public_path(trim((string) config('announcements.media'), '/').'/'.$entry[$field]))) {
                return "The {$field} file {$entry[$field]} is missing from public/".trim((string) config('announcements.media'), '/').'.';
            }
        }

        foreach ($entry['buttons'] as $button) {
            if ($button['action'] === 'link' && ! self::safeUrl((string) $button['url'])) {
                return 'A link button needs a path starting with / or an https:// address.';
            }
        }

        return null;
    }

    private static function safeUrl(string $url): bool
    {
        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//') && ! str_contains($url, '\\');
        }

        return str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
