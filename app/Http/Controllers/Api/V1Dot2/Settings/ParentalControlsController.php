<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Jobs\ParentalControlsPipeline\DispatchChildInvitePipeline;
use App\Models\ParentalControls;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserRoles;
use App\Services\AccountService;
use App\Services\UserRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ParentalControlsController extends BaseSettingsController
{
    public const PERMISSIONS = [
        'post',
        'comment',
        'like',
        'share',
        'follow',
        'bookmark',
        'story',
        'collection',
        'discovery_feeds',
        'dms',
        'federation',
        'hide_network',
        'private',
        'hide_cw',
    ];

    public const DEFAULTS = [
        'post' => true,
        'comment' => true,
        'like' => true,
        'share' => true,
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $this->guardian($request, 'security:read');
        $children = ParentalControls::whereParentId($user->id)->orderByDesc('id')->get();

        return $this->json([
            'limit' => $this->limit(),
            'can_add' => $this->canAdd($children->count()),
            'defaults' => $this->permissions(self::DEFAULTS),
            'children' => $children->map(fn (ParentalControls $pc) => $this->format($pc))->values(),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $user = $this->guardian($request, 'security:read');

        return $this->json($this->format($this->child($user, $id)));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->guardian($request, 'security:write');
        $this->confirmPassword($request, $user);

        abort_if($this->registrationsFull(), 422, 'This server is not accepting new accounts right now.');

        if (! $this->canAdd(ParentalControls::whereParentId($user->id)->count())) {
            throw ValidationException::withMessages([
                'email' => 'You can manage up to '.$this->limit().' '.Str::plural('child account', $this->limit()).'.',
            ]);
        }

        $this->validate($request, [
            'email' => 'required|email|max:255|unique:parental_controls,email|unique:users,email',
            'permissions' => 'sometimes|array',
            'permissions.*' => 'boolean',
        ]);

        $pc = new ParentalControls;
        $pc->parent_id = $user->id;
        $pc->email = strtolower((string) $request->input('email'));
        $pc->verify_code = Str::random(32);
        $pc->permissions = $this->permissions((array) $request->input('permissions', self::DEFAULTS));
        $pc->save();

        DispatchChildInvitePipeline::dispatch($pc);

        $this->logAction($request, $user, 'account.parental.invite', 'Invited a child account');

        return $this->json($this->format($pc->fresh() ?? $pc), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = $this->guardian($request, 'security:write');
        $this->confirmPassword($request, $user);

        $this->validate($request, [
            'permissions' => 'required|array',
            'permissions.*' => 'boolean',
        ]);

        $pc = $this->child($user, $id);
        $permissions = $this->permissions((array) $request->input('permissions'));
        $pc->permissions = $permissions;
        $pc->save();

        if ($pc->child_id) {
            $roles = UserRoleService::mapActions($pc->child_id, $permissions);
            $userRoles = UserRoles::whereUserId($pc->child_id)->first();

            if ($userRoles) {
                $userRoles->roles = $roles;
                $userRoles->save();
            }

            $profile = Profile::whereUserId($pc->child_id)->first();

            if ($profile) {
                $profile->is_private = (bool) $roles['account-force-private'];
                $profile->save();
                AccountService::del($profile->id);
            }
        }

        $this->logAction($request, $user, 'account.parental.update', 'Updated child account permissions');

        return $this->json($this->format($pc));
    }

    public function cancelInvite(Request $request, string $id): Response
    {
        $user = $this->guardian($request, 'security:write');

        $pc = $this->child($user, $id);
        abort_if($pc->child_id || $pc->email_verified_at, 404);

        $pc->delete();

        $this->logAction($request, $user, 'account.parental.cancel', 'Cancelled a child account invite');

        return response()->noContent();
    }

    public function stopManaging(Request $request, string $id): Response
    {
        $user = $this->guardian($request, 'security:write');
        $this->confirmPassword($request, $user);

        $pc = $this->child($user, $id);
        abort_unless($pc->child_id && $pc->email_verified_at, 404);

        $pc->child()->update([
            'has_roles' => false,
            'parent_id' => null,
        ]);
        $pc->delete();

        $this->logAction($request, $user, 'account.parental.stop', 'Stopped managing a child account');

        return response()->noContent();
    }

    protected function guardian(Request $request, string $scope): User
    {
        $user = $this->authorizeRequest($request, $scope);

        abort_unless(config('instance.parental_controls.enabled'), 404);
        abort_unless((int) $user->has_roles === 0, 404);

        if (! config_cache('pixelfed.open_registration')) {
            abort_if(config('instance.parental_controls.limits.respect_open_registration'), 404);
        }

        return $user;
    }

    protected function child(User $user, string $id): ParentalControls
    {
        return ParentalControls::query()->where('parent_id', $user->id)->findOrFail($id);
    }

    protected function limit(): int
    {
        return max(0, (int) config('instance.parental_controls.limits.max_children'));
    }

    protected function canAdd(int $count): bool
    {
        return $count < $this->limit() && ! $this->registrationsFull();
    }

    protected function registrationsFull(): bool
    {
        if (! config('pixelfed.enforce_max_users')) {
            return false;
        }

        $limit = (int) config('pixelfed.max_users');

        if (! $limit) {
            return false;
        }

        $count = User::query()->where(function ($query) {
            return $query->whereNull('status')->orWhereNotIn('status', ['deleted', 'delete']);
        })->count();

        return $limit <= $count;
    }

    /**
     * @return array<string, bool>
     */
    protected function permissions(array $input): array
    {
        $permissions = [];

        foreach (self::PERMISSIONS as $key) {
            $permissions[$key] = (bool) ($input[$key] ?? false);
        }

        return $permissions;
    }

    protected function format(ParentalControls $pc): array
    {
        $account = null;

        if ($pc->child_id && ($profileId = $pc->child?->profile_id)) {
            $data = AccountService::get($profileId, true);

            if ($data) {
                $account = [
                    'id' => (string) $data['id'],
                    'username' => $data['username'],
                    'acct' => $data['acct'],
                    'display_name' => $data['display_name'] ?? '',
                    'emojis' => $data['emojis'] ?? [],
                    'avatar' => $data['avatar'] ?? null,
                    'url' => $data['url'] ?? null,
                ];
            }
        }

        return [
            'id' => (string) $pc->id,
            'email' => $pc->email,
            'status' => match (true) {
                $pc->child_id && $pc->email_verified_at => 'active',
                (bool) $pc->child_id => 'joined',
                default => 'invited',
            },
            'account' => $account,
            'permissions' => $this->permissions((array) $pc->permissions),
            'invited_at' => $pc->created_at?->toJSON(),
            'updated_at' => $pc->updated_at?->toJSON(),
        ];
    }
}
