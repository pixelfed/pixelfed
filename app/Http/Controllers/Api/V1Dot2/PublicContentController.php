<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Services\AdminShadowFilterService;
use App\Services\CircleService;
use App\Services\GatedConversationService;
use App\Services\HashtagService;
use App\Services\LandingContentService;
use App\Services\PublicContentService;
use App\Services\RemoteVideos\RemoteVideoChannelService;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Services\SensitiveProfileService;
use App\Services\WebUiUrls;
use App\Support\CursorToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PublicContentController extends Controller
{
    public const TAG_SCAN_LIMIT = 100;

    public function landing(): JsonResponse
    {
        $this->guard();

        return $this->json(LandingContentService::payload());
    }

    public function accountStatuses(Request $request, string $id): JsonResponse
    {
        $this->guard();

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:40',
            'max_id' => 'sometimes|integer|min:1|max:'.PHP_INT_MAX,
            'only_media' => 'sometimes|boolean',
            'only_reposts' => 'sometimes|boolean',
            'exclude_replies' => 'sometimes|boolean',
        ]);

        $account = PublicContentService::account($id);

        abort_unless($account, 404, 'Record not found');

        if (! PublicContentService::accountIsOpen($account)) {
            return $this->json([]);
        }

        $limit = (int) $request->input('limit', 20);
        $reposts = $request->boolean('only_reposts');
        $onlyMedia = $request->boolean('only_media');
        $excludeReplies = $request->boolean('exclude_replies');

        $query = Status::query()
            ->select('id')
            ->when(
                RemoteVideoChannelService::isChannel($account['id']),
                fn ($q) => $q->whereIn('id', RemoteVideoChannelService::statusIds($account['id'])),
                fn ($q) => $q->where('profile_id', $account['id'])
            )
            ->whereIn('scope', ['public', 'unlisted'])
            ->when($request->filled('max_id'), fn ($q) => $q->where('id', '<', $request->input('max_id')));

        if ($reposts) {
            $query->whereNotNull('reblog_of_id')->where('type', 'share');
        } else {
            $query->whereNull('reblog_of_id')
                ->when($onlyMedia, fn ($q) => $q->whereIn('type', PublicContentService::MEDIA_TYPES))
                ->when($excludeReplies, fn ($q) => $q->whereNull('in_reply_to_id'));
        }

        $ids = $query->orderByDesc('id')->limit($limit)->pluck('id');

        $data = $ids
            ->map(fn ($sid) => $reposts ? PublicContentService::share($sid) : PublicContentService::status($sid))
            ->filter()
            ->values()
            ->all();

        $headers = [];

        if ($ids->count() >= $limit && $ids->isNotEmpty()) {
            $params = array_filter([
                'limit' => $limit,
                'only_media' => $onlyMedia ? 1 : null,
                'only_reposts' => $reposts ? 1 : null,
                'exclude_replies' => $excludeReplies ? 1 : null,
                'max_id' => (string) $ids->last(),
            ], fn ($value) => $value !== null);

            $headers['Link'] = '<'.$request->url().'?'.http_build_query($params).'>; rel="next"';
        }

        return $this->json($data, 200, $headers);
    }

    public function status(string $id): JsonResponse
    {
        $this->guard();

        $status = PublicContentService::status($id) ?? $this->sensitive($id) ?? CircleService::viewable($id, null);

        abort_unless((bool) $status, 404, 'Record not found');

        return $this->json($status);
    }

    public function context(string $id): JsonResponse
    {
        $this->guard();

        $status = PublicContentService::status($id) ?? $this->sensitive($id) ?? CircleService::viewable($id, null);

        abort_unless((bool) $status, 404, 'Record not found');

        $scopes = GatedConversationService::isProtected($status['id'])
            ? ['public', 'unlisted', GatedConversationService::SCOPE]
            : ['public', 'unlisted'];

        $direct = Status::query()
            ->where('in_reply_to_id', $status['id'])
            ->whereIn('scope', $scopes)
            ->orderBy('id')
            ->limit(40)
            ->pluck('id');

        $nested = $direct->isEmpty() ? collect() : Status::query()
            ->whereIn('in_reply_to_id', $direct->all())
            ->whereIn('scope', $scopes)
            ->orderBy('id')
            ->limit(100)
            ->pluck('id');

        $descendants = $direct->merge($nested)
            ->map(fn ($sid) => PublicContentService::status($sid) ?? GatedConversationService::viewableComment($sid, null))
            ->filter()
            ->values()
            ->all();

        return $this->json([
            'ancestors' => [],
            'descendants' => $descendants,
        ]);
    }

    public function tag(string $name): JsonResponse
    {
        $this->guard();

        $tag = PublicContentService::hashtag($name);
        $label = $tag->name ?? ltrim(trim($name), '#');

        return $this->json([
            'name' => $label,
            'url' => config('app.url').WebUiUrls::tag($label),
            'history' => [],
            'following' => false,
            'count' => $tag ? (int) HashtagService::count($tag->id) : 0,
            'public' => PublicContentService::tagsArePublic(),
        ]);
    }

    public function tagStatuses(Request $request, string $name): JsonResponse
    {
        $this->guard();

        abort_unless(PublicContentService::tagsArePublic(), 403, 'Log in to see posts with this tag');

        $this->validate($request, [
            'limit' => 'sometimes|integer|min:1|max:40',
            'cursor' => 'sometimes|string|max:1000',
            'only_media' => 'sometimes|boolean',
            'hide_sensitive' => 'sometimes|boolean',
        ]);

        $onlyMedia = $request->boolean('only_media', true);
        $hideSensitive = $request->boolean('hide_sensitive');
        $tag = PublicContentService::hashtag($name);

        if (! $tag) {
            return $this->json([]);
        }

        $limit = (int) $request->input('limit', 24);
        $maxPages = (int) config('instance.timeline.tag.max_pages', 10);
        $ctx = hash('sha256', 'public|tag-timeline|hashtag:'.$tag->id.'|limit:'.$limit.($onlyMedia ? '' : '|all').($hideSensitive ? '|safe' : ''));
        $hops = 0;
        $boundary = null;

        if ($request->filled('cursor')) {
            ['cursor' => $decoded, 'hops' => $hops] = CursorToken::decode((string) $request->input('cursor'), $ctx);

            if ($hops >= $maxPages || ! ctype_digit($decoded)) {
                return $this->json([]);
            }

            $boundary = (int) $decoded;
        }

        $hidden = AdminShadowFilterService::getHideFromPublicFeedsList();

        $ids = StatusHashtag::query()
            ->where('hashtag_id', $tag->id)
            ->where('status_visibility', 'public')
            ->when($boundary, fn ($q) => $q->where('status_id', '<', $boundary))
            ->when($hidden, fn ($q) => $q->whereNotIn('profile_id', $hidden))
            ->orderByDesc('status_id')
            ->limit(self::TAG_SCAN_LIMIT)
            ->pluck('status_id');

        $data = [];
        $last = null;

        foreach ($ids as $sid) {
            $last = $sid;
            $status = PublicContentService::status($sid);

            if (! $status || $status['visibility'] !== 'public' || ($onlyMedia && empty($status['media_attachments']) && ! RemoteVideoService::isVideoStatus($status))) {
                continue;
            }

            if ($hideSensitive && ! empty($status['sensitive'])) {
                continue;
            }

            $data[] = $status;

            if (count($data) >= $limit) {
                break;
            }
        }

        $headers = [];
        $hasMore = count($data) >= $limit || $ids->count() >= self::TAG_SCAN_LIMIT;

        if ($hasMore && $last && ($hops + 1) < $maxPages) {
            $token = CursorToken::encode((string) $last, $ctx, $hops + 1, (int) config('instance.timeline.tag.cursor_ttl', 3600));
            $query = $onlyMedia ? ['limit' => $limit, 'cursor' => $token] : ['limit' => $limit, 'only_media' => 0, 'cursor' => $token];
            if ($hideSensitive) {
                $query['hide_sensitive'] = 1;
            }
            $headers['Link'] = '<'.$request->url().'?'.http_build_query($query).'>; rel="next"';
        }

        return $this->json($data, 200, $headers);
    }

    protected function sensitive(string $id): ?array
    {
        $status = PublicContentService::status($id, false);

        if ($status) {
            SensitiveProfileService::abortForGuest(Auth::user() ?? Auth::guard('api')->user(), $status['account']['id'], $status['account']['acct'] ?? null);
        }

        return $status;
    }

    protected function guard(): void
    {
        abort_if(PublicContentService::restricted() && ! Auth::check() && ! Auth::guard('api')->check(), 403, 'This server requires an account');
    }

    /**
     * @param  array<string, string>  $headers
     */
    protected function json(mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        return response()->json($data, $status, $headers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
