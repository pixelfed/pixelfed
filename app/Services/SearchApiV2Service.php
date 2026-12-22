<?php

namespace App\Services;

use App\Models\Hashtag;
use App\Models\Profile;
use App\Models\Status;
use App\Services\Federation\FederationPolicy;
use App\Services\Federation\GatedRemoteService;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Transformer\Api\AccountTransformer;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use League\Fractal;
use League\Fractal\Serializer\ArraySerializer;

class SearchApiV2Service
{
    private $query;

    public static $mastodonMode = false;

    public const int QUERY_MAX = 100;

    public const int LINK_MAX = 2048;

    public static function queryMax(mixed $query): int
    {
        return is_string($query) && preg_match('#^https?://#i', trim($query)) ? self::LINK_MAX : self::QUERY_MAX;
    }

    public static function query($query, $mastodonMode = false)
    {
        self::$mastodonMode = $mastodonMode;

        return self::federated((new self)->run($query));
    }

    public static function federated(mixed $results): mixed
    {
        if (! is_array($results)) {
            return $results;
        }

        $accounts = FederationPolicy::accountGate();
        $statuses = FederationPolicy::statusGate();

        foreach (['accounts' => $accounts, 'statuses' => $statuses] as $key => $gate) {
            if (isset($results[$key]) && is_iterable($results[$key])) {
                $results[$key] = collect($results[$key])
                    ->filter(fn ($item) => $gate($item) && ! SensitiveProfileService::has($key === 'accounts' ? data_get($item, 'id') : data_get($item, 'account.id')))
                    ->values()
                    ->all();
            }
        }

        return $results;
    }

    protected function run($query)
    {
        $this->query = $query;
        $q = urldecode($query->input('q'));

        if ($query->has('resolve') &&
            (Str::startsWith($q, 'https://') ||
              Str::substrCount($q, '@') >= 1)
        ) {
            return $this->resolveQuery();
        }

        if ($query->has('type')) {
            switch ($query->input('type')) {
                case 'accounts':
                    return [
                        'accounts' => $this->accounts(),
                        'hashtags' => [],
                        'statuses' => [],
                    ];
                case 'hashtags':
                    return [
                        'accounts' => [],
                        'hashtags' => $this->hashtags(),
                        'statuses' => [],
                    ];
                case 'statuses':
                    return [
                        'accounts' => [],
                        'hashtags' => [],
                        'statuses' => $this->statuses(),
                    ];
            }
        }

        if ($query->has('account_id')) {
            return [
                'accounts' => [],
                'hashtags' => [],
                'statuses' => $this->statusesById(),
            ];
        }

        return [
            'accounts' => $this->accounts(),
            'hashtags' => $this->hashtags(),
            'statuses' => $this->statuses(),
        ];
    }

    protected function accounts($initalQuery = false)
    {
        $mastodonMode = self::$mastodonMode;
        $user = request()->user();
        $limit = $this->query->input('limit') ?? 20;
        $offset = $this->query->input('offset') ?? 0;
        $rawQuery = $initalQuery ? $initalQuery : $this->query->input('q');
        $query = $rawQuery.'%';
        $webfingerQuery = $query;
        if (Str::substrCount($rawQuery, '@') == 1 && ! str_starts_with($rawQuery, '@')) {
            $query = '@'.$query;
        }
        if (! str_starts_with($webfingerQuery, '@')) {
            $webfingerQuery = '@'.$webfingerQuery;
        }
        $banned = FederationPolicy::bannedDomains();
        $domainBlocks = UserFilterService::domainBlocks($user->profile_id);
        if ($domainBlocks && count($domainBlocks)) {
            $banned = array_unique(
                array_values(
                    array_merge($banned, $domainBlocks)
                )
            );
        }
        $operator = db_is_pgsql() ? 'ilike' : 'like';
        $results = Profile::select('username', 'id', 'followers_count', 'domain')
            ->whereNull('status')
            ->where(fn ($w) => MemberRoleService::searchable($w, 'profiles.id', ltrim((string) $rawQuery, '@')))
            ->where(function ($q) use ($operator, $query, $webfingerQuery) {
                $q->where('username', $operator, $query)
                    ->orWhere('webfinger', $operator, $webfingerQuery);
            })
            ->orderByDesc('profiles.followers_count')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->filter(function ($profile) use ($banned) {
                return in_array($profile->domain, $banned) === false;
            })
            ->map(function ($res) use ($mastodonMode) {
                return $mastodonMode ?
                AccountService::getMastodon($res['id']) :
                AccountService::get($res['id']);
            })
            ->filter(function ($account) {
                return $account && isset($account['id']) && ! isset($account['moved'], $account['moved']['id']);
            })
            ->values();

        return $results;
    }

    protected function hashtags()
    {
        $mastodonMode = self::$mastodonMode;
        $q = $this->query->input('q');
        $limit = $this->query->input('limit') ?? 20;
        $offset = $this->query->input('offset') ?? 0;
        $query = Str::startsWith($q, '#') ? substr($q, 1) : $q;
        $query = $query.'%';

        if (db_is_pgsql()) {
            $baseQuery = Hashtag::query()
                ->where('name', 'ilike', $query)
                ->where('is_banned', false)
                ->where(function ($q) {
                    $q->where('can_search', true)
                        ->orWhereNull('can_search');
                })
                ->orderByDesc(DB::raw('COALESCE(cached_count, 0)'))
                ->offset($offset)
                ->limit($limit)
                ->get();

            return $baseQuery
                ->map(function ($tag) use ($mastodonMode) {
                    $res = [
                        'name' => $tag->name,
                        'url' => $tag->url(),
                    ];

                    if (! $mastodonMode) {
                        $res['history'] = [];
                        $res['count'] = $tag->cached_count ?? 0;
                    }

                    return $res;
                })
                ->values();
        }

        return Hashtag::where('name', 'like', $query)
            ->where('is_banned', false)
            ->where(function ($q) {
                $q->where('can_search', true)
                    ->orWhereNull('can_search');
            })
            ->orderBy(DB::raw('COALESCE(cached_count, 0)'), 'desc')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(function ($tag) use ($mastodonMode) {
                $res = [
                    'name' => $tag->name,
                    'url' => $tag->url(),
                ];

                if (! $mastodonMode) {
                    $res['history'] = [];
                    $res['count'] = $tag->cached_count ?? 0;
                }

                return $res;
            })
            ->values();
    }

    protected function statuses(): array
    {
        // Removed until we provide more relevent sorting/results
        return [];
    }

    protected function statusesById(): array
    {
        // Removed until we provide more relevent sorting/results
        return [];
    }

    protected function resolveQuery()
    {
        $default = [
            'accounts' => [],
            'hashtags' => [],
            'statuses' => [],
        ];
        $user = request()->user();
        $mastodonMode = self::$mastodonMode;
        $query = urldecode($this->query->input('q'));
        $limit = $this->query->input('limit') ?? 20;
        $offset = $this->query->input('offset') ?? 0;

        $banned = FederationPolicy::bannedDomains();
        $domainBlocks = UserFilterService::domainBlocks($user->profile_id);
        if ($domainBlocks && count($domainBlocks)) {
            $banned = array_unique(
                array_values(
                    array_merge($banned, $domainBlocks)
                )
            );
        }
        if (str_starts_with($query, '@') && ! Str::contains($query, '.')) {
            $default['accounts'] = $this->accounts(substr($query, 1));

            return $default;
        }
        if (Helpers::validateLocalUrl($query)) {
            if (Str::contains($query, '/p/') || Str::contains($query, 'i/web/post/')) {
                return $this->resolveLocalStatus();
            }
            if (Str::contains($query, 'i/web/profile/')) {
                return $this->resolveLocalProfileId();
            }

            return $this->resolveLocalProfile();
        }
        if (! Helpers::validateUrl($query) && ! str_contains($query, '@')) {
            return $default;
        }
        if (
            ! Str::startsWith($query, 'http') &&
            Str::substrCount($query, '@') == 1 &&
            str_contains($query, '@') &&
            ! str_starts_with($query, '@')
        ) {
            try {
                $res = WebfingerService::lookup('@'.$query, $mastodonMode);
            } catch (\Exception) {
                return $default;
            }
            if ($res && isset($res['id'], $res['url'])) {
                $domain = strtolower(parse_url($res['url'], PHP_URL_HOST));
                if (in_array($domain, $banned)) {
                    return $default;
                }
                if ($offset > 0) {
                    return $default;
                }
                $default['accounts'][] = $res;

                return $default;
            }

            return $default;
        }
        if (Str::substrCount($query, '@') == 2) {
            try {
                $res = WebfingerService::lookup($query, $mastodonMode);
            } catch (\Exception) {
                return $default;
            }
            if ($res && isset($res['id'])) {
                $domain = strtolower(parse_url($res['url'], PHP_URL_HOST));
                if (in_array($domain, $banned)) {
                    return $default;
                }
                if ($offset > 0) {
                    return $default;
                }
                $default['accounts'][] = $res;

                return $default;
            }

            return $default;
        }
        if ($sid = Status::whereUri($query)->first() ?? RemoteVideoService::findByWatchUrl($query)) {
            $s = $mastodonMode ? StatusService::getMastodon($sid->id, false) : StatusService::get($sid->id, false);
            if (! $s || isset($s['account']['moved'], $s['account']['moved']['id'])) {
                return $default;
            }
            if (in_array($s['visibility'], ['public', 'unlisted'])) {
                $default['statuses'][] = $s;

                return $default;
            }
        }
        try {
            $res = ActivityPubFetchService::get($query);

            if ($res) {
                $json = json_decode($res, true);

                $kind = is_array($json) && isset($json['@context'], $json['type']) ? self::resolvedKind($json) : null;

                if ($kind === null) {
                    return [
                        'accounts' => [],
                        'hashtags' => [],
                        'statuses' => [],
                    ];
                }

                switch ($kind) {
                    case GatedConversationService::OBJECT_TYPE:
                        $host = strtolower((string) parse_url((string) ($json['id'] ?? ''), PHP_URL_HOST));
                        $found = $host && ! in_array($host, $banned, true) ? GatedRemoteService::resolve($json, $query) : null;
                        $note = $found
                            ? ($mastodonMode ? StatusService::getMastodon($found->id, false) : StatusService::get($found->id, false))
                            : null;
                        if (! $note || ! in_array($note['visibility'] ?? null, ['public', 'unlisted'], true)) {
                            return $default;
                        }
                        $default['statuses'][] = $note;

                        return $default;

                    case 'Note':
                        $obj = Helpers::statusFetch($query);
                        if (! $obj || ! isset($obj['id'])) {
                            return $default;
                        }
                        $note = $mastodonMode ?
                            StatusService::getMastodon($obj['id'], false) :
                            StatusService::get($obj['id'], false);
                        if (! $note) {
                            return $default;
                        }
                        if (! isset($note['visibility']) || ! in_array($note['visibility'], ['public', 'unlisted'])) {
                            return $default;
                        }
                        $default['statuses'][] = $note;

                        return $default;

                    case 'Person':
                        $obj = Helpers::profileFetch($query);
                        if (! $obj) {
                            return $default;
                        }
                        if (in_array($obj['domain'], $banned)) {
                            return $default;
                        }
                        $default['accounts'][] = $mastodonMode ?
                            AccountService::getMastodon($obj['id'], true) :
                            AccountService::get($obj['id'], true);

                        return $default;

                    default:
                        return [
                            'accounts' => [],
                            'hashtags' => [],
                            'statuses' => [],
                        ];
                }
            }
        } catch (\Exception) {
            return [
                'accounts' => [],
                'hashtags' => [],
                'statuses' => [],
            ];
        }

        return $default;
    }

    public static function resolvedKind(array $json): ?string
    {
        $types = array_filter((array) ($json['type'] ?? []), 'is_string');

        if (($json['type'] ?? null) === GatedConversationService::OBJECT_TYPE) {
            return GatedConversationService::OBJECT_TYPE;
        }

        if (in_array('Note', $types, true) || RemoteVideoService::isVideoObject($json)) {
            return 'Note';
        }

        if (in_array('Person', $types, true) || RemoteVideoChannelService::looksLikeChannel($json)) {
            return 'Person';
        }

        return null;
    }

    /**
     * @return mixed[][]
     */
    protected function resolveLocalStatus(): array
    {
        $query = urldecode($this->query->input('q'));
        $query = last(explode('/', parse_url($query, PHP_URL_PATH)));
        $status = StatusService::getMastodon($query, false);
        if (! $status || ! in_array($status['visibility'], ['public', 'unlisted'])) {
            return [
                'accounts' => [],
                'hashtags' => [],
                'statuses' => [],
            ];
        }

        $res = [
            'accounts' => [],
            'hashtags' => [],
            'statuses' => [$status],
        ];

        return $res;
    }

    protected function resolveLocalProfile(): array
    {
        $query = urldecode($this->query->input('q'));
        $query = last(explode('/', parse_url($query, PHP_URL_PATH)));
        $profile = Profile::whereNull('status')
            ->whereNull('domain')
            ->whereUsername($query)
            ->first();

        if (! $profile || $profile->moved_to_profile_id) {
            return [
                'accounts' => [],
                'hashtags' => [],
                'statuses' => [],
            ];
        }

        $fractal = new Fractal\Manager;
        $fractal->setSerializer(new ArraySerializer);
        $resource = new Fractal\Resource\Item($profile, new AccountTransformer);

        return [
            'accounts' => [$fractal->createData($resource)->toArray()],
            'hashtags' => [],
            'statuses' => [],
        ];
    }

    protected function resolveLocalProfileId(): array
    {
        $query = urldecode($this->query->input('q'));
        $query = last(explode('/', parse_url($query, PHP_URL_PATH)));
        $profile = Profile::whereNull('status')
            ->find($query);

        if (! $profile) {
            return [
                'accounts' => [],
                'hashtags' => [],
                'statuses' => [],
            ];
        }

        $fractal = new Fractal\Manager;
        $fractal->setSerializer(new ArraySerializer);
        $resource = new Fractal\Resource\Item($profile, new AccountTransformer);

        return [
            'accounts' => [$fractal->createData($resource)->toArray()],
            'hashtags' => [],
            'statuses' => [],
        ];
    }
}
