<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Jobs\Federation\DeliverRejectFollow;
use App\Jobs\HomeFeedPipeline\FeedUnfollowPipeline;
use App\Jobs\ProfilePipeline\FederateActorUpdate;
use App\Models\CustomFilter;
use App\Models\FeatureAuthorization;
use App\Models\Follower;
use App\Models\Profile;
use App\Models\QuoteAuthorization;
use App\Models\StarterKit;
use App\Models\User;
use App\Models\UserDomainBlock;
use App\Models\UserFilter;
use App\Models\UserSetting;
use App\Services\AccountService;
use App\Services\CollectionService;
use App\Services\FeaturedCollectionService;
use App\Services\Federation\SignedFetchPolicy;
use App\Services\FollowerService;
use App\Services\QuoteService;
use App\Services\RemoteStarterKitService;
use App\Services\StatusService;
use App\Services\StoryShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class PrivacyController extends BaseSettingsController
{
    public const PRIVATE_MODES = ['keep-all', 'mutual-only', 'only-followers', 'remove-all'];

    protected const SETTING_TOGGLES = [
        'crawlable',
        'public_dm',
        'show_profile_follower_count',
        'show_profile_following_count',
        'show_atom',
    ];

    public function show(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        return $this->json($this->format($user));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'is_private' => 'sometimes|boolean',
            'crawlable' => 'sometimes|boolean',
            'indexable' => 'sometimes|boolean',
            'is_suggestable' => 'sometimes|boolean',
            'public_dm' => 'sometimes|boolean',
            'show_profile_follower_count' => 'sometimes|boolean',
            'show_profile_following_count' => 'sometimes|boolean',
            'disable_embeds' => 'sometimes|boolean',
            'show_counts_to_self' => 'sometimes|boolean',
            StoryShareService::ALLOW => 'sometimes|boolean',
            'show_atom' => 'sometimes|boolean',
            SignedFetchPolicy::ACCOUNT_KEY => 'sometimes|boolean',
            'can_feature' => ['sometimes', 'string', Rule::in(FeaturedCollectionService::POLICIES)],
            'can_quote' => ['sometimes', 'string', Rule::in(QuoteService::POLICIES)],
            'can_collect' => ['sometimes', 'string', Rule::in(CollectionService::POLICIES)],
        ]);

        $profile = $user->profile;
        $settings = $this->userSettings($user);
        $pid = (int) $profile->id;
        $federate = false;

        if ($request->has('is_private')) {
            $private = $request->boolean('is_private');

            if ($private && ! $profile->is_private) {
                $this->makePrivate($user, $settings, 'keep-all', 0);
                $federate = true;
            } elseif (! $private && $profile->is_private) {
                $profile->is_private = false;
                $profile->save();
                Cache::forget('profiles:private');
                $federate = true;
            }
        }

        foreach (self::SETTING_TOGGLES as $field) {
            if (! $request->has($field)) {
                continue;
            }

            if ($field === 'crawlable' && $profile->is_private) {
                continue;
            }

            $settings->{$field} = $request->boolean($field);
        }

        if ($request->has('indexable')) {
            $indexable = $request->boolean('indexable');
            if ((bool) $profile->indexable !== $indexable) {
                $profile->indexable = $indexable;
                $federate = true;
            }
        }

        if ($request->has('is_suggestable')) {
            $suggestable = $profile->is_private ? false : $request->boolean('is_suggestable');
            if ((bool) $profile->is_suggestable !== $suggestable) {
                $profile->is_suggestable = $suggestable;
                $federate = true;
            }
        }

        if ($request->has('disable_embeds')) {
            $other = is_array($settings->other) ? $settings->other : [];
            $other['disable_embeds'] = $request->boolean('disable_embeds');
            $settings->other = $other;
        }

        if ($request->has('show_counts_to_self')) {
            $other = is_array($settings->other) ? $settings->other : [];
            $other['show_counts_to_self'] = $request->boolean('show_counts_to_self');
            $settings->other = $other;
        }

        if ($request->has(StoryShareService::ALLOW)) {
            $other = is_array($settings->other) ? $settings->other : [];
            $other[StoryShareService::ALLOW] = $request->boolean(StoryShareService::ALLOW);
            $settings->other = $other;
        }

        if ($request->has(SignedFetchPolicy::ACCOUNT_KEY)) {
            $other = is_array($settings->other) ? $settings->other : [];
            $other[SignedFetchPolicy::ACCOUNT_KEY] = $request->boolean(SignedFetchPolicy::ACCOUNT_KEY);
            $settings->other = $other;
        }

        if ($request->filled('can_feature') && $request->input('can_feature') !== $settings->can_feature) {
            $settings->can_feature = $request->input('can_feature');
            FeatureAuthorization::whereProfileId($pid)->revoked()->delete();
            FeaturedCollectionService::forgetPolicy($pid);
            $federate = true;
        }

        if ($request->filled('can_quote') && $request->input('can_quote') !== $settings->can_quote) {
            $settings->can_quote = $request->input('can_quote');
            QuoteService::forgetPolicy($pid);
            $federate = true;
        }

        if ($request->filled('can_collect') && $request->input('can_collect') !== $settings->can_collect) {
            $settings->can_collect = $request->input('can_collect');
            CollectionService::forgetCollectPolicy($pid);
            $federate = true;
        }

        $settings->save();
        $profile->save();
        $this->forget($user);
        SignedFetchPolicy::forgetAccount($pid);

        if ($federate) {
            FederateActorUpdate::dispatch($pid)->onQueue('low');
        }

        return $this->json($this->format($user->fresh()));
    }

    public function makePrivateAccount(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $this->validate($request, [
            'mode' => ['required', 'string', Rule::in(self::PRIVATE_MODES)],
            'duration' => 'required_if:mode,only-followers|integer|min:60|max:525600',
        ]);

        $this->confirmPassword($request, $user);

        $this->makePrivate(
            $user,
            $this->userSettings($user),
            (string) $request->input('mode'),
            (int) $request->input('duration', 0)
        );
        $this->forget($user);
        FederateActorUpdate::dispatch((int) $user->profile_id)->onQueue('low');

        return $this->json($this->format($user->fresh()));
    }

    public function featured(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:40',
        ]);

        $page = FeatureAuthorization::whereProfileId($user->profile_id)
            ->approved()
            ->orderByDesc('id')
            ->cursorPaginate((int) $request->input('limit', 20))
            ->withQueryString();

        $urls = collect($page->items())->map(fn (FeatureAuthorization $auth) => $auth->collection_url)->all();
        $kits = $urls === [] ? collect() : StarterKit::query()->with('profile')->whereIn('uri', $urls)->get()
            ->filter(fn (StarterKit $kit) => RemoteStarterKitService::available($kit) && ! $kit->hidden_at)
            ->keyBy('uri');

        $items = collect($page->items())
            ->map(fn (FeatureAuthorization $auth) => [
                'id' => (string) $auth->id,
                'collection_name' => $auth->collection_name,
                'collection_url' => $auth->collection_url,
                'kit_id' => $this->featuredKitId($auth, $kits),
                'account' => AccountService::get($auth->actor_id, true) ?: null,
                'created_at' => $auth->created_at?->toIso8601String(),
            ])
            ->values();

        return $this->paginated($page, $items);
    }

    /**
     * @param  SupportCollection<string, StarterKit>  $kits
     */
    protected function featuredKitId(FeatureAuthorization $auth, SupportCollection $kits): ?string
    {
        $remote = $kits->get($auth->collection_url);

        if ($remote) {
            return (string) $remote->id;
        }

        $prefix = url('/kits/');

        if (str_starts_with($auth->collection_url, $prefix.'/') && preg_match('#^/(\d+)$#', substr($auth->collection_url, strlen($prefix)), $match)) {
            return $match[1];
        }

        return null;
    }

    public function removeFeatured(Request $request, string $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $auth = FeatureAuthorization::whereProfileId($user->profile_id)
            ->approved()
            ->findOrFail($id);

        FeaturedCollectionService::revoke($auth);

        return $this->json(['id' => (string) $auth->id, 'removed' => true]);
    }

    public function counts(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $pid = (int) $user->profile_id;

        $filters = UserFilter::whereUserId($pid)
            ->whereIn('filterable_type', ['App\\Profile', Profile::class])
            ->whereIn('filter_type', ['block', 'mute'])
            ->selectRaw('filter_type, count(*) as total')
            ->groupBy('filter_type')
            ->pluck('total', 'filter_type');

        return $this->json([
            'blocked' => (int) ($filters['block'] ?? 0),
            'muted' => (int) ($filters['mute'] ?? 0),
            'domains' => UserDomainBlock::whereProfileId($pid)->count(),
            'filters' => CustomFilter::whereProfileId($pid)->unexpired()->count(),
        ]);
    }

    public function quotes(Request $request): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'read');

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:40',
        ]);

        $page = QuoteAuthorization::whereProfileId($user->profile_id)
            ->approved()
            ->orderByDesc('id')
            ->cursorPaginate((int) $request->input('limit', 20))
            ->withQueryString();

        $items = collect($page->items())
            ->map(fn (QuoteAuthorization $auth) => [
                'id' => (string) $auth->id,
                'quote_url' => $auth->quote_url,
                'account' => AccountService::get($auth->actor_id, true) ?: null,
                'status' => StatusService::get($auth->status_id, false) ?: null,
                'created_at' => $auth->created_at?->toIso8601String(),
            ])
            ->values();

        return $this->paginated($page, $items);
    }

    public function revokeQuote(Request $request, string $id): JsonResponse
    {
        $user = $this->authorizeRequest($request, 'write');

        $auth = QuoteAuthorization::whereProfileId($user->profile_id)
            ->approved()
            ->findOrFail($id);

        QuoteService::revoke($auth);

        return $this->json(['id' => (string) $auth->id, 'revoked' => true]);
    }

    protected function makePrivate(User $user, UserSetting $settings, string $mode, int $duration): void
    {
        $profile = $user->profile;

        if ($mode !== 'keep-all') {
            $query = Follower::with('actor')->whereFollowingId($profile->id);

            if ($mode === 'mutual-only') {
                $query->whereNotIn('profile_id', $profile->following()->pluck('profiles.id'));
            } elseif ($mode === 'only-followers') {
                $query->where('created_at', '>', now()->subMinutes(max(60, $duration)));
            }

            $query->chunkById(100, function ($followers) {
                foreach ($followers as $follower) {
                    FollowerService::remove($follower->profile_id, $follower->following_id);
                    FeedUnfollowPipeline::dispatch($follower->profile_id, $follower->following_id)->onQueue('feed');
                    $follower->delete();
                    DeliverRejectFollow::dispatchFor($follower);
                }
            });
        }

        $profile->is_private = true;
        $profile->is_suggestable = false;
        $settings->show_guests = false;
        $settings->show_discover = false;
        $settings->save();
        $profile->save();
        Cache::forget('profiles:private');
    }

    protected function forget(User $user): void
    {
        $pid = (int) $user->profile_id;
        $username = strtolower((string) $user->username);

        foreach ([
            'profile:settings:'.$pid,
            'user:account:id:'.$user->id,
            'profile:follower_count:'.$pid,
            'profile:following_count:'.$pid,
            'profile:atom:enabled:'.$pid,
            'profile:embed:'.$pid,
            'pf:acct:settings:hidden-followers:'.$pid,
            'pf:acct:settings:hidden-following:'.$pid,
            'pf:acct-trans:hideFollowing:'.$pid,
            'pf:acct-trans:hideFollowers:'.$pid,
            'pfc:cached-user:wt:'.$username,
            'pfc:cached-user:wot:'.$username,
        ] as $key) {
            Cache::forget($key);
        }

        AccountService::forgetAccountSettings($pid);
        AccountService::del($pid);
    }

    protected function format(User $user): array
    {
        $profile = $user->profile;
        $settings = $this->userSettings($user);
        $other = is_array($settings->other) ? $settings->other : [];
        $showAtom = (bool) $settings->show_atom && ! $profile->is_private;

        return [
            'is_private' => (bool) $profile->is_private,
            'crawlable' => (bool) $settings->crawlable,
            'indexable' => (bool) $profile->indexable,
            'is_suggestable' => (bool) $profile->is_suggestable,
            'public_dm' => (bool) $settings->public_dm,
            'show_profile_follower_count' => (bool) $settings->show_profile_follower_count,
            'show_profile_following_count' => (bool) $settings->show_profile_following_count,
            'disable_embeds' => (bool) ($other['disable_embeds'] ?? false),
            'show_counts_to_self' => (bool) ($other['show_counts_to_self'] ?? true),
            StoryShareService::ALLOW => ($other[StoryShareService::ALLOW] ?? true) !== false,
            'show_atom' => (bool) $settings->show_atom,
            'atom_url' => $showAtom ? $profile->permalink('.atom') : null,
            SignedFetchPolicy::ACCOUNT_KEY => (bool) ($other[SignedFetchPolicy::ACCOUNT_KEY] ?? false),
            'signed_fetch_available' => SignedFetchPolicy::federating(),
            'signed_fetch_server' => SignedFetchPolicy::serverWide(),
            'can_feature' => $settings->can_feature ?? FeaturedCollectionService::POLICY_EVERYONE,
            'can_quote' => $settings->can_quote ?? QuoteService::POLICY_EVERYONE,
            'can_collect' => $settings->can_collect ?? CollectionService::POLICY_EVERYONE,
            'policies' => FeaturedCollectionService::POLICIES,
            'private_modes' => self::PRIVATE_MODES,
        ];
    }
}
