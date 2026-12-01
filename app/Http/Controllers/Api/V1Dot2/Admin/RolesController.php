<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\MemberRole;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Admin\StaffService;
use App\Services\MemberRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RolesController extends AdminApiController
{
    private const PREVIEW = 6;

    private const MEMBER_LIMIT = 200;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'roles');

        $roles = StaffRole::query()
            ->withCount(['users' => fn ($q) => $q->whereNull('users.status')])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->map(fn (StaffRole $role) => $this->present($role))
            ->values()
            ->all();

        $admins = User::query()
            ->where('is_admin', true)
            ->whereNull('status')
            ->orderBy('id')
            ->get()
            ->map(fn (User $user) => $this->member($user))
            ->filter()
            ->values()
            ->all();

        return $this->json([
            'roles' => $roles,
            'admins' => $admins,
            'areas' => StaffService::AREAS,
            'admin_areas' => StaffService::ADMIN_AREAS,
            'member_roles' => $this->memberRoles(),
            'capabilities' => array_keys(MemberRoleService::CAPABILITIES),
            'new_days' => MemberRoleService::NEW_DAYS,
        ]);
    }

    public function updateMemberRole(Request $request, string $slug): JsonResponse
    {
        $user = $this->staff($request, 'roles', true);

        abort_unless(in_array($slug, MemberRoleService::SLUGS, true), 404);

        $data = $request->validate([
            'permissions' => 'present|array|max:'.count(MemberRoleService::CAPABILITIES),
            'permissions.*' => ['string', Rule::in(array_keys(MemberRoleService::CAPABILITIES))],
        ]);

        $role = MemberRole::query()->where('slug', $slug)->firstOrFail();
        $before = (array) $role->permissions;
        $role->permissions = MemberRoleService::sanitize($data['permissions']);
        $role->save();

        MemberRoleService::forget();

        $this->audit($user, 'member_role.update', 'member_role', $role->id, [
            'slug' => $slug,
            'from' => array_values($before),
            'to' => $role->permissions,
        ]);

        return $this->json(collect($this->memberRoles())->firstWhere('slug', $slug));
    }

    protected function memberRoles(): array
    {
        $counts = MemberRoleService::counts();

        return collect(MemberRoleService::roles())
            ->map(fn (array $role, string $slug) => [
                'slug' => $slug,
                'name' => $role['name'],
                'description' => $role['description'],
                'permissions' => $role['permissions'],
                'member_count' => $counts[$slug] ?? 0,
                'assignable' => in_array($slug, MemberRoleService::ASSIGNABLE, true),
            ])
            ->values()
            ->all();
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->staff($request, 'roles', true);

        $this->validateRole($request);

        $role = new StaffRole;
        $role->name = trim((string) $request->input('name'));
        $role->slug = $this->slug($role->name);
        $role->description = $this->description($request);
        $role->permissions = StaffService::sanitize((array) $request->input('permissions', []));
        $role->is_system = false;
        $role->save();

        $this->audit($user, 'role.create', 'staff_role', $role->id, [
            'name' => $role->name,
            'permissions' => $role->permissions,
        ]);

        return $this->json($this->present($role->loadCount(['users' => fn ($q) => $q->whereNull('users.status')])), 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $user = $this->staff($request, 'roles', true);
        $role = $this->findRole($id);

        $this->validateRole($request, $role);

        $before = StaffService::sanitize($role->permissions ?? []);
        $after = $request->has('permissions') ? StaffService::sanitize((array) $request->input('permissions', [])) : $before;
        $name = $request->has('name') ? trim((string) $request->input('name')) : $role->name;
        $description = $request->has('description') ? $this->description($request) : $role->description;

        $meta = array_filter([
            'name' => $name !== $role->name ? ['from' => $role->name, 'to' => $name] : null,
            'added' => array_values(array_diff($after, $before)) ?: null,
            'removed' => array_values(array_diff($before, $after)) ?: null,
            'description' => $description !== $role->description ? true : null,
        ]);

        $role->name = $name;
        $role->description = $description;
        $role->permissions = $after;
        $role->save();

        if ($before !== $after) {
            StaffService::forgetRole($role);
        }

        if (count($meta)) {
            $this->audit($user, 'role.update', 'staff_role', $role->id, $meta);
        }

        return $this->json($this->present($role->loadCount(['users' => fn ($q) => $q->whereNull('users.status')])));
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $user = $this->staff($request, 'roles', true);
        $role = $this->findRole($id);

        abort_if($role->is_system, 422, 'Built-in roles can be edited but not deleted.');

        StaffService::forgetRole($role);

        DB::transaction(function () use ($role) {
            $role->users()->detach();
            $role->delete();
        });

        $this->audit($user, 'role.delete', 'staff_role', $role->id, ['name' => $role->name]);

        return $this->json(['deleted' => true]);
    }

    public function members(Request $request, $id): JsonResponse
    {
        $this->staff($request, 'roles');
        $role = $this->findRole($id);

        $members = $role->users()
            ->whereNull('users.status')
            ->orderBy('staff_role_user.created_at')
            ->limit(self::MEMBER_LIMIT)
            ->get()
            ->map(fn (User $member) => $this->member($member))
            ->filter()
            ->values()
            ->all();

        return $this->json($members);
    }

    public function addMember(Request $request, $id): JsonResponse
    {
        $user = $this->staff($request, 'roles', true);
        $role = $this->findRole($id);

        $this->validate($request, [
            'username' => 'required|string|max:120',
        ]);

        $username = ltrim(trim((string) $request->input('username')), '@');
        $member = User::query()->where('username', $username)->whereNull('status')->first();

        abort_unless($member && $member->profile_id, 404, 'There is no account here with that username.');
        abort_if($member->is_admin, 422, 'Admins can already open every part of the admin.');

        $role->users()->syncWithoutDetaching([$member->id => ['created_by' => $user->id]]);
        StaffService::forget($member->id);

        $this->audit($user, 'role.member.add', 'user', $member->id, [
            'role' => (string) $role->id,
            'name' => $role->name,
        ]);

        return $this->json($this->member($member), 201);
    }

    public function removeMember(Request $request, $id, $userId): JsonResponse
    {
        $user = $this->staff($request, 'roles', true);
        $role = $this->findRole($id);

        abort_unless(is_numeric($userId), 404, 'Record not found');

        $removed = $role->users()->detach((int) $userId);

        abort_unless($removed, 404, 'That person does not have this role.');

        StaffService::forget((int) $userId);

        $this->audit($user, 'role.member.remove', 'user', (int) $userId, [
            'role' => (string) $role->id,
            'name' => $role->name,
        ]);

        return $this->json(['removed' => true]);
    }

    protected function findRole($id): StaffRole
    {
        abort_unless(is_numeric($id), 404, 'Record not found');

        $role = StaffRole::find($id);

        abort_unless($role, 404, 'Record not found');

        return $role;
    }

    protected function validateRole(Request $request, ?StaffRole $role = null): void
    {
        $this->validate($request, [
            'name' => [
                $role ? 'sometimes' : 'required',
                'string',
                'min:2',
                'max:60',
                Rule::unique('staff_roles', 'name')->ignore($role?->id),
            ],
            'description' => 'sometimes|nullable|string|max:160',
            'permissions' => [$role ? 'sometimes' : 'present', 'array'],
            'permissions.*' => ['string', Rule::in(StaffService::AREAS)],
        ], [
            'name.unique' => 'A role with that name already exists.',
            'permissions.*.in' => 'Settings, Roles and Diagnostics are only available to admins.',
        ]);
    }

    protected function description(Request $request): ?string
    {
        $value = trim((string) $request->input('description', ''));

        return $value === '' ? null : $value;
    }

    protected function slug(string $name): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        $n = 2;

        while (StaffRole::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    protected function present(StaffRole $role): array
    {
        $preview = $role->users()
            ->whereNull('users.status')
            ->orderBy('staff_role_user.created_at')
            ->limit(self::PREVIEW)
            ->get()
            ->map(fn (User $member) => $this->member($member))
            ->filter()
            ->values()
            ->all();

        return [
            'id' => (string) $role->id,
            'slug' => $role->slug,
            'name' => $role->name,
            'description' => $role->description,
            'permissions' => StaffService::sanitize($role->permissions ?? []),
            'is_system' => (bool) $role->is_system,
            'member_count' => (int) ($role->users_count ?? count($preview)),
            'members' => $preview,
        ];
    }

    protected function member(User $user): ?array
    {
        $account = $user->profile_id ? AccountService::get($user->profile_id, true) : null;

        if (! $account) {
            return null;
        }

        return [
            'id' => (string) $user->id,
            'profile_id' => (string) $user->profile_id,
            'acct' => $account['acct'],
            'display_name' => $account['display_name'] ?? '',
            'avatar' => $account['avatar'] ?? null,
        ];
    }
}
