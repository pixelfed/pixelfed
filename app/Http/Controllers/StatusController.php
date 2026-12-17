<?php

namespace App\Http\Controllers;

use App\Models\AccountInterstitial;
use App\Models\Profile;
use App\Models\Status;
use App\Models\StatusView;
use App\Services\AccountService;
use App\Services\ActivityPubSignedFetchService;
use App\Services\Federation\SignedFetchPolicy;
use App\Services\Federation\ThreadCollectionService;
use App\Services\HashidService;
use App\Services\LocalOnlyService;
use App\Services\PublicContentService;
use App\Services\Status\StatusFetcherService;
use App\Services\StatusService;
use App\Services\WebUiMeta;
use App\Services\WebUiUrls;
use App\Transformer\ActivityPub\Verb\Note;
use App\Transformer\ActivityPub\Verb\Question;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use League\Fractal;

class StatusController extends Controller
{
    public function show(Request $request, string $username, string $id): View|JsonResponse|Response
    {
        if ($request->wantsJson() && (bool) config_cache('federation.activitypub.enabled')) {
            return $this->showActivityPub($request, $this->findForActivityPub($request, $username, $id));
        }

        $status = PublicContentService::status($id);
        $matches = $status
            && ($status['local'] ?? false)
            && strcasecmp((string) ($status['account']['username'] ?? ''), $username) === 0
            && (empty($status['in_reply_to_id']) || StatusService::get($status['in_reply_to_id'], false));

        if ($request->user()) {
            return view('webui', $matches ? ['meta' => WebUiMeta::post($status)] : []);
        }

        if (! $matches) {
            return response()->view('webui', ['meta' => WebUiMeta::notFound()], 404);
        }

        return view('webui', ['meta' => WebUiMeta::post($status)]);
    }

    protected function findForActivityPub(Request $request, string $username, string $id): Status
    {
        $statusData = StatusService::get($id, false);

        abort_if(
            ! $statusData ||
                ! isset($statusData['account']['username']) ||
                $statusData['account']['username'] !== $username ||
                isset($statusData['reblog']),
            404
        );

        $user = Profile::whereNull('domain')->whereUsername($username)->firstOrFail();

        if ($user->status !== null) {
            ProfileController::accountCheck($user);
        }

        $status = Status::whereProfileId($user->id)
            ->whereNull('reblog_of_id')
            ->whereIn('scope', ['public', 'unlisted', 'private'])
            ->findOrFail($id);

        abort_if($status->local_only, 404);

        $this->guardStatusVisibility($request, $user, $status);

        abort_unless($status->in_reply_to_id ? $status->parent() : true, 404);

        return $status;
    }

    public function shortcodeRedirect(Request $request, string $id): RedirectResponse
    {
        $hid = HashidService::decode($id);
        abort_if(! $hid, 404);

        return redirect('/i/web/post/'.$hid);
    }

    public function showEmbed(Request $request, string $username, string $id): Response
    {
        if (! (bool) config_cache('instance.embed.post')) {
            return $this->embedRemoved();
        }

        $status = StatusService::get($id);

        if (
            ! $status ||
            ! isset($status['account']['id'], $status['account']['username'], $status['local']) ||
            ! $status['local'] ||
            strtolower($status['account']['username']) !== strtolower($username) ||
            isset($status['account']['moved']['id'])
        ) {
            return $this->embedRemoved(404);
        }

        $profile = AccountService::get($status['account']['id'], true);

        if (
            ! $profile ||
            $profile['locked'] ||
            ! $profile['local'] ||
            ! AccountService::canEmbed($profile['id'])
        ) {
            return $this->embedRemoved();
        }

        if ($this->profileFlaggedAsSpam($profile['id'])) {
            return $this->embedRemoved();
        }

        if (
            intval($status['account']['id']) !== intval($profile['id']) ||
            $status['sensitive'] ||
            $status['visibility'] !== 'public' ||
            ! in_array($status['pf_type'], ['photo', 'photo:album', 'video']) ||
            LocalOnlyService::status($status)
        ) {
            return $this->embedRemoved();
        }

        $showLikes = $request->boolean('likes');
        $showCaption = $request->boolean('caption');
        $layout = $request->input('layout') === 'compact' ? 'compact' : 'full';

        return response(view('status.embed', ['status' => $status, 'showLikes' => $showLikes, 'showCaption' => $showCaption, 'layout' => $layout]))
            ->header('X-Frame-Options', 'ALLOWALL');
    }

    public function showObject(Request $request, string $username, string $id): View|JsonResponse
    {
        abort_unless((bool) config_cache('federation.activitypub.enabled'), 404);

        $user = Profile::whereNull('domain')->whereUsername($username)->firstOrFail();

        if ($user->status !== null) {
            ProfileController::accountCheck($user);
        }

        $status = Status::whereProfileId($user->id)
            ->whereIn('scope', ['public', 'unlisted', 'private'])
            ->findOrFail($id);

        abort_if($status->uri || $status->local_only, 404);

        $this->guardStatusVisibility($request, $user, $status);

        return $this->showActivityPub($request, $status);
    }

    public function replies(Request $request, string $username, string $id): JsonResponse
    {
        $status = $this->collectionStatus($request, $username, $id);
        $base = ThreadCollectionService::repliesUrl($status);
        $cursor = $request->query('min_id');
        $minId = is_string($cursor) && ctype_digit($cursor) ? (int) $cursor : null;
        $result = ThreadCollectionService::repliesPage($status, $minId);

        $page = [
            'id' => $base.'?page=true'.($minId !== null ? '&min_id='.$minId : ''),
            'type' => 'CollectionPage',
            'partOf' => $base,
            'items' => $result['items'],
        ];

        if ($result['next'] !== null) {
            $page['next'] = $base.'?page=true&min_id='.$result['next'];
        }

        if ($request->has('page') || $minId !== null) {
            return $this->collectionJson($page);
        }

        return $this->collectionJson([
            'id' => $base,
            'type' => 'Collection',
            'first' => $page,
        ]);
    }

    public function context(Request $request, string $username, string $id): JsonResponse
    {
        $status = $this->collectionStatus($request, $username, $id);

        abort_if($status->in_reply_to_id, 404);

        $base = ThreadCollectionService::contextUrl($status);
        $items = ThreadCollectionService::contextItems($status);
        $last = max(1, (int) ceil(count($items) / ThreadCollectionService::CONTEXT_PAGE));
        $number = $request->query('page');

        $page = function (int $n) use ($base, $items, $last): array {
            $page = [
                'id' => $base.'?page='.$n,
                'type' => 'OrderedCollectionPage',
                'partOf' => $base,
                'orderedItems' => array_slice($items, ($n - 1) * ThreadCollectionService::CONTEXT_PAGE, ThreadCollectionService::CONTEXT_PAGE),
            ];

            if ($n > 1) {
                $page['prev'] = $base.'?page='.($n - 1);
            }

            if ($n < $last) {
                $page['next'] = $base.'?page='.($n + 1);
            }

            return $page;
        };

        if ($number !== null) {
            abort_unless(is_string($number) && ctype_digit($number) && (int) $number >= 1 && (int) $number <= $last, 404);

            return $this->collectionJson($page((int) $number));
        }

        return $this->collectionJson([
            'id' => $base,
            'type' => 'OrderedCollection',
            'attributedTo' => $status->profile->permalink(),
            'totalItems' => count($items),
            'first' => $page(1),
        ]);
    }

    protected function collectionStatus(Request $request, string $username, string $id): Status
    {
        abort_unless((bool) config_cache('federation.activitypub.enabled') && ctype_digit($id), 404);

        $signer = ActivityPubSignedFetchService::verify($request);

        abort_if(SignedFetchPolicy::serverWide() && ! $signer, 401);

        $retry = ThreadCollectionService::throttle($signer?->domain, $request->ip());

        if ($retry !== null) {
            abort(429, 'Too many requests', ['Retry-After' => (string) $retry]);
        }

        $status = $this->findForActivityPub($request, $username, $id);

        abort_unless(
            in_array($status->scope, ThreadCollectionService::SCOPES, true) && PublicContentService::status($status->id) !== null,
            404
        );

        abort_if($signer && $signer->domain && AccountService::blocksDomain($status->profile_id, $signer->domain), 404);

        return $status;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function collectionJson(array $data): JsonResponse
    {
        return response()->json(
            ['@context' => 'https://www.w3.org/ns/activitystreams', ...$data],
            200,
            ['Content-Type' => 'application/activity+json'],
            JSON_UNESCAPED_SLASHES
        );
    }

    public function showActivityPub(Request $request, Status|array $status): JsonResponse
    {
        $id = $status instanceof Status ? $status->id : $status['id'];

        if ($status instanceof Status && $request->headers->has('signature')) {
            StatusFetcherService::record($status, ActivityPubSignedFetchService::verify($request));
        }

        return response()->json(
            $this->activityPubObject($id),
            200,
            ['Content-Type' => 'application/activity+json'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        );
    }

    public function edit(Request $request, string $username, string $id): RedirectResponse
    {
        $this->authCheck();

        $status = Status::whereProfileId($request->user()->profile_id)->findOrFail($id);
        $url = WebUiUrls::postById($status->id);

        abort_unless($url, 404);

        return redirect($url.'?edit=1');
    }

    public function storeView(Request $request): JsonResponse
    {
        $this->authCheck();

        $views = $request->input('_v');

        if (empty($views) || ! is_array($views)) {
            return response()->json(0);
        }

        $pid = $request->user()->profile_id;

        Cache::forget('profile:home-timeline-cursor:'.$request->user()->id);

        $rows = collect($views)
            ->filter(fn ($view): bool => is_array($view)
                && isset($view['sid'], $view['pid'])
                && is_numeric($view['sid'])
                && is_numeric($view['pid']))
            ->map(fn ($view): array => [
                'status_id' => (int) $view['sid'],
                'status_profile_id' => (int) $view['pid'],
                'profile_id' => $pid,
            ])
            ->unique('status_id')
            ->take(100)
            ->values();

        if ($rows->isEmpty()) {
            return response()->json(0);
        }

        $seen = StatusView::whereProfileId($pid)
            ->whereIn('status_id', $rows->pluck('status_id'))
            ->pluck('status_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $rows->reject(fn ($row): bool => in_array($row['status_id'], $seen, true))
            ->each(fn ($row) => StatusView::create($row));

        return response()->json(1);
    }

    public static function mimeTypeCheck($mimes): string
    {
        $allowed = explode(',', (string) config_cache('pixelfed.media_types'));

        if (! in_array('image/jpg', $allowed)) {
            $allowed[] = 'image/jpg';
        }

        $photos = 0;
        $videos = 0;

        foreach ($mimes as $mime) {
            if (! in_array($mime, $allowed) && $mime !== 'video/mp4') {
                continue;
            }
            if (str_starts_with($mime, 'image/')) {
                $photos++;
            }
            if (str_starts_with($mime, 'video/')) {
                $videos++;
            }
        }

        return match (true) {
            $photos === 1 && $videos === 0 => 'photo',
            $videos === 1 && $photos === 0 => 'video',
            $photos > 1 && $videos === 0 => 'photo:album',
            $videos > 1 && $photos === 0 => 'video:album',
            $photos >= 1 && $videos >= 1 => 'photo:video:album',
            default => 'text',
        };
    }

    protected function guardStatusVisibility(Request $request, Profile $owner, Status $status): void
    {
        $viewer = $request->user();

        if ($status->scope === 'private' || $owner->is_private) {
            abort_if(! $viewer, 404);

            $viewerProfile = $viewer->profile;

            $isOwner = $viewerProfile->id === $owner->id;
            $isAdmin = (bool) $viewer->is_admin;
            $isFollower = $owner->followedBy($viewerProfile);

            abort_if(! $isOwner && ! $isAdmin && ! $isFollower, 404);
        }

        if ($status->type === 'archived') {
            abort_if(! $viewer || $viewer->profile_id !== $status->profile_id, 404);
        }
    }

    protected function activityPubObject(int|string $id): array
    {
        $key = 'pf:status:ap:v1:sid:'.$id;
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $status = Status::findOrFail($id);
        $object = $status->type === 'poll' ? new Question : new Note;
        $fractal = new Fractal\Manager;
        $resource = new Fractal\Resource\Item($status, $object);
        $data = $fractal->createData($resource)->toArray()['data'];

        Cache::put($key, $data, 3600);

        return $data;
    }

    protected function profileFlaggedAsSpam(int|string $profileId): bool
    {
        return (bool) Cache::remember('profile:ai-check:spam-login:'.$profileId, 3600, function () use ($profileId) {
            $profile = Profile::find($profileId);

            if (! $profile) {
                return true;
            }

            return AccountInterstitial::whereUserId($profile->user_id)
                ->where('is_spam', 1)
                ->exists();
        });
    }

    protected function embedRemoved(int $code = 200): Response
    {
        return response(view('status.embed-removed'), $code)
            ->header('X-Frame-Options', 'ALLOWALL');
    }

    protected function authCheck(): void
    {
        abort_if(! request()->user(), 403);
    }
}
