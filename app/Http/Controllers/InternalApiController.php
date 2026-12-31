<?php

namespace App\Http\Controllers;

use App\Jobs\ModPipeline\HandleSpammerPipeline;
use App\Models\AccountInterstitial;
use App\Models\Bookmark;
use App\Models\DiscoverCategory;
use App\Models\Status;
use App\Models\User;
use App\Services\BookmarkService;
use App\Services\DiscoverService;
use App\Services\FollowerService;
use App\Services\ModLogService;
use App\Services\NetworkTimelineService;
use App\Services\PublicTimelineService;
use App\Services\StatusService; // StatusMediaContainerTransformer,
use App\Services\UserFilterService;
use App\Transformer\Api\StatusTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use League\Fractal;
use League\Fractal\Serializer\ArraySerializer;

class InternalApiController extends Controller
{
    protected $fractal;

    public function __construct()
    {
        $this->middleware('auth');
        $this->fractal = new Fractal\Manager;
        $this->fractal->setSerializer(new ArraySerializer);
    }

    // deprecated v2 compose api
    // deprecated
    public function discover(Request $request): void {}

    public function discoverPosts(Request $request): JsonResponse
    {
        $pid = $request->user()->profile_id;
        $filters = UserFilterService::filters($pid);
        $forYou = DiscoverService::getForYou();
        $posts = $forYou->take(50)->map(function ($post) {
            return StatusService::get($post);
        })
            ->filter(function ($post) use ($filters, $pid) {
                return $post &&
                    isset($post['account']) &&
                    isset($post['account']['id']) &&
                    ! in_array($post['account']['id'], $filters) &&
                    ! StatusService::behindPrivateAccount($post, (int) $pid);
            })
            ->take(12)
            ->values();

        return response()->json(['posts' => $posts]);
    }

    public function statusReplies(Request $request, int $id): JsonResponse
    {
        $this->validate($request, [
            'limit' => 'nullable|int|min:1|max:6',
        ]);
        $user = $request->user();
        $parent = Status::whereScope('public')->findOrFail($id);
        $limit = $request->input('limit') ?? 3;
        $children = Status::whereInReplyToId($parent->id)
            ->orderBy('created_at', 'desc')
            ->take($limit * 3)
            ->get()
            ->filter(function ($s) use ($user) {
                if (in_array($s->scope, ['public', 'unlisted'])) {
                    return true;
                }
                if ($s->scope === 'private') {
                    return $user && ($s->profile_id === $user->profile_id
                        || FollowerService::follows($user->profile_id, $s->profile_id));
                }

                return false;
            })->take($limit);
        $resource = new Fractal\Resource\Collection($children, new StatusTransformer);
        $res = $this->fractal->createData($resource)->toArray();

        return response()->json($res);
    }

    public function discoverCategories(Request $request): JsonResponse
    {
        $categories = DiscoverCategory::whereActive(true)->orderBy('order')->take(10)->get();
        $res = $categories->map(function ($item) {
            return [
                'name' => $item->name,
                'url' => $item->url(),
                'thumb' => $item->thumb(),
            ];
        });

        return response()->json($res);
    }

    public function modAction(Request $request): array
    {
        abort_unless($request->user()->is_admin, 400);
        $this->validate($request, [
            'action' => [
                'required',
                'string',
                Rule::in([
                    'addcw',
                    'remcw',
                    'unlist',
                    'spammer',
                ]),
            ],
            'item_id' => 'required|integer|min:1',
            'item_type' => [
                'required',
                'string',
                Rule::in(['profile', 'status']),
            ],
        ]);

        $action = $request->input('action');
        $item_id = $request->input('item_id');
        $item_type = $request->input('item_type');

        $status = Status::findOrFail($item_id);
        $author = User::whereProfileId($status->profile_id)->first();
        abort_if($author && $author->is_admin, 422, 'Cannot moderate administrator accounts');

        switch ($action) {
            case 'addcw':
                $status->is_nsfw = true;
                $status->save();
                ModLogService::boot()
                    ->user($request->user())
                    ->objectUid($status->profile->user_id)
                    ->objectId($status->id)
                    ->objectType('App\Status::class')
                    ->action('admin.status.moderate')
                    ->metadata([
                        'action' => 'cw',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();

                if ($status->uri == null) {
                    AccountInterstitial::createFromStatus($status, 'post.cw', 'account.moderation.post.cw');
                }
                break;

            case 'remcw':
                $status->is_nsfw = false;
                $status->save();
                ModLogService::boot()
                    ->user($request->user())
                    ->objectUid($status->profile->user_id)
                    ->objectId($status->id)
                    ->objectType('App\Status::class')
                    ->action('admin.status.moderate')
                    ->metadata([
                        'action' => 'remove_cw',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();
                if ($status->uri == null) {
                    AccountInterstitial::whereUserId($status->profile->user_id)
                        ->whereType('post.cw')
                        ->whereItemId($status->id)
                        ->whereItemType(Status::class)
                        ->delete();
                }

                StatusService::del($status->id);

                if ($status->scope === 'public' && $status->in_reply_to_id == null && $status->reblog_of_id == null) {
                    if ($status->uri) {
                        NetworkTimelineService::add($status->id);
                    } else {
                        PublicTimelineService::add($status->id);
                    }
                }

                return ['msg' => 200];

            case 'unlist':
                if ($status->scope === 'public') {
                    $status->scope = $status->visibility = 'unlisted';
                    $status->save();
                }

                PublicTimelineService::del($status->id);
                ModLogService::boot()
                    ->user($request->user())
                    ->objectUid($status->profile->user_id)
                    ->objectId($status->id)
                    ->objectType('App\Status::class')
                    ->action('admin.status.moderate')
                    ->metadata([
                        'action' => 'unlist',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();

                if ($status->uri == null) {
                    AccountInterstitial::createFromStatus($status, 'post.unlist', 'account.moderation.post.unlist');
                }
                break;

            case 'spammer':
                HandleSpammerPipeline::dispatch($status->profile);
                ModLogService::boot()
                    ->user($request->user())
                    ->objectUid($status->profile->user_id)
                    ->objectId($status->id)
                    ->objectType('App\User::class')
                    ->action('admin.status.moderate')
                    ->metadata([
                        'action' => 'spammer',
                        'message' => 'Success!',
                    ])
                    ->accessLevel('admin')
                    ->save();
                break;
        }

        StatusService::del($status->id, true);

        return ['msg' => 200];
    }

    public function composePost(Request $request): void
    {
        abort(400, 'Endpoint deprecated');
    }

    public function bookmarks(Request $request): JsonResponse
    {
        $pid = $request->user()->profile_id;
        $res = Bookmark::whereProfileId($pid)
            ->orderByDesc('created_at')
            ->simplePaginate(10)
            ->map(function ($bookmark) use ($pid) {
                $status = StatusService::get($bookmark->status_id, false, false, $pid);
                if (! $status || ! StatusService::canView($status, (int) $pid)) {
                    return false;
                }
                $status['bookmarked_at'] = str_replace('+00:00', 'Z', $bookmark->created_at->format(DATE_RFC3339_EXTENDED));

                if ($status) {
                    BookmarkService::add($pid, $status['id']);
                }

                return $status;
            })
            ->filter(function ($bookmark) {
                return $bookmark && isset($bookmark['id']);
            })
            ->values();

        return response()->json($res);
    }

    public function remoteProfile(Request $request, $id): RedirectResponse
    {
        return redirect('/i/web/profile/'.$id);
    }

    public function remoteStatus(Request $request, $profileId, $statusId): RedirectResponse
    {
        return redirect('/i/web/post/'.$statusId);
    }
}
