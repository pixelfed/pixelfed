<?php

namespace App\Http\Controllers;

use App\Federation\Handlers\GatedConversationHandler;
use App\Federation\Handlers\GroupContentHandler;
use App\Federation\Handlers\GroupInboxHandler;
use App\Federation\Validators\ReplyRequestValidator;
use App\Jobs\InboxPipeline\DeleteWorker;
use App\Jobs\InboxPipeline\InboxValidator;
use App\Jobs\InboxPipeline\InboxWorker;
use App\Models\Circle;
use App\Models\DmMessage;
use App\Models\FeatureAuthorization;
use App\Models\Group;
use App\Models\Profile;
use App\Models\QuoteAuthorization;
use App\Models\Status;
use App\Services\AccountService;
use App\Services\ActivityPubSignedFetchService;
use App\Services\BlockSyncService;
use App\Services\CollectionInboxService;
use App\Services\FeaturedCollectionService;
use App\Services\Federation\FederationPolicy;
use App\Services\Federation\GatedInteractionService;
use App\Services\Federation\OutboxService;
use App\Services\Federation\SignedFetchPolicy;
use App\Services\FollowersSyncService;
use App\Services\GatedConversationService;
use App\Services\Groups\GroupFederationService;
use App\Services\PostCollectionService;
use App\Services\QuoteService;
use App\Services\StarterKitFederationService;
use App\Services\StarterKitService;
use App\Util\ActivityPub\HttpSignature;
use App\Util\Lexer\Nickname;
use App\Util\Site\Nodeinfo;
use App\Util\Webfinger\Webfinger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class FederationController extends Controller
{
    public function nodeinfoWellKnown(): JsonResponse
    {
        abort_if(! config('federation.nodeinfo.enabled'), 404);

        return response()->json(Nodeinfo::wellKnown(), 200, [], JSON_UNESCAPED_SLASHES)
            ->header('Access-Control-Allow-Origin', '*');
    }

    public function nodeinfo(): JsonResponse
    {
        abort_if(! config('federation.nodeinfo.enabled'), 404);

        return response()->json(Nodeinfo::get(), 200, [], JSON_UNESCAPED_SLASHES)
            ->header('Access-Control-Allow-Origin', '*');
    }

    public function webfinger(Request $request): JsonResponse|Response
    {
        if (
            ! config('federation.webfinger.enabled') ||
            ! $request->has('resource') ||
            ! $request->filled('resource')
        ) {
            return response('', 400);
        }

        $resource = preg_replace('/^(acct:)?!/', '$1', (string) $request->input('resource'));
        $domain = config('pixelfed.domain.app');

        // Instance Actor
        if (
            config('federation.activitypub.sharedInbox') &&
            $resource == 'acct:'.$domain.'@'.$domain
        ) {
            $res = [
                'subject' => 'acct:'.$domain.'@'.$domain,
                'aliases' => [
                    'https://'.$domain.'/i/actor',
                ],
                'links' => [
                    [
                        'rel' => 'http://webfinger.net/rel/profile-page',
                        'type' => 'text/html',
                        'href' => 'https://'.$domain.'/site/kb/instance-actor',
                    ],
                    [
                        'rel' => 'self',
                        'type' => 'application/activity+json',
                        'href' => 'https://'.$domain.'/i/actor',
                    ],
                    [
                        'rel' => 'http://ostatus.org/schema/1.0/subscribe',
                        'template' => 'https://'.$domain.'/authorize_interaction?uri={uri}',
                    ],
                ],
            ];

            return response()->json($res, 200, [], JSON_UNESCAPED_SLASHES)
                ->header('Access-Control-Allow-Origin', '*');
        }

        if (str_starts_with($resource, 'https://')) {
            if ($group = GroupInboxHandler::localGroup($resource)) {
                return $this->groupWebfinger($group);
            }

            if (str_starts_with($resource, 'https://'.$domain.'/users/')) {
                $username = str_replace('https://'.$domain.'/users/', '', $resource);
                if (strlen($username) > 30) {
                    return response('', 400);
                }
                $stripped = str_replace(['_', '.', '-'], '', $username);
                if (! ctype_alnum($stripped)) {
                    return response('', 400);
                }
                $key = 'federation:webfinger:v2:sha256:url-username:'.$username;
                if ($cached = Cache::get($key)) {
                    return response()->json($cached, 200, [], JSON_UNESCAPED_SLASHES)
                        ->header('Access-Control-Allow-Origin', '*');
                }
                $profile = Profile::whereUsername($username)->first();
                if (! $profile || $profile->status !== null || $profile->domain) {
                    return response('', 400);
                }
                $webfinger = (new Webfinger($profile))->generate();
                Cache::put($key, $webfinger, 1209600);

                return response()->json($webfinger, 200, [], JSON_UNESCAPED_SLASHES)
                    ->header('Access-Control-Allow-Origin', '*');
            }

            return response('', 400);
        }
        $hash = hash('sha256', $resource);
        $key = 'federation:webfinger:v2:sha256:'.$hash;
        if ($cached = Cache::get($key)) {
            return response()->json($cached, 200, [], JSON_UNESCAPED_SLASHES)
                ->header('Access-Control-Allow-Origin', '*');
        }
        if (! str_contains($resource, $domain)) {
            return response('', 400);
        }
        $parsed = Nickname::normalizeProfileUrl($resource);
        if (empty($parsed) || $parsed['domain'] !== $domain) {
            return response('', 400);
        }
        $username = $parsed['username'];
        $profile = Profile::whereUsername($username)->first();
        if (! $profile && ($group = Group::whereLocal(true)->whereSlug(strtolower((string) $username))->first())) {
            return $this->groupWebfinger($group);
        }
        if (! $profile || $profile->status !== null || $profile->domain) {
            return response('', 400);
        }
        $webfinger = (new Webfinger($profile))->generate();
        Cache::put($key, $webfinger, 1209600);

        return response()->json($webfinger, 200, [], JSON_UNESCAPED_SLASHES)
            ->header('Access-Control-Allow-Origin', '*');
    }

    protected function groupWebfinger(Group $group): JsonResponse|Response
    {
        if (! GroupFederationService::federates($group)) {
            return response('', 400);
        }

        return response()->json(GroupFederationService::webfinger($group), 200, [], JSON_UNESCAPED_SLASHES)
            ->header('Access-Control-Allow-Origin', '*');
    }

    public function hostMeta(Request $request): Response
    {
        abort_if(! config('federation.webfinger.enabled'), 404);

        $path = route('well-known.webfinger');
        $xml = '<?xml version="1.0" encoding="UTF-8"?><XRD xmlns="http://docs.oasis-open.org/ns/xri/xrd-1.0"><Link rel="lrdd" type="application/xrd+xml" template="'.$path.'?resource={uri}"/></XRD>';

        return response($xml)->header('Content-Type', 'application/xrd+xml');
    }

    public function userOutbox(Request $request, $username)
    {
        abort_if(! (bool) config_cache('federation.activitypub.enabled'), 404);

        if (! $request->wantsJson()) {
            return redirect('/'.$username);
        }

        $profile = Profile::query()->whereNull('domain')->whereNull('status')->where('username', $username)->first();
        abort_if(! $profile, 404);
        $account = AccountService::get($profile->id);
        abort_if(! $account || ! isset($account['statuses_count']), 404);

        if (! $request->has('page')) {
            return $this->outboxJson(OutboxService::collection($profile, (int) $account['statuses_count']));
        }

        $signer = ActivityPubSignedFetchService::verify($request);
        abort_if(SignedFetchPolicy::serverWide() && ! $signer, 401);

        $domain = $signer?->domain ? strtolower($signer->domain) : null;
        $hidden = $domain !== null && (
            ! FederationPolicy::allows($domain)
            || (bool) AccountService::blocksDomain($profile->id, $domain)
        );

        return $this->outboxJson(OutboxService::page($profile, $hidden));
    }

    protected function outboxJson(array $data): Response
    {
        return response(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->header('Content-Type', 'application/activity+json')
            ->header('Vary', 'Accept, Signature');
    }

    public function userInbox(Request $request, $username): void
    {
        abort_if(! (bool) config_cache('federation.activitypub.enabled'), 404);
        abort_if(! config('federation.activitypub.inbox'), 404);
        abort_if(! $this->hasParsableSignature($request), 401);

        $headers = $request->headers->all();
        $payload = $request->getContent();
        $obj = $this->decodeActivity($payload);

        if ($obj === null) {
            return;
        }
        $domain = parse_url($obj['id'], PHP_URL_HOST);
        if (! $this->accepts($domain, $obj)) {
            return;
        }
        if (isset($obj['type']) && $obj['type'] === 'Delete') {
            if (isset($obj['object']) && isset($obj['object']['type']) && isset($obj['object']['id'])) {
                if (in_array($obj['object']['type'], ['Person', 'Group'], true) && $obj['object']['id'] === ($obj['actor'] ?? null)) {
                    if ($this->isKnownActor($obj['object']['id'])) {
                        dispatch(new DeleteWorker($headers, $payload, $request->getPathInfo()))->onQueue('inbox');

                        return;
                    }
                }

                if (in_array($obj['object']['type'], ['Tombstone', 'GatedNote'], true)) {
                    if ($this->isKnownTombstone($obj['object']['id'])) {
                        dispatch(new DeleteWorker($headers, $payload, $request->getPathInfo()))->onQueue('delete');

                        return;
                    }
                }

                if ($obj['object']['type'] === 'FeatureAuthorization' && StarterKitService::isKnownStamp($obj['object']['id'])) {
                    dispatch(new DeleteWorker($headers, $payload, $request->getPathInfo()))->onQueue('delete');

                    return;
                }

                if ($obj['object']['type'] === 'Story') {
                    dispatch(new DeleteWorker($headers, $payload, $request->getPathInfo()))->onQueue('story');

                    return;
                }
            }

            if (
                is_string($obj['object'] ?? null)
                && $obj['object'] === ($obj['actor'] ?? null)
                && $this->isKnownActor($obj['object'])
            ) {
                dispatch(new DeleteWorker($headers, $payload, $request->getPathInfo()))->onQueue('inbox');

                return;
            }

            if (GatedInteractionService::knownStamp($obj)
                || (is_string($obj['object'] ?? null) && StarterKitService::isKnownStamp($obj['object']))) {
                dispatch(new DeleteWorker($headers, $payload, $request->getPathInfo()))->onQueue('delete');

                return;
            }

            if (is_string($obj['object'] ?? null) && ($this->isKnownTombstone($obj['object']) || $this->isGatedWithdrawal($obj, $username))) {
                dispatch(new DeleteWorker($headers, $payload, $request->getPathInfo()))->onQueue('delete');

                return;
            }

            return;
        }

        if (isset($obj['type']) && in_array($obj['type'], ['Follow', 'Accept'])) {
            dispatch(new InboxValidator($username, $headers, $payload))->onQueue('follow');
        } else {
            dispatch(new InboxValidator($username, $headers, $payload))->onQueue('high');
        }
    }

    /**
     * Deletes are dropped at the door unless they are for something this
     * server has. A direct message is not a status, so it has to be looked
     * for separately or its Delete never reaches the inbox worker.
     */
    protected function isKnownTombstone(mixed $id): bool
    {
        if (! is_string($id) || $id === '') {
            return false;
        }

        return Status::whereObjectUrl($id)->exists()
            || Circle::query()->where('remote_url', $id)->exists()
            || DmMessage::whereObjectUri($id)->exists()
            || CollectionInboxService::isKnown($id)
            || GroupContentHandler::known($id);
    }

    private function isGatedWithdrawal(array $activity, ?string $username = null): bool
    {
        $actor = $activity['actor'] ?? null;

        if (! isset($activity['target']) || ! GatedConversationService::enabled() || ! is_string($actor)
            || $activity['object'] === $actor || ! ReplyRequestValidator::sameOrigin($activity['object'], $actor)) {
            return false;
        }

        $root = GatedConversationHandler::rootForTarget($activity['target']);

        return $root && ($username === null || $root->profile->username === $username)
            && ReplyRequestValidator::activity($activity, $actor, $root->profile->permalink());
    }

    protected function isKnownActor(mixed $url): bool
    {
        if (! is_string($url) || $url === '') {
            return false;
        }

        return Profile::whereRemoteUrl($url)->exists()
            || Group::query()->where('local', false)->where('remote_url', $url)->whereNull('status')->exists();
    }

    protected function accepts(mixed $domain, array $activity): bool
    {
        if (FederationPolicy::allows($domain)) {
            return true;
        }

        return ($activity['type'] ?? null) === 'Delete' && FederationPolicy::island() && ! FederationPolicy::banned($domain);
    }

    protected function decodeActivity(string $payload): ?array
    {
        abort_if(strlen($payload) > (int) config('federation.activitypub.max_payload_size', 1048576), 413);

        $activity = json_decode($payload, true, 8);

        if (! is_array($activity) || ! is_string($activity['id'] ?? null) || ! is_string($activity['type'] ?? null)) {
            return null;
        }

        return $activity;
    }

    protected function hasParsableSignature(Request $request): bool
    {
        return HttpSignature::acceptsEnvelope($request->headers->all());
    }

    public function sharedInbox(Request $request): void
    {
        abort_if(! (bool) config_cache('federation.activitypub.enabled'), 404);
        abort_if(! config('federation.activitypub.sharedInbox'), 404);
        abort_if(! $this->hasParsableSignature($request), 401);

        $headers = $request->headers->all();
        $payload = $request->getContent();
        $obj = $this->decodeActivity($payload);

        if ($obj === null) {
            return;
        }

        $domain = parse_url($obj['id'], PHP_URL_HOST);
        if (! $this->accepts($domain, $obj)) {
            return;
        }
        if (isset($obj['type']) && $obj['type'] === 'Delete') {
            if (isset($obj['object']) && isset($obj['object']['type']) && isset($obj['object']['id'])) {
                if (in_array($obj['object']['type'], ['Person', 'Group'], true) && $obj['object']['id'] === ($obj['actor'] ?? null)) {
                    if ($this->isKnownActor($obj['object']['id'])) {
                        dispatch(new DeleteWorker($headers, $payload))->onQueue('inbox');

                        return;
                    }
                }

                if (in_array($obj['object']['type'], ['Tombstone', 'GatedNote'], true)) {
                    if ($this->isKnownTombstone($obj['object']['id'])) {
                        dispatch(new DeleteWorker($headers, $payload))->onQueue('delete');

                        return;
                    }
                }

                if ($obj['object']['type'] === 'FeatureAuthorization' && StarterKitService::isKnownStamp($obj['object']['id'])) {
                    dispatch(new DeleteWorker($headers, $payload))->onQueue('delete');

                    return;
                }

                if ($obj['object']['type'] === 'Story') {
                    dispatch(new DeleteWorker($headers, $payload))->onQueue('story');

                    return;
                }
            }

            if (
                is_string($obj['object'] ?? null)
                && $obj['object'] === ($obj['actor'] ?? null)
                && $this->isKnownActor($obj['object'])
            ) {
                dispatch(new DeleteWorker($headers, $payload))->onQueue('inbox');

                return;
            }

            if (GatedInteractionService::knownStamp($obj)
                || (is_string($obj['object'] ?? null) && StarterKitService::isKnownStamp($obj['object']))) {
                dispatch(new DeleteWorker($headers, $payload))->onQueue('delete');

                return;
            }

            if (is_string($obj['object'] ?? null) && ($this->isKnownTombstone($obj['object']) || $this->isGatedWithdrawal($obj))) {
                dispatch(new DeleteWorker($headers, $payload))->onQueue('delete');

                return;
            }

            if (GroupContentHandler::known($obj['object'] ?? null)) {
                dispatch(new DeleteWorker($headers, $payload))->onQueue('delete');
            }

            return;
        }

        if (isset($obj['type']) && in_array($obj['type'], ['Follow', 'Accept'])) {
            dispatch(new InboxWorker($headers, $payload))->onQueue('follow');
        } else {
            dispatch(new InboxWorker($headers, $payload))->onQueue('shared');
        }
    }

    public function groupInbox(Request $request, $id): void
    {
        abort_if(! (bool) config_cache('federation.activitypub.enabled'), 404);
        abort_unless(GroupFederationService::federates(Group::whereLocal(true)->find($id)), 404);
        abort_if(! $this->hasParsableSignature($request), 401);

        $headers = $request->headers->all();
        $payload = $request->getContent();
        $obj = $this->decodeActivity($payload);

        if ($obj === null) {
            return;
        }

        if (! FederationPolicy::allows(parse_url($obj['id'], PHP_URL_HOST))) {
            return;
        }

        dispatch(new InboxWorker($headers, $payload, $request->getPathInfo()))->onQueue(
            in_array($obj['type'] ?? null, ['Follow', 'Join', 'Accept'], true) ? 'follow' : 'shared'
        );
    }

    public function userFollowing(Request $request, $username): JsonResponse
    {
        abort_if(! (bool) config_cache('federation.activitypub.enabled'), 404);

        $id = AccountService::usernameToId($username);
        abort_if(! $id, 404);
        $account = AccountService::get($id);
        abort_if(! $account || ! isset($account['following_count']), 404);
        $obj = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $request->getUri(),
            'type' => 'OrderedCollection',
            'totalItems' => $account['following_count'] ?? 0,
        ];

        return response()->json($obj)->header('Content-Type', 'application/activity+json');
    }

    public function userPostCollections(Request $request, string $username): Response|RedirectResponse
    {
        abort_unless(PostCollectionService::enabled(), 404);

        if (! $request->wantsJson()) {
            return redirect('/'.$username);
        }

        $profile = Profile::query()->whereNull('domain')->whereNull('status')->where('username', $username)->firstOrFail();
        $document = PostCollectionService::collectionsDocument($profile, PostCollectionService::pageNumber($request->query('page')));

        if (! $document) {
            abort(404);
        }

        return PostCollectionService::response($document, $request);
    }

    public function userFeaturedCollections(Request $request, string $username): JsonResponse|RedirectResponse
    {
        abort_unless(StarterKitFederationService::enabled(), 404);

        if (! $request->wantsJson()) {
            return redirect('/'.$username);
        }

        $profile = Profile::query()->whereNull('domain')->whereNull('status')->where('username', $username)->firstOrFail();
        $document = StarterKitFederationService::collectionsDocument($profile, PostCollectionService::pageNumber($request->query('page')));

        if (! $document) {
            abort(404);
        }

        return StarterKitFederationService::response($document);
    }

    public function userPinnedCollections(Request $request, string $username): Response|RedirectResponse
    {
        abort_unless(PostCollectionService::enabled(), 404);

        if (! $request->wantsJson()) {
            return redirect('/'.$username);
        }

        $profile = Profile::query()->whereNull('domain')->whereNull('status')->where('username', $username)->firstOrFail();

        return PostCollectionService::response(PostCollectionService::pinnedDocument($profile), $request);
    }

    public function userFollowers(Request $request, $username): JsonResponse
    {
        abort_if(! (bool) config_cache('federation.activitypub.enabled'), 404);
        $id = AccountService::usernameToId($username);
        abort_if(! $id, 404);
        $account = AccountService::get($id);
        abort_if(! $account || ! isset($account['followers_count']), 404);
        $obj = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $request->getUri(),
            'type' => 'OrderedCollection',
            'totalItems' => $account['followers_count'] ?? 0,
        ];

        return response()->json($obj)->header('Content-Type', 'application/activity+json');
    }

    /**
     * FEP-8fcf: partial followers collection of a local actor, limited to the
     * followers hosted by the instance that signed the request.
     */
    public function userFollowersSynchronization(Request $request, $username): JsonResponse
    {
        abort_if(! (bool) config_cache('federation.activitypub.enabled'), 404);
        abort_if(! FollowersSyncService::enabled(), 404);

        $profile = Profile::whereNull('domain')
            ->whereNull('status')
            ->whereUsername($username)
            ->first();
        abort_if(! $profile, 404);

        $signer = ActivityPubSignedFetchService::verify($request);
        abort_if(! $signer, 401);

        $authority = FollowersSyncService::authority($signer->remote_url);
        abort_if(! $authority, 401);

        $items = FollowersSyncService::partialFollowers($profile, $authority);

        $res = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $profile->permalink('/followers_synchronization'),
            'type' => 'OrderedCollection',
            'totalItems' => count($items),
            'orderedItems' => $items,
        ];

        return response()
            ->json($res, 200, [], JSON_UNESCAPED_SLASHES)
            ->header('Content-Type', 'application/activity+json')
            ->header('Cache-Control', 'private, no-store');
    }

    public function blockSynchronization(Request $request): Response|JsonResponse
    {
        abort_if(! BlockSyncService::disclosing(), 404);
        $signer = ActivityPubSignedFetchService::verify($request);
        abort_if(! $signer, 401);
        $authority = FollowersSyncService::authority($signer->remote_url);
        abort_if(! $authority, 401);
        abort_if(! BlockSyncService::isDisclosedPeer($authority), 403);

        $pairs = BlockSyncService::disclosedPairs($authority);
        $digest = BlockSyncService::digest($pairs);
        $etag = '"'.$digest.'"';

        $headers = [
            'Cache-Control' => 'private, no-store',
            'ETag' => $etag,
        ];

        $ifNoneMatch = array_map(
            fn (string $tag) => preg_replace('#^W/#', '', trim($tag)),
            explode(',', (string) $request->headers->get('If-None-Match', ''))
        );

        if (in_array($etag, $ifNoneMatch, true)) {
            return response('', 304, $headers);
        }

        $res = [
            '@context' => [
                'https://www.w3.org/ns/activitystreams',
                [
                    'blockSynchronizationDigest' => BlockSyncService::DIGEST_CONTEXT_TERM,
                ],
            ],
            'id' => BlockSyncService::endpointUrl(),
            'type' => 'OrderedCollection',
            'totalItems' => count($pairs),
            'blockSynchronizationDigest' => $digest,
            'orderedItems' => array_map(fn (array $pair) => [
                'type' => 'Block',
                'actor' => $pair['actor'],
                'object' => $pair['object'],
            ], $pairs),
        ];

        return response()
            ->json($res, 200, $headers, JSON_UNESCAPED_SLASHES)
            ->header('Content-Type', 'application/activity+json');
    }

    public function userFeatureAuthorization(Request $request, $username, $id): JsonResponse
    {
        abort_if(! (bool) config_cache('federation.activitypub.enabled'), 404);
        abort_if(! ctype_digit((string) $id), 404);

        $pid = AccountService::usernameToId($username);
        abort_if(! $pid, 404);

        $auth = FeatureAuthorization::with('profile')
            ->whereProfileId($pid)
            ->find((int) $id);

        abort_if(! $auth || ! $auth->profile || $auth->profile->domain !== null, 404);
        abort_if($auth->isRevoked(), 410);

        return response()
            ->json(FeaturedCollectionService::stampObject($auth), 200, [], JSON_UNESCAPED_SLASHES)
            ->header('Content-Type', 'application/activity+json');
    }

    public function userAnnounceAuthorization(Request $request, string $username, string $id): JsonResponse
    {
        $share = Status::query()->where('type', 'share')->whereNull('uri')->find($id);
        $root = $share?->reblog_of_id ? Status::find($share->reblog_of_id) : null;

        abort_unless($root && $root->scope === 'public' && $share->scope === 'public' && ! $share->local_only
            && GatedInteractionService::selfInteraction($root, (int) $share->profile_id)
            && ! $root->profile->domain && $root->profile->username === $username, 404);
        GatedInteractionService::guard($request, $root);

        return response()->json(GatedInteractionService::announceStamp($share, $root), 200, [], JSON_UNESCAPED_SLASHES)
            ->header('Content-Type', 'application/activity+json')->header('Cache-Control', 'private, no-store');
    }

    public function userQuoteAuthorization(Request $request, $username, $id): JsonResponse
    {
        abort_if(! (bool) config_cache('federation.activitypub.enabled'), 404);
        abort_if(! ctype_digit((string) $id), 404);

        $pid = AccountService::usernameToId($username);
        abort_if(! $pid, 404);

        $auth = QuoteAuthorization::with(['profile', 'status'])
            ->whereProfileId($pid)
            ->find((int) $id);

        abort_if(! $auth || ! $auth->profile || $auth->profile->domain !== null, 404);
        abort_if(! $auth->status || ! QuoteService::isQuotable($auth->status), 404);
        $gated = GatedConversationService::isProtected($auth->status_id);
        if ($gated) {
            GatedInteractionService::guard($request, $auth->status);
            abort_unless((int) $auth->actor_id === (int) $auth->profile_id, 404);
        }
        abort_if($auth->isRevoked(), 410);

        return response()
            ->json(QuoteService::stampObject($auth), 200, $gated ? ['Cache-Control' => 'private, no-store'] : [], JSON_UNESCAPED_SLASHES)
            ->header('Content-Type', 'application/activity+json');
    }
}
