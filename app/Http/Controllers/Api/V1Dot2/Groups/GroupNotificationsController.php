<?php

namespace App\Http\Controllers\Api\V1Dot2\Groups;

use App\Models\CustomEmoji;
use App\Models\GroupMember;
use App\Models\GroupNotificationMute;
use App\Models\GroupPost;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupNotificationPreferences;
use App\Services\Groups\GroupNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GroupNotificationsController extends GroupsApiController
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $this->validatePage($request, [
            'kind' => ['sometimes', 'nullable', Rule::in(array_keys(GroupNotificationService::KINDS))],
            'group_id' => 'sometimes|nullable|integer|min:1',
        ]);

        $page = GroupNotificationService::query(
            (int) $user->profile_id,
            $request->input('kind'),
            $request->filled('group_id') ? (int) $request->input('group_id') : null
        )
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 20));

        return $this->respond(GroupNotificationService::present($page->items()), $this->cursor($page));
    }

    public function read(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $updated = GroupNotificationService::query((int) $user->profile_id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['updated' => $updated]);
    }

    public function counts(Request $request): JsonResponse
    {
        $user = $this->viewer($request);

        return response()->json(GroupNotificationService::counts((int) $user->profile_id));
    }

    public function summary(Request $request): JsonResponse
    {
        $user = $this->viewer($request);

        return response()->json(GroupNotificationService::summary((int) $user->profile_id));
    }

    public function settings(Request $request): JsonResponse
    {
        $user = $this->viewer($request);

        return response()->json($this->formatSettings((int) $user->profile_id));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $this->validate($request, [
            'types' => 'sometimes|array',
            'types.*' => 'boolean',
            'like_mode' => ['sometimes', Rule::in(GroupNotificationPreferences::LIKE_MODES)],
        ]);

        $types = collect((array) $request->input('types', []))
            ->only(GroupNotificationPreferences::TYPES)
            ->map(fn ($value) => filter_var($value, FILTER_VALIDATE_BOOLEAN))
            ->all();

        GroupNotificationPreferences::update((int) $user->profile_id, $types, $request->input('like_mode'));

        return response()->json($this->formatSettings((int) $user->profile_id));
    }

    public function group(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request);
        $group = $this->joined($id, $user);

        return response()->json($this->formatGroup((int) $user->profile_id, (int) $group->id));
    }

    public function updateGroup(Request $request, $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->joined($id, $user);

        $this->validate($request, [
            'level' => ['required', Rule::in(GroupNotificationPreferences::LEVELS)],
            'types' => 'sometimes|array',
            'types.*' => 'boolean',
        ]);

        $member = GroupMember::query()
            ->where('group_id', $group->id)
            ->where('profile_id', $user->profile_id)
            ->where('join_request', false)
            ->firstOrFail();

        $types = collect((array) $request->input('types', []))
            ->only(GroupNotificationPreferences::GROUP_TYPES)
            ->map(fn ($value) => filter_var($value, FILTER_VALIDATE_BOOLEAN))
            ->all();

        GroupNotificationPreferences::setGroup($member, (string) $request->input('level'), $types);

        return response()->json($this->formatGroup((int) $user->profile_id, (int) $group->id));
    }

    public function mutes(Request $request): JsonResponse
    {
        $user = $this->viewer($request);
        $this->validatePage($request);

        $page = GroupNotificationMute::query()
            ->where('profile_id', $user->profile_id)
            ->orderByDesc('id')
            ->cursorPaginate($this->limit($request, 20));

        $posts = GroupPost::query()->whereIn('id', collect($page->items())->pluck('post_id')->all())->get()->keyBy('id');

        $data = collect($page->items())
            ->map(function (GroupNotificationMute $mute) use ($posts) {
                $post = $posts->get($mute->post_id);
                $group = $post ? GroupApiService::group((int) $post->group_id) : null;

                if (! $post || ! $group) {
                    return null;
                }

                $plain = GroupApiService::plain($post->title ?: $post->caption);

                return [
                    'id' => (string) $mute->id,
                    'post_id' => (string) $post->id,
                    'group' => GroupApiService::groupSummary($group),
                    'excerpt' => $plain ? Str::limit(preg_replace('/\s+/', ' ', $plain), 120) : null,
                    'emojis' => $plain ? CustomEmoji::scan($plain, false, CustomEmoji::domainFor($post->profile_id)) : [],
                    'created_at' => $mute->created_at?->toAtomString(),
                ];
            })
            ->filter()
            ->values()
            ->all();

        return $this->respond($data, $this->cursor($page));
    }

    public function mute(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->readable($id, $user);
        $post = $this->findPost($group, $postId);

        GroupNotificationMute::query()->firstOrCreate(
            ['profile_id' => $user->profile_id, 'post_id' => $post->id],
            ['group_id' => $group->id]
        );

        return response()->json(['post_id' => (string) $post->id, 'muted' => true]);
    }

    public function unmute(Request $request, $id, $postId): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $group = $this->viewable($id, $user);

        abort_unless(is_numeric($postId), 404, 'Record not found');

        GroupNotificationMute::query()
            ->where('profile_id', $user->profile_id)
            ->where('group_id', $group->id)
            ->where('post_id', (int) $postId)
            ->delete();

        return response()->json(['post_id' => (string) $postId, 'muted' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatSettings(int $profileId): array
    {
        $summary = GroupNotificationService::summary($profileId);
        $members = GroupMember::query()
            ->where('profile_id', $profileId)
            ->where('join_request', false)
            ->whereIn('group_id', collect($summary['groups'])->pluck('group.id')->all())
            ->get(['id', 'group_id', 'notify_level', 'notify_types'])
            ->keyBy('group_id');

        return [
            'types' => GroupNotificationPreferences::defaults($profileId),
            'like_mode' => GroupNotificationPreferences::likeMode($profileId),
            'staff' => $summary['staff'],
            'groups' => collect($summary['groups'])
                ->map(function (array $item) use ($members, $profileId) {
                    $member = $members->get((int) $item['group']['id']);
                    $types = GroupNotificationPreferences::groupTypes($profileId, $item['level'], $member?->notify_types);

                    return $item + ['types' => $types];
                })
                ->sortBy(fn (array $item) => mb_strtolower((string) $item['group']['name']))
                ->values()
                ->all(),
            'muted_posts' => GroupNotificationMute::query()->where('profile_id', $profileId)->count(),
        ];
    }

    /**
     * @return array{level: string, types: array<string, bool>, muted_posts: int}
     */
    protected function formatGroup(int $profileId, int $groupId): array
    {
        return GroupNotificationPreferences::forGroup($profileId, $groupId) + [
            'muted_posts' => GroupNotificationMute::query()->where('profile_id', $profileId)->where('group_id', $groupId)->count(),
        ];
    }
}
