<?php

namespace App\Services;

use App\Jobs\QuotePipeline\DeliverQuoteActivityPipeline;
use App\Jobs\QuotePipeline\ResolveQuotePipeline;
use App\Jobs\StatusPipeline\StatusLocalUpdateActivityPubDeliverPipeline;
use App\Models\Profile;
use App\Models\QuoteAuthorization;
use App\Models\QuotePost;
use App\Models\Status;
use App\Services\Federation\GatedInteractionService;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Transformer\ActivityPub\Verb\Note;
use App\Util\ActivityPub\Helpers;
use Illuminate\Support\Facades\Cache;

class QuotePostService
{
    public const FEED_TYPES = ['photo', 'photo:album', 'video', 'video:album', 'photo:video:album'];

    public const STATE_DELETED = 'deleted';

    public const STATE_UNAUTHORIZED = 'unauthorized';

    public const STATE_LOADING = 'loading';

    public const STATE_BLOCKED_ACCOUNT = 'blocked_account';

    public const STATE_BLOCKED_DOMAIN = 'blocked_domain';

    public const STATE_MUTED_ACCOUNT = 'muted_account';

    public const AUTOMATIC = 'automatic';

    public const MANUAL = 'manual';

    public const DENIED = 'denied';

    public const REASON_OFF = 'off';

    public const REASON_FOLLOWERS = 'followers';

    public const REASON_FOLLOWING = 'following';

    public const REASON_UNSUPPORTED = 'unsupported';

    public const REASON_BLOCKED = 'blocked';

    public const REASON_AUDIENCE = 'audience';

    public const REASON_SIGNED_OUT = 'signed_out';

    private const array PUBLIC_URIS = ['https://www.w3.org/ns/activitystreams#Public', 'as:Public', 'Public'];

    private const string CACHE_KEY = 'pf:services:quote-posts:';

    private const string COUNT_KEY = 'pf:services:quote-posts:count:';

    private const int CACHE_TTL = 86400;

    private const int COUNT_TTL = 3600;

    /**
     * @var array<string, mixed>
     */
    public const NOTE_CONTEXT_TERMS = [
        'quote' => [
            '@id' => 'https://w3id.org/fep/044f#quote',
            '@type' => '@id',
        ],
        'quoteAuthorization' => [
            '@id' => 'https://w3id.org/fep/044f#quoteAuthorization',
            '@type' => '@id',
        ],
        'quoteUri' => 'http://fedibird.com/ns#quoteUri',
        '_misskey_quote' => 'https://misskey-hub.net/ns#_misskey_quote',
    ];

    /**
     * @return array{id: int, status_id: int, profile_id: int, quoted_status_id: int|null, quoted_profile_id: int|null, quoted_url: string, state: string, approval_url: string|null}|null
     */
    public static function get(int|string|null $statusId): ?array
    {
        $statusId = (int) $statusId;

        if ($statusId <= 0) {
            return null;
        }

        $row = Cache::remember(self::CACHE_KEY.$statusId, self::CACHE_TTL, function () use ($statusId) {
            $quote = QuotePost::query()->where('status_id', $statusId)->first();

            return $quote ? self::row($quote) : [];
        });

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * @return array{id: int, status_id: int, profile_id: int, quoted_status_id: int|null, quoted_profile_id: int|null, quoted_url: string, state: string, approval_url: string|null}
     */
    public static function row(QuotePost $quote): array
    {
        return [
            'id' => (int) $quote->id,
            'status_id' => (int) $quote->status_id,
            'profile_id' => (int) $quote->profile_id,
            'quoted_status_id' => $quote->quoted_status_id ? (int) $quote->quoted_status_id : null,
            'quoted_profile_id' => $quote->quoted_profile_id ? (int) $quote->quoted_profile_id : null,
            'quoted_url' => (string) $quote->quoted_url,
            'state' => (string) $quote->state,
            'approval_url' => $quote->approval_url,
        ];
    }

    public static function forget(int|string $statusId): void
    {
        Cache::forget(self::CACHE_KEY.(int) $statusId);
    }

    public static function forgetCount(int|string|null $statusId): void
    {
        if ($statusId) {
            Cache::forget(self::COUNT_KEY.(int) $statusId);
        }
    }

    public static function isQuote(int|string|null $statusId): bool
    {
        return self::get($statusId) !== null;
    }

    /**
     * @param  array<string, mixed>|null  $status
     */
    public static function wordsOnly(?array $status): bool
    {
        if (! is_array($status) || ! isset($status['id'])) {
            return false;
        }

        return empty($status['media_attachments']) && self::isQuote($status['id']);
    }

    /**
     * @param  array<string, mixed>|null  $status
     */
    public static function hiddenFromV1(?array $status): bool
    {
        if (! is_array($status)) {
            return false;
        }

        $reblog = isset($status['reblog']) && is_array($status['reblog']) ? $status['reblog'] : null;

        return self::wordsOnly($status) || self::wordsOnly($reblog) || RemoteVideoService::hiddenFromV1($status);
    }

    public static function isFeedable(Status $status): bool
    {
        return in_array($status->type, self::FEED_TYPES, true) || self::isQuote($status->id);
    }

    public static function isFeedableType(mixed $type, int|string $statusId): bool
    {
        return in_array($type, self::FEED_TYPES, true) || self::isQuote($statusId);
    }

    /**
     * @template TQuery of \Illuminate\Database\Eloquent\Builder<Status>
     *
     * @param  TQuery  $query
     * @param  list<string>  $types
     * @return TQuery
     */
    public static function typeOrQuote($query, array $types)
    {
        return $query->where(function ($inner) use ($types) {
            $inner->whereIn('type', $types)->orWhereIn('id', QuotePost::query()->select('status_id'));
        });
    }

    public static function quotesCount(int|string $statusId): int
    {
        return (int) Cache::remember(self::COUNT_KEY.(int) $statusId, self::COUNT_TTL, function () use ($statusId) {
            return QuotePost::query()
                ->where('quoted_status_id', (int) $statusId)
                ->where('state', QuotePost::STATE_ACCEPTED)
                ->whereHas('status', fn ($query) => $query->whereNull('deleted_at'))
                ->count();
        });
    }

    public static function structurallyQuotable(Status $status): bool
    {
        if ($status->reblog_of_id !== null || in_array($status->type, QuoteService::UNQUOTABLE_TYPES, true)) {
            return false;
        }

        if (! in_array($status->scope, QuoteService::QUOTABLE_SCOPES, true)) {
            return false;
        }

        $profile = $status->profile;

        return $profile && $profile->status === null && ! $profile->deleted_at;
    }

    /**
     * @return array{current_user: string, reason: string|null, automatic: list<string>, manual: list<string>}
     */
    public static function approval(Status $status, ?Profile $viewer): array
    {
        $flags = self::flagsFor($status);
        $automatic = $flags === null ? [] : self::audienceKeys(QuoteService::automatic($flags));
        $manual = $flags === null ? [] : self::audienceKeys(QuoteService::manual($flags));
        [$decision, $reason] = self::decide($status, $viewer, $flags);

        return [
            'current_user' => $decision,
            'reason' => $reason,
            'automatic' => $automatic,
            'manual' => $manual,
        ];
    }

    public static function decision(Status $status, ?Profile $viewer): string
    {
        return self::decide($status, $viewer, self::flagsFor($status))[0];
    }

    public static function flagsFor(Status $status): ?int
    {
        $author = $status->profile;

        if (! $author) {
            return null;
        }

        if (GatedConversationService::isGated($status)) {
            return QuoteService::FLAGS_NOBODY;
        }

        if ($author->domain === null) {
            return self::structurallyQuotable($status) ? QuoteService::statusFlags($status) : QuoteService::FLAGS_NOBODY;
        }

        return $status->quote_policy === null ? null : (int) $status->quote_policy & 0xFFFF;
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    protected static function decide(Status $status, ?Profile $viewer, ?int $flags): array
    {
        if (! $viewer) {
            return [self::DENIED, self::REASON_SIGNED_OUT];
        }

        if ($viewer->domain !== null || $viewer->status !== null) {
            return [self::DENIED, self::REASON_BLOCKED];
        }

        if (! self::structurallyQuotable($status)) {
            return [self::DENIED, self::REASON_AUDIENCE];
        }

        $author = $status->profile;

        if ((int) $author->id === (int) $viewer->id) {
            return [self::AUTOMATIC, null];
        }

        if (self::blockedEitherWay($viewer, $author)) {
            return [self::DENIED, self::REASON_BLOCKED];
        }

        if ($flags === null) {
            return [self::DENIED, self::REASON_UNSUPPORTED];
        }

        if (self::matches(QuoteService::automatic($flags), $viewer, $author)) {
            return [self::AUTOMATIC, null];
        }

        if ($author->domain !== null && self::matches(QuoteService::manual($flags), $viewer, $author)) {
            return [self::MANUAL, null];
        }

        $all = QuoteService::automatic($flags) | QuoteService::manual($flags);

        $reason = match (true) {
            (bool) ($all & QuoteService::FLAG_FOLLOWERS) => self::REASON_FOLLOWERS,
            (bool) ($all & QuoteService::FLAG_FOLLOWING) => self::REASON_FOLLOWING,
            (bool) ($all & QuoteService::FLAG_UNSUPPORTED) => self::REASON_UNSUPPORTED,
            default => self::REASON_OFF,
        };

        return [self::DENIED, $reason];
    }

    protected static function matches(int $subpolicy, Profile $viewer, Profile $author): bool
    {
        if ($subpolicy & QuoteService::FLAG_PUBLIC) {
            return true;
        }

        if (($subpolicy & QuoteService::FLAG_FOLLOWERS) && FollowerService::follows((string) $viewer->id, (string) $author->id)) {
            return true;
        }

        return ($subpolicy & QuoteService::FLAG_FOLLOWING) && FollowerService::follows((string) $author->id, (string) $viewer->id);
    }

    protected static function blockedEitherWay(Profile $viewer, Profile $author): bool
    {
        $authorBlocks = UserFilterService::blocks((int) $author->id);
        $viewerBlocks = UserFilterService::blocks((int) $viewer->id);

        if (in_array((int) $viewer->id, array_map('intval', $authorBlocks ?: []), true)
            || in_array((int) $author->id, array_map('intval', $viewerBlocks ?: []), true)) {
            return true;
        }

        if ($author->domain !== null) {
            return in_array(strtolower($author->domain), UserFilterService::domainBlocks((int) $viewer->id) ?: [], true);
        }

        return false;
    }

    /**
     * @return list<string>
     */
    protected static function audienceKeys(int $subpolicy): array
    {
        $keys = [];

        if ($subpolicy & QuoteService::FLAG_PUBLIC) {
            $keys[] = 'public';
        }

        if ($subpolicy & QuoteService::FLAG_FOLLOWERS) {
            $keys[] = 'followers';
        }

        if ($subpolicy & QuoteService::FLAG_FOLLOWING) {
            $keys[] = 'following';
        }

        if ($subpolicy & QuoteService::FLAG_UNSUPPORTED) {
            $keys[] = 'unsupported_policy';
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function remotePolicyFlags(array $object, Profile $profile): ?int
    {
        $policy = $object['interactionPolicy']['canQuote'] ?? null;

        if (! is_array($policy)) {
            return null;
        }

        $automatic = self::remoteAudience($policy['automaticApproval'] ?? [], $profile);
        $manual = self::remoteAudience($policy['manualApproval'] ?? [], $profile);

        return ($automatic & QuoteService::SUBPOLICY_MASK) | (($manual & QuoteService::SUBPOLICY_MASK) << QuoteService::MANUAL_SHIFT);
    }

    protected static function remoteAudience(mixed $values, Profile $profile): int
    {
        $values = is_array($values) && array_is_list($values) ? $values : [$values];
        $flags = 0;

        foreach ($values as $value) {
            $value = is_array($value) ? ($value['id'] ?? null) : $value;

            if (! is_string($value) || $value === '') {
                continue;
            }

            $flags |= match (true) {
                in_array($value, self::PUBLIC_URIS, true) => QuoteService::FLAG_PUBLIC,
                $profile->followers_url !== null && QuoteService::sameUrl($value, $profile->followers_url) => QuoteService::FLAG_FOLLOWERS,
                $profile->following_url !== null && QuoteService::sameUrl($value, $profile->following_url) => QuoteService::FLAG_FOLLOWING,
                QuoteService::sameUrl($value, $profile->remote_url) => 0,
                default => QuoteService::FLAG_UNSUPPORTED,
            };
        }

        return $flags;
    }

    public static function objectUrl(Status $status): string
    {
        return (string) ($status->object_url ?: $status->url());
    }

    public static function createLocal(Status $status, Status $quoted): QuotePost
    {
        $quote = new QuotePost;
        $quote->status_id = $status->id;
        $quote->profile_id = $status->profile_id;
        $quote->quoted_status_id = $quoted->id;
        $quote->quoted_profile_id = $quoted->profile_id;
        $quote->quoted_url = self::objectUrl($quoted);
        $quote->state = QuotePost::STATE_PENDING;

        $author = $quoted->profile;

        $gated = GatedConversationService::isGated($quoted);

        if ($gated && (! GatedInteractionService::selfInteraction($quoted, (int) $status->profile_id) || $author->domain)) {
            throw new \LogicException('Only the author can quote a protected post.');
        }

        if (! $gated && (int) $quoted->profile_id === (int) $status->profile_id) {
            $quote->state = QuotePost::STATE_ACCEPTED;
            $quote->verified_at = now();
        } elseif ($author && $author->domain === null) {
            $auth = QuoteService::authorize($quoted, $status->profile, $status->url());
            $quote->state = $auth->isApproved() ? QuotePost::STATE_ACCEPTED : QuotePost::STATE_REJECTED;
            $quote->quote_authorization_id = $auth->id;
            $quote->approval_url = $auth->permalink();
            $quote->verified_at = now();
        } else {
            $quote->request_url = $status->permalink('#quote-request');
        }

        $quote->save();

        self::flush($quote);

        if ($quote->isAccepted()) {
            self::notify($quote);
        }

        return $quote;
    }

    public static function sendRequest(QuotePost $quote): void
    {
        $activity = self::requestActivity($quote);

        if (! $activity || ! $quote->quoted_profile_id) {
            return;
        }

        DeliverQuoteActivityPipeline::dispatch((int) $quote->profile_id, (int) $quote->quoted_profile_id, $activity)->onQueue('high');
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function requestActivity(QuotePost $quote): ?array
    {
        $status = $quote->status;
        $profile = $status?->profile;

        if (! $status || ! $profile || ! $quote->request_url) {
            return null;
        }

        $instrument = (new Note)->transform($status);
        unset($instrument['@context']);

        return [
            '@context' => QuoteService::REQUEST_CONTEXT,
            'id' => $quote->request_url,
            'type' => 'QuoteRequest',
            'actor' => $profile->permalink(),
            'object' => $quote->quoted_url,
            'instrument' => $instrument,
        ];
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function fromRemote(Status $status, array $object): void
    {
        $quotedUrl = self::quotedUrlFrom($object);
        $existing = QuotePost::query()->where('status_id', $status->id)->first();

        if (! $quotedUrl) {
            if ($existing) {
                $quotedId = $existing->quoted_status_id;
                $existing->delete();
                self::forget($status->id);
                self::forgetCount($quotedId);
                StatusService::del($status->id);
            }

            return;
        }

        $stamp = self::urlField($object['quoteAuthorization'] ?? null);
        $quote = $existing ?? new QuotePost;
        $sameTarget = $existing && QuoteService::sameUrl($existing->quoted_url, $quotedUrl);

        if (! $existing) {
            $quote->status_id = $status->id;
            $quote->profile_id = $status->profile_id;
        }

        if (! $sameTarget) {
            $quote->quoted_url = $quotedUrl;
            $quote->quoted_status_id = null;
            $quote->quoted_profile_id = null;
            $quote->state = QuotePost::STATE_PENDING;
            $quote->verified_at = null;
        }

        $previousStamp = $quote->approval_url;
        $quote->approval_url = $stamp;

        $quoted = $quote->quoted_status_id ? Status::query()->find($quote->quoted_status_id) : self::findKnown($quotedUrl);

        if ($quoted) {
            $quote->quoted_status_id = $quoted->id;
            $quote->quoted_profile_id = $quoted->profile_id;
        }

        $wasAccepted = $existing && $existing->isAccepted() && $sameTarget;

        if ($quoted && GatedConversationService::isGated($quoted)) {
            $quote->state = $stamp && GatedInteractionService::selfInteraction($quoted, (int) $status->profile_id)
                && $quoted->profile->domain && $quotedUrl === self::objectUrl($quoted)
                ? QuotePost::STATE_PENDING : QuotePost::STATE_REJECTED;
            $quote->verified_at = null;
        } elseif ($quoted && $quoted->profile && $quoted->profile->domain === null) {
            $auth = QuoteService::find($quoted, self::objectUrl($status));
            $quote->quote_authorization_id = $auth?->id;
            $quote->state = match (true) {
                $auth && $auth->isApproved() => QuotePost::STATE_ACCEPTED,
                $auth && $auth->isRevoked() => QuotePost::STATE_REVOKED,
                default => QuotePost::STATE_PENDING,
            };
        } elseif ($quoted && (int) $quoted->profile_id === (int) $status->profile_id) {
            $quote->state = QuotePost::STATE_ACCEPTED;
        } elseif (! $stamp) {
            $quote->state = $sameTarget && $quote->state === QuotePost::STATE_REVOKED ? QuotePost::STATE_REVOKED : QuotePost::STATE_PENDING;
            $quote->verified_at = null;
        } elseif ($stamp !== $previousStamp || ! $quote->verified_at) {
            $quote->state = QuotePost::STATE_PENDING;
        }

        $quote->save();

        self::flush($quote);

        if ($quote->isAccepted() && ! $wasAccepted) {
            self::notify($quote);
        }

        if (! $quote->quoted_status_id || ($quote->isPending() && $quote->approval_url)) {
            ResolveQuotePipeline::dispatch((int) $quote->id)->onQueue('low');
        }
    }

    public static function resolve(QuotePost $quote): void
    {
        $status = $quote->status;

        if (! $status) {
            return;
        }

        if (! $quote->quoted_status_id) {
            $quoted = self::findKnown($quote->quoted_url) ?? Helpers::statusFirstOrFetch($quote->quoted_url);

            if (! $quoted) {
                return;
            }

            $quote->quoted_status_id = $quoted->id;
            $quote->quoted_profile_id = $quoted->profile_id;

            if (GatedConversationService::isGated($quoted)) {
                $quote->state = $quote->approval_url && GatedInteractionService::selfInteraction($quoted, (int) $status->profile_id)
                    ? QuotePost::STATE_PENDING : QuotePost::STATE_REJECTED;
            } elseif ((int) $quoted->profile_id === (int) $status->profile_id) {
                $quote->state = QuotePost::STATE_ACCEPTED;
            } elseif ($quoted->profile && $quoted->profile->domain === null) {
                $auth = QuoteService::find($quoted, self::objectUrl($status));
                $quote->quote_authorization_id = $auth?->id;
                $quote->state = $auth && $auth->isApproved() ? QuotePost::STATE_ACCEPTED : QuotePost::STATE_PENDING;
            }
        }

        if ($quote->isPending() && $quote->approval_url && self::verifyStamp($quote, $status)) {
            $quote->state = QuotePost::STATE_ACCEPTED;
            $quote->verified_at = now();
        }

        $quote->save();

        self::flush($quote);

        if ($quote->isAccepted()) {
            self::notify($quote);
        }
    }

    public static function verifyStamp(QuotePost $quote, Status $status): bool
    {
        $quoted = $quote->quotedStatus;
        $author = $quoted?->profile;

        if (! $quoted || ! $author || $author->domain === null || ! $quote->approval_url) {
            return false;
        }

        if (GatedConversationService::isGated($quoted)) {
            return GatedInteractionService::selfInteraction($quoted, (int) $status->profile_id)
                && $quote->quoted_url === self::objectUrl($quoted)
                && GatedInteractionService::verify($quoted, 'QuoteAuthorization', $quote->approval_url, self::objectUrl($status), true);
        }

        if (! QuoteService::sameUrl(self::hostOf($quote->approval_url), self::hostOf((string) $author->remote_url))) {
            return false;
        }

        $stamp = Helpers::fetchFromUrl($quote->approval_url);

        if (! is_array($stamp)) {
            return false;
        }

        $type = $stamp['type'] ?? null;
        $types = is_array($type) ? $type : [$type];

        return in_array('QuoteAuthorization', $types, true)
            && QuoteService::sameUrl(self::urlField($stamp['attributedTo'] ?? null), $author->remote_url)
            && QuoteService::sameUrl(self::urlField($stamp['interactingObject'] ?? null), self::objectUrl($status))
            && QuoteService::sameUrl(self::urlField($stamp['interactionTarget'] ?? null), $quote->quoted_url);
    }

    public static function authorized(QuoteAuthorization $auth): void
    {
        $status = self::findKnown($auth->quote_url);

        if (! $status) {
            return;
        }

        $quote = QuotePost::query()->where('status_id', $status->id)->where('quoted_status_id', $auth->status_id)->first();

        if (! $quote || $quote->isAccepted()) {
            return;
        }

        $quote->quote_authorization_id = $auth->id;
        $quote->state = QuotePost::STATE_ACCEPTED;
        $quote->verified_at = now();
        $quote->save();

        self::flush($quote);
        self::notify($quote);
    }

    public static function authorizationRevoked(QuoteAuthorization $auth): void
    {
        QuotePost::query()
            ->where('quote_authorization_id', $auth->id)
            ->where('state', '!=', QuotePost::STATE_REVOKED)
            ->get()
            ->each(function (QuotePost $quote) {
                $quote->state = QuotePost::STATE_REVOKED;
                $quote->save();
                self::flush($quote);

                if ($quote->status && $quote->status->local) {
                    self::federateUpdate($quote->status);
                }
            });
    }

    public static function isKnownRequest(mixed $request): bool
    {
        $id = self::rawId($request);

        return is_string($id) && str_starts_with($id, config('app.url')) && QuotePost::query()->where('request_url', $id)->exists();
    }

    public static function answered(Profile $actor, mixed $request, bool $accepted, mixed $result = null): void
    {
        $id = self::rawId($request);

        if (! $id) {
            return;
        }

        $quote = QuotePost::query()->where('request_url', $id)->first();

        if (! $quote || (int) $quote->quoted_profile_id !== (int) $actor->id || ! $quote->isPending()) {
            return;
        }

        if ($quote->quoted_status_id && GatedConversationService::isProtected($quote->quoted_status_id)) {
            return;
        }

        if ($accepted) {
            $stamp = self::urlField($result);

            if (! $stamp || strlen($stamp) > 500 || ! QuoteService::sameUrl(self::hostOf($stamp), self::hostOf((string) $actor->remote_url))) {
                return;
            }

            $quote->approval_url = $stamp;
            $quote->state = QuotePost::STATE_ACCEPTED;
            $quote->verified_at = now();
        } else {
            $quote->state = QuotePost::STATE_REJECTED;
        }

        $quote->save();

        self::flush($quote);

        if ($quote->status) {
            self::federateUpdate($quote->status);
        }
    }

    public static function isKnownStamp(mixed $object): bool
    {
        $stamp = self::rawId($object);

        return is_string($stamp) && QuotePost::query()->where('approval_url', $stamp)->exists();
    }

    public static function stampDeleted(Profile $actor, mixed $object): void
    {
        $stamp = self::rawId($object);

        if (! $stamp) {
            return;
        }

        QuotePost::query()
            ->where('approval_url', $stamp)
            ->where('quoted_profile_id', $actor->id)
            ->get()
            ->each(function (QuotePost $quote) {
                $quote->state = QuotePost::STATE_REVOKED;
                $quote->save();
                self::flush($quote);

                if ($quote->status && $quote->status->local) {
                    self::federateUpdate($quote->status);
                }
            });
    }

    public static function statusDeleted(Status $status): void
    {
        $quote = QuotePost::query()->where('status_id', $status->id)->first();

        if ($quote) {
            $quotedId = $quote->quoted_status_id;
            $quote->delete();
            self::forgetCount($quotedId);
        }

        self::forget($status->id);
        self::forgetCount($status->id);
    }

    public static function flush(QuotePost $quote): void
    {
        self::forget($quote->status_id);
        self::forgetCount($quote->quoted_status_id);
        StatusService::del($quote->status_id);
        Cache::forget('pf:status:ap:v1:sid:'.$quote->status_id);
    }

    public static function notify(QuotePost $quote): void
    {
        $quoted = $quote->quoted_status_id ? Status::query()->find($quote->quoted_status_id) : null;
        $status = $quote->status;

        if (! $quoted || ! $status || ! $quoted->profile || $quoted->profile->domain !== null) {
            return;
        }

        if ((int) $quoted->profile_id === (int) $status->profile_id) {
            return;
        }

        $blocks = UserFilterService::filters((int) $quoted->profile_id);

        if ($blocks && in_array((int) $status->profile_id, array_map('intval', $blocks), true)) {
            return;
        }

        NotificationService::firstOrCreateNotification((int) $quoted->profile_id, (int) $status->profile_id, 'quote', (int) $status->id, Status::class);
    }

    public static function federateUpdate(Status $status): void
    {
        if (! $status->local || ! config_cache('federation.activitypub.enabled')) {
            return;
        }

        StatusLocalUpdateActivityPubDeliverPipeline::dispatch($status)->delay(now()->addSeconds(5));
    }

    /**
     * @return array<string, mixed>
     */
    public static function noteFields(Status $status): array
    {
        $row = self::get($status->id);

        if (! $row || ! in_array($row['state'], [QuotePost::STATE_PENDING, QuotePost::STATE_ACCEPTED], true)) {
            return [];
        }

        if ($row['quoted_status_id'] && GatedConversationService::isProtected($row['quoted_status_id'])
            && ($row['state'] !== QuotePost::STATE_ACCEPTED || ! $row['approval_url'] || $row['profile_id'] !== $row['quoted_profile_id'])) {
            return [];
        }

        $fields = [
            'quote' => $row['quoted_url'],
            'quoteUri' => $row['quoted_url'],
            '_misskey_quote' => $row['quoted_url'],
        ];

        if ($row['state'] === QuotePost::STATE_ACCEPTED && $row['approval_url']) {
            $fields['quoteAuthorization'] = $row['approval_url'];
        }

        return $fields;
    }

    public static function fallback(Status $status, string $html): string
    {
        $row = self::get($status->id);

        if (! $row || ! in_array($row['state'], [QuotePost::STATE_PENDING, QuotePost::STATE_ACCEPTED], true)) {
            return $html;
        }

        if ($row['quoted_status_id'] && GatedConversationService::isProtected($row['quoted_status_id'])) {
            return $html;
        }

        $url = $row['quoted_url'];

        if ($row['quoted_status_id']) {
            $quoted = StatusService::get($row['quoted_status_id'], false);
            $url = is_array($quoted) && isset($quoted['url']) ? (string) $quoted['url'] : $url;
        }

        if (str_contains($html, 'quote-inline') || str_contains($html, $url)) {
            return $html;
        }

        $link = e($url);

        return $html.'<p class="quote-inline">RE: <a href="'.$link.'">'.$link.'</a></p>';
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    public static function decorate(array $status, ?int $viewerId): array
    {
        if (! isset($status['id'])) {
            return $status;
        }

        if (isset($status['reblog']) && is_array($status['reblog'])) {
            $status['reblog'] = self::decorate($status['reblog'], $viewerId);
        }

        $status['quote'] = self::entity($status, $viewerId);
        $status['quotes_count'] = self::quotesCount($status['id']);

        return self::clean($status);
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    public static function clean(array $status): array
    {
        if (isset($status['content']) && is_string($status['content']) && str_contains($status['content'], 'quote-inline')) {
            $status['content'] = trim((string) preg_replace('#<p[^>]*\bquote-inline\b[^>]*>.*?</p>#is', '', $status['content']));
        }

        $row = self::get($status['id'] ?? null);

        if ($row && isset($status['content_text']) && is_string($status['content_text'])) {
            $status['content_text'] = trim((string) preg_replace('#\s*RE:\s*\S+\s*$#u', '', $status['content_text']));
        }

        return $status;
    }

    private static function gatedStampCurrent(Status $root, Status $source, string $url): bool
    {
        if ($root->profile->domain) {
            return GatedInteractionService::verify($root, 'QuoteAuthorization', $url, self::objectUrl($source));
        }

        $auth = QuoteService::find($root, self::objectUrl($source));

        return $auth && $auth->isApproved() && (int) $auth->actor_id === (int) $root->profile_id && $auth->permalink() === $url;
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>|null
     */
    public static function entity(array $status, ?int $viewerId, bool $shallow = false): ?array
    {
        $row = self::get($status['id'] ?? null);

        if (! $row) {
            return null;
        }

        $state = $row['state'];
        $quotedId = $row['quoted_status_id'];
        $quoted = null;

        if ($quotedId && $state === QuotePost::STATE_REJECTED && GatedConversationService::isGated(Status::find($quotedId))) {
            return null;
        }

        if (in_array($state, [QuotePost::STATE_ACCEPTED, QuotePost::STATE_PENDING], true)) {
            $quoted = $quotedId ? StatusService::get($quotedId, false) : null;

            if ($quoted && ! empty($quoted['protected_comments']['enabled'])) {
                $root = Status::find($quotedId);
                $source = Status::find($row['status_id']);
                if (! $root || ! $source || ! $row['approval_url'] || $state !== QuotePost::STATE_ACCEPTED
                    || ! GatedInteractionService::selfInteraction($root, (int) $source->profile_id)
                    || ! GatedInteractionService::visible($root, $viewerId)
                    || ! self::gatedStampCurrent($root, $source, $row['approval_url'])) {
                    return ['state' => self::STATE_UNAUTHORIZED, 'quoted_status' => null, 'quoted_status_id' => null, 'quoted_account' => null, 'quoted_url' => null];
                }
            }

            if ($quotedId && ! $quoted) {
                $state = self::STATE_DELETED;
            } elseif (! $quotedId && $state === QuotePost::STATE_ACCEPTED) {
                $state = self::STATE_LOADING;
            } elseif ($quoted) {
                $state = self::viewerState($state, $quoted, $viewerId);
            }
        }

        $ownPending = $state === QuotePost::STATE_PENDING && $viewerId && (int) $row['profile_id'] === $viewerId;
        $show = in_array($state, [QuotePost::STATE_ACCEPTED, self::STATE_MUTED_ACCOUNT], true) || $ownPending;

        if ($shallow) {
            $account = $quoted && isset($quoted['account']) && is_array($quoted['account']) ? $quoted['account'] : null;

            return [
                'state' => $state,
                'quoted_status_id' => $quotedId ? (string) $quotedId : null,
                'quoted_account' => $account ? [
                    'id' => (string) ($account['id'] ?? ''),
                    'acct' => (string) ($account['acct'] ?? ''),
                    'username' => (string) ($account['username'] ?? ''),
                ] : null,
            ];
        }

        $quotedStatus = null;

        if ($show && $quoted) {
            $quotedStatus = self::clean($quoted);
            $quotedStatus['quote'] = self::entity($quoted, $viewerId, true);
        }

        $account = $quoted && isset($quoted['account']) && is_array($quoted['account']) && $state === QuotePost::STATE_PENDING
            ? $quoted['account']
            : null;

        return [
            'state' => $state,
            'quoted_status' => $quotedStatus,
            'quoted_status_id' => $quotedId ? (string) $quotedId : null,
            'quoted_account' => $account,
            'quoted_url' => $row['quoted_url'],
        ];
    }

    /**
     * @param  array<string, mixed>  $quoted
     */
    protected static function viewerState(string $state, array $quoted, ?int $viewerId): string
    {
        $authorId = (int) ($quoted['account']['id'] ?? 0);
        $visibility = (string) ($quoted['visibility'] ?? 'public');

        if (! StatusService::canView($quoted, (int) $viewerId)) {
            return self::STATE_UNAUTHORIZED;
        }

        if (! in_array($visibility, ['public', 'unlisted'], true) && (! $viewerId || ! StatusService::isVisibleTo($authorId, $visibility, $viewerId))) {
            return self::STATE_UNAUTHORIZED;
        }

        if (! $viewerId || $authorId === $viewerId) {
            return $state;
        }

        $blocks = array_map('intval', UserFilterService::blocks($viewerId) ?: []);

        if (in_array($authorId, $blocks, true)) {
            return self::STATE_BLOCKED_ACCOUNT;
        }

        $url = isset($quoted['url']) && is_string($quoted['url']) ? $quoted['url'] : null;
        $domain = $url ? strtolower((string) parse_url($url, PHP_URL_HOST)) : null;
        $local = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($domain && $domain !== $local && in_array($domain, UserFilterService::domainBlocks($viewerId) ?: [], true)) {
            return self::STATE_BLOCKED_DOMAIN;
        }

        $mutes = array_map('intval', UserFilterService::mutes($viewerId) ?: []);

        if (in_array($authorId, $mutes, true)) {
            return self::STATE_MUTED_ACCOUNT;
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function quotedUrlFrom(array $object): ?string
    {
        foreach (QuoteService::QUOTE_PROPERTIES as $property) {
            $url = self::urlField($object[$property] ?? null);

            if ($url) {
                return $url;
            }
        }

        return null;
    }

    public static function urlField(mixed $value): ?string
    {
        if (is_array($value) && array_is_list($value)) {
            $value = $value[0] ?? null;
        }

        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        if (! is_string($value) || $value === '' || strlen($value) > 500) {
            return null;
        }

        $url = Helpers::validateUrl($value);

        return is_string($url) ? $url : null;
    }

    public static function rawId(mixed $value): ?string
    {
        if (is_array($value) && array_is_list($value)) {
            $value = $value[0] ?? null;
        }

        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return is_string($value) && $value !== '' && strlen($value) <= 500 ? $value : null;
    }

    public static function findKnown(string $url): ?Status
    {
        $local = Helpers::validateLocalUrl($url);

        return Helpers::findExistingStatus(is_string($local) ? $local : $url);
    }

    protected static function hostOf(string $url): string
    {
        return 'https://'.strtolower((string) parse_url($url, PHP_URL_HOST));
    }
}
