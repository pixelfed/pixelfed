<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Profile;
use App\Models\User;
use App\Services\Admin\AccountContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountContentController extends AdminApiController
{
    public function local(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.view');
        [$profile, $user] = $this->localAccount($id);

        return $this->index($request, $actor, $profile, $user);
    }

    public function remote(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.view');

        return $this->index($request, $actor, $this->remoteProfile($id), null);
    }

    public function localBulk(Request $request, $id): JsonResponse
    {
        $actor = $this->staffAny($request, ['posts', 'groups', 'stories'], true);
        [$profile] = $this->localAccount($id);

        return $this->bulk($request, $actor, $profile);
    }

    public function remoteBulk(Request $request, $id): JsonResponse
    {
        $actor = $this->staffAny($request, ['posts', 'groups', 'stories'], true);

        return $this->bulk($request, $actor, $this->remoteProfile($id));
    }

    protected function index(Request $request, User $actor, Profile $profile, ?User $user): JsonResponse
    {
        $data = $request->validate([
            'type' => ['sometimes', Rule::in(AccountContentService::TYPES)],
            'filters' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[a-z,]*$/'],
            'q' => 'sometimes|nullable|string|max:100',
            'since' => ['sometimes', 'nullable', Rule::in(array_keys(AccountContentService::SINCE))],
            'cursor' => 'sometimes|nullable|string|max:600',
        ]);

        $filters = array_values(array_intersect(
            AccountContentService::FILTERS,
            explode(',', (string) ($data['filters'] ?? ''))
        ));

        $page = AccountContentService::page(
            $profile,
            $actor,
            $data['type'] ?? 'all',
            $filters,
            trim((string) ($data['q'] ?? '')),
            $data['since'] ?? null,
            $data['cursor'] ?? null,
        );

        return $this->json([
            'account' => AccountContentService::header($profile, $user),
            'counts' => AccountContentService::counts($profile),
            'data' => $page['data'],
            'meta' => [
                'next_cursor' => $page['next_cursor'],
                'per_page' => AccountContentService::PER_PAGE,
            ],
        ]);
    }

    protected function bulk(Request $request, User $actor, Profile $profile): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(AccountContentService::ACTIONS)],
            'items' => 'required|array|min:1|max:'.AccountContentService::BULK_MAX,
            'items.*' => ['required', 'string', 'regex:/^(s|gp|gc|st):\d{1,20}$/'],
        ]);

        if (AccountContentService::isProtected($profile)) {
            return $this->json(['message' => 'Posts by admins cannot be moderated here.'], 422);
        }

        return $this->json(AccountContentService::bulk($profile, $actor, $data['action'], array_values($data['items'])));
    }

    /**
     * @return array{0: Profile, 1: User}
     */
    protected function localAccount($id): array
    {
        abort_unless(is_numeric($id), 404);

        $user = User::query()->findOrFail((int) $id);
        $profile = $user->profile_id ? Profile::query()->find($user->profile_id) : null;

        abort_unless($profile, 404);

        return [$profile, $user];
    }

    protected function remoteProfile($id): Profile
    {
        abort_unless(is_numeric($id), 404);

        $profile = Profile::query()->findOrFail((int) $id);

        abort_if($profile->domain === null || $profile->private_key !== null, 404);
        abort_if($profile->status === 'delete', 404);

        return $profile;
    }
}
