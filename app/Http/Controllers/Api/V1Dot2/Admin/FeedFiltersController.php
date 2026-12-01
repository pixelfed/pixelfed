<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\AdminShadowFilter;
use App\Models\Profile;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Admin\FeedFilterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedFiltersController extends AdminApiController
{
    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'users.act');

        $filters = AdminShadowFilter::query()
            ->whereIn('item_type', [Profile::class, 'App\Profile'])
            ->where('active', true)
            ->where('hide_from_public_feeds', true)
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        $profiles = Profile::query()->whereIn('id', $filters->pluck('item_id')->all() ?: [0])->get()->keyBy('id');

        return $this->json([
            'data' => $filters
                ->filter(fn (AdminShadowFilter $filter) => $profiles->has($filter->item_id))
                ->map(fn (AdminShadowFilter $filter) => $this->present($filter, $profiles[$filter->item_id]))
                ->values()
                ->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $data = $request->validate([
            'account' => 'required|string|max:255',
            'note' => 'sometimes|nullable|string|max:500',
        ]);

        $handle = ltrim(trim($data['account']), '@');

        if (preg_match('#^https?://#i', $handle)) {
            $profile = Profile::query()->where('remote_url', $handle)->first();
        } else {
            $profile = Profile::query()->where('username', $handle)->first();
        }

        abort_unless($profile, 422, 'Nobody called @'.$handle.' is known here. For remote accounts use user@server.');

        $user = $profile->user_id ? User::query()->find($profile->user_id) : null;

        abort_if($user && $user->is_admin, 422, 'Admins can\'t be hidden from feeds.');
        abort_if($user && $user->id === $actor->id, 422, 'You can\'t hide your own account.');

        $filter = FeedFilterService::hide($profile, (int) $actor->profile_id, $data['note'] ?? null);

        $this->audit($actor, 'user.feed_hide', 'profile', (int) $profile->id, ['account' => $profile->username, 'note' => $data['note'] ?? null]);

        return $this->json($this->present($filter, $profile), 201);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $filter = AdminShadowFilter::query()->findOrFail((int) $id);
        $profile = Profile::query()->find($filter->item_id);

        if ($profile) {
            FeedFilterService::show($profile);
        } else {
            $filter->delete();
        }

        $this->audit($actor, 'user.feed_show', 'profile', (int) $filter->item_id, ['account' => $profile?->username]);

        return $this->json(['removed' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AdminShadowFilter $filter, Profile $profile): array
    {
        $account = AccountService::get((int) $profile->id, true);

        return [
            'id' => (string) $filter->id,
            'profile_id' => (string) $profile->id,
            'user_id' => $profile->user_id ? (string) $profile->user_id : null,
            'acct' => (string) $profile->username,
            'avatar' => is_array($account) ? ($account['avatar'] ?? null) : null,
            'local' => $profile->domain === null,
            'note' => $filter->note,
            'created_at' => $filter->created_at?->toIso8601String(),
        ];
    }
}
