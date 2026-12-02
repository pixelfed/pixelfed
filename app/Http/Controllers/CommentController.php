<?php

namespace App\Http\Controllers;

use App\Jobs\CommentPipeline\CommentPipeline;
use App\Jobs\StatusPipeline\NewStatusPipeline;
use App\Models\Profile;
use App\Models\Status;
use App\Models\UserFilter;
use App\Services\FollowerService;
use App\Services\MemberRoleService;
use App\Services\StatusService;
use App\Services\UserRoleService;
use App\Services\WebUiUrls;
use App\Transformer\Api\StatusTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use League\Fractal;
use League\Fractal\Serializer\ArraySerializer;
use Purify;

class CommentController extends Controller
{
    public function showAll(Request $request, string $username, string $id): RedirectResponse
    {
        $url = WebUiUrls::postById($id);

        abort_unless($url, 404);

        return redirect($url);
    }

    public function store(Request $request)
    {
        if (! $request->user()) {
            abort(403);
        }
        $this->validate($request, [
            'item' => 'required|integer|min:1',
            'comment' => 'required|string|max:'.config_cache('pixelfed.max_caption_length'),
            'sensitive' => 'nullable|boolean',
        ]);
        $comment = $request->input('comment');
        $statusId = $request->input('item');
        $nsfw = $request->input('sensitive', false);

        $user = $request->user();
        abort_if(UserRoleService::denies($user, 'can-comment'), 403, 'Invalid permissions for this action');
        abort_if(UserRoleService::denies($user, 'can-post-links') && MemberRoleService::hasLinks($comment), 422, MemberRoleService::LINKS_MESSAGE);
        $profile = $user->profile;
        $status = Status::findOrFail($statusId);

        abort_if($status->comments_disabled == true, 404);
        abort_if($status->scope === 'direct', 404);

        if ($status->scope === 'private' && $status->profile_id !== $profile->id) {
            abort_if(! FollowerService::follows($profile->id, $status->profile_id), 404);
        }

        $filtered = UserFilter::whereUserId($status->profile_id)
            ->whereIn('filterable_type', ['App\Profile', Profile::class])
            ->whereIn('filter_type', ['block'])
            ->whereFilterableId($profile->id)
            ->exists();

        if ($filtered == true) {
            return null;
        }

        $reply = DB::transaction(function () use ($comment, $status, $profile, $nsfw) {
            // Determine the replier's preferred scope
            $replierScope = $profile->is_private == true ? 'private' : 'public';

            // Enforce that reply cannot be more visible than parent
            $parentScope = $status->scope ?? $status->visibility;

            // Apply visibility constraint: reply should be at most as visible as parent
            if ($parentScope === 'private' || $parentScope === 'direct') {
                $scope = 'private';
            } elseif ($parentScope === 'unlisted') {
                $scope = $replierScope === 'private' ? 'private' : 'unlisted';
            } else {
                // Parent is public, use replier's preference
                $scope = $replierScope;
            }

            $reply = new Status;
            $reply->profile_id = $profile->id;
            $reply->is_nsfw = $nsfw;
            $reply->caption = Purify::clean($comment);
            $reply->rendered = '';
            $reply->in_reply_to_id = $status->id;
            $reply->in_reply_to_profile_id = $status->profile_id;
            $reply->scope = $scope;
            $reply->visibility = $scope;
            $reply->save();

            return $reply;
        });

        StatusService::del($status->id);
        NewStatusPipeline::dispatch($reply);
        CommentPipeline::dispatch($status, $reply);

        if ($request->ajax()) {
            $fractal = new Fractal\Manager;
            $fractal->setSerializer(new ArraySerializer);
            $entity = new Fractal\Resource\Item($reply, new StatusTransformer);
            $entity = $fractal->createData($entity)->toArray();

            return [
                'code' => 200,
                'msg' => 'Comment saved',
                'username' => $profile->username,
                'url' => $reply->url(),
                'profile' => $profile->url(),
                'comment' => $reply->caption,
                'entity' => $entity,
            ];
        }

        return redirect($status->url());
    }
}
