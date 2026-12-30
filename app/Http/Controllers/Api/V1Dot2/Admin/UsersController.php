<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Jobs\ProfilePipeline\FederateActorUpdate;
use App\Mail\AdminMessage;
use App\Models\AccountInterstitial;
use App\Models\AccountSuspension;
use App\Models\AccountSuspensionAppeal;
use App\Models\AdminAuditLog;
use App\Models\AdminInvite;
use App\Models\CuratedRegister;
use App\Models\ModLog;
use App\Models\Profile;
use App\Models\Report;
use App\Models\StaffRole;
use App\Models\Status;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AccountSuspensionService;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\AdminPresenter;
use App\Services\Admin\FeedFilterService;
use App\Services\Admin\ModerationService;
use App\Services\Admin\StaffService;
use App\Services\IpDataService;
use App\Services\MemberRoleService;
use App\Services\ModLogService;
use App\Services\RegistrationBlockService;
use App\Services\SensitiveProfileService;
use App\Util\Database\DatabaseDriver;
use App\Util\Lexer\Autolink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class UsersController extends AdminApiController
{
    public const FILTERS = ['all', 'new', 'staff', 'limited', 'suspended', 'unverified'];

    public const SORTS = ['newest', 'oldest', 'most_posts', 'fewest_posts', 'most_followers', 'fewest_followers'];

    public const ACTIONS = [
        'suspend',
        'unsuspend',
        'update_suspension',
        'limit',
        'unlimit',
        'make_member',
        'verify_email',
        'password_reset',
        'cw',
        'uncw',
        'autolink_off',
        'autolink_on',
        'unlist',
        'relist',
        'feed_hide',
        'feed_show',
        'delete',
        'block_delete',
    ];

    public const BULK_ACTIONS = ['verify_email', 'limit', 'unlimit', 'suspend', 'unsuspend', 'delete', 'block_delete'];

    public const PER_PAGE = [25, 50, 100];

    public const PROTECTED = 'Only admins can act on staff accounts.';

    private const BULK_MAX = 100;

    private const EXPORT_MAX = 100000;

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'users.view');

        $data = $request->validate([
            'q' => 'sometimes|nullable|string|max:100',
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'network' => 'sometimes|nullable|integer|min:1|max:4294967295',
            'country' => 'sometimes|nullable|string|size:2|alpha',
            'sort' => ['sometimes', Rule::in(self::SORTS)],
            'page' => 'sometimes|integer|min:1|max:4000',
            'per_page' => ['sometimes', 'integer', Rule::in(self::PER_PAGE)],
        ]);

        $page = (int) ($data['page'] ?? 1);
        $perPage = (int) ($data['per_page'] ?? self::PER_PAGE[0]);
        $query = $this->filtered($data['filter'] ?? 'all', trim((string) ($data['q'] ?? '')), $data);
        $total = (clone $query)->count();

        $users = $this->sorted($query, $data['sort'] ?? 'newest')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return $this->json([
            'data' => $this->rows($users, $actor),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'has_more' => $page * $perPage < $total,
            ],
            'stats' => $this->stats($actor),
            'filters' => $this->networkFilters($data),
            'can' => [
                'delete' => StaffService::can($actor, 'users.act') && (bool) config('pixelfed.account_deletion'),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $actor = $this->staff($request, 'users.view');

        abort_unless($actor->is_admin, 403, self::DENIED);

        $data = $request->validate([
            'q' => 'sometimes|nullable|string|max:100',
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'network' => 'sometimes|nullable|integer|min:1|max:4294967295',
            'country' => 'sometimes|nullable|string|size:2|alpha',
        ]);

        $query = $this->filtered($data['filter'] ?? 'all', trim((string) ($data['q'] ?? '')), $data)
            ->leftJoin('profiles', 'profiles.id', '=', 'users.profile_id')
            ->select([
                'users.id',
                'users.username',
                'users.name',
                'users.email',
                'users.status',
                'users.is_admin',
                'users.email_verified_at',
                'users.created_at',
                'users.last_active_at',
                'users.signup_country',
                'users.signup_asn',
                'profiles.status_count',
                'profiles.followers_count',
            ]);

        $this->audit($actor, 'user.export', null, null, array_filter([
            'filter' => $data['filter'] ?? 'all',
            'q' => $data['q'] ?? null,
            'network' => $data['network'] ?? null,
            'country' => isset($data['country']) ? strtoupper($data['country']) : null,
        ]));

        $filename = 'users-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'username', 'name', 'email', 'status', 'admin', 'email_verified', 'joined', 'last_active', 'posts', 'followers', 'signup_country', 'signup_asn']);

            $query->orderBy('users.id')->limit(self::EXPORT_MAX)->cursor()->each(function ($row) use ($out) {
                fputcsv($out, [
                    $row->id,
                    $row->username,
                    $row->name,
                    $row->email,
                    $row->status ?? 'active',
                    $row->is_admin ? 'yes' : 'no',
                    $row->email_verified_at ? 'yes' : 'no',
                    $this->date($row->created_at),
                    $this->date($row->last_active_at),
                    (int) $row->status_count,
                    (int) $row->followers_count,
                    $row->signup_country,
                    $row->signup_asn,
                ]);
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function bulk(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $data = $request->validate([
            'ids' => 'required|array|min:1|max:'.self::BULK_MAX,
            'ids.*' => 'required|integer|min:1',
            'action' => ['required', Rule::in(self::BULK_ACTIONS)],
        ]);

        $done = [];
        $skipped = [];
        $unblocked = [];

        foreach (User::query()->whereIn('id', array_unique($data['ids']))->get() as $user) {
            $action = $data['action'] === 'block_delete' && RegistrationBlockService::signupIp($user) === null
                ? 'delete'
                : $data['action'];

            $error = $this->protectedError($user, $actor) ?? $this->apply($user, $action, $actor, []);

            if ($error) {
                $skipped[] = ['id' => (string) $user->id, 'username' => $user->username, 'reason' => $error];
            } else {
                $done[] = (string) $user->id;

                if ($action !== $data['action']) {
                    $unblocked[] = (string) $user->id;
                }
            }
        }

        if ($done) {
            AdminOverviewService::forgetCounts();
            Cache::forget($this->statsKey());

            $this->audit($actor, 'user.bulk.'.$data['action'], 'user', null, array_filter([
                'ids' => $done,
                'without_block' => $unblocked,
            ]));
        }

        return $this->json([
            'done' => count($done),
            'skipped' => $skipped,
            'unblocked' => count($unblocked),
        ]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.view');

        return $this->json($this->detail($this->findUser($id), $actor));
    }

    public function action(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $data = $request->validate([
            'action' => ['required', Rule::in(self::ACTIONS)],
            'reason' => 'sometimes|nullable|string|max:'.AccountSuspensionService::REASON_MAX,
            'note' => 'sometimes|nullable|string|max:'.AccountSuspensionService::REASON_MAX,
            'ends_at' => 'sometimes|nullable|date|after:now',
            'appealable' => 'sometimes|boolean',
        ]);

        $user = $this->findUser($id);

        if ($error = $this->protectedError($user, $actor)) {
            return $this->json(['error' => $error], 403);
        }

        $before = $user->status;
        $error = $this->apply($user, $data['action'], $actor, $data);

        if ($error) {
            return $this->json(['error' => $error], 422);
        }

        AdminOverviewService::forgetCounts();
        Cache::forget($this->statsKey());

        $this->audit($actor, 'user.'.$data['action'], 'user', $user->id, array_filter([
            'username' => $user->username,
            'reason' => $data['reason'] ?? null,
            'note' => $data['note'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'from' => $before !== $user->status ? ($before ?? 'active') : null,
        ]));

        return $this->json($this->detail($user->refresh(), $actor));
    }

    public function sensitiveProfile(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $data = $request->validate([
            'labels' => 'required|array|min:1',
            'labels.*' => ['string', Rule::in(SensitiveProfileService::LABELS)],
            'note' => 'sometimes|nullable|string|max:'.SensitiveProfileService::NOTE_MAX,
        ]);

        abort_if(in_array('other', $data['labels'], true) && blank($data['note'] ?? null), 422, 'Describe what Other covers.');

        [$user, $profile] = $this->labelTarget($id, $actor);
        $labels = SensitiveProfileService::set($profile, $data['labels'], $data['note'] ?? null, (int) $actor->id);

        $this->audit($actor, 'user.sensitive_profile', 'user', $user->id, [
            'username' => $user->username,
            'labels' => $labels['labels'],
            'note' => $labels['note'],
        ]);

        return $this->json($this->detail($user->refresh(), $actor));
    }

    public function clearSensitiveProfile(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        [$user, $profile] = $this->labelTarget($id, $actor);
        SensitiveProfileService::clear($profile);

        $this->audit($actor, 'user.sensitive_profile_removed', 'user', $user->id, [
            'username' => $user->username,
        ]);

        return $this->json($this->detail($user->refresh(), $actor));
    }

    protected function labelTarget($id, User $actor): array
    {
        $user = $this->findUser($id);

        if ($error = $this->protectedError($user, $actor)) {
            abort(403, $error);
        }

        $profile = $user->profile_id ? Profile::query()->find($user->profile_id) : null;

        abort_unless($profile, 422, 'This account has no profile.');

        return [$user, $profile];
    }

    public function update(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        abort_unless($actor->is_admin, 403, self::DENIED);

        $user = $this->findUser($id);

        if ($error = $this->protectedError($user, $actor)) {
            return $this->json(['error' => $error], 403);
        }

        $profile = $user->profile_id ? Profile::find($user->profile_id) : null;
        abort_unless((bool) $profile, 422, 'This account has no profile.');

        $data = $request->validate([
            'name' => 'required|string|max:'.(int) (config_cache('pixelfed.max_name_length') ?: 30),
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'bio' => 'present|nullable|string|max:'.(int) (config_cache('pixelfed.max_bio_length') ?: 150),
            'website' => 'present|nullable|string|max:120',
        ]);

        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', strip_tags((string) $data['name'])));
        $website = trim((string) ($data['website'] ?? ''));

        if ($website !== '') {
            if (! preg_match('#^https?://#i', $website)) {
                $website = 'https://'.$website;
            }

            abort_unless(filter_var($website, FILTER_VALIDATE_URL) && str_contains((string) parse_url($website, PHP_URL_HOST), '.'), 422, 'The website must be a full link like https://example.com.');
        }

        $bio = trim(strip_tags((string) ($data['bio'] ?? '')));
        $currentBio = trim(html_entity_decode(strip_tags((string) $profile->bio), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $changes = [];

        if ($name !== '' && $name !== (string) $user->name) {
            $changes['name'] = ['old' => $user->name, 'new' => $name];
            $user->name = $name;
            $profile->name = $name;
        }

        if (! empty($data['email']) && strtolower($data['email']) !== strtolower((string) $user->email)) {
            $changes['email'] = ['old' => $user->email, 'new' => $data['email']];
            $user->email = $data['email'];
        }

        if ($bio !== $currentBio) {
            $changes['bio'] = ['old' => $currentBio, 'new' => $bio];
            $profile->bio = $bio === '' ? null : Autolink::create()->autolink($bio);
        }

        if (($website !== '' ? $website : null) !== $profile->website) {
            $changes['website'] = ['old' => $profile->website, 'new' => $website !== '' ? $website : null];
            $profile->website = $website !== '' ? $website : null;
        }

        if ($changes) {
            $user->save();
            $profile->save();
            AccountService::del((int) $profile->id);
            Cache::forget('profile:view:'.$profile->username);
            Cache::forget('pfc:cached-user:wt:'.strtolower((string) $profile->username));
            Cache::forget('pfc:cached-user:wot:'.strtolower((string) $profile->username));

            if (array_diff(array_keys($changes), ['email'])) {
                FederateActorUpdate::dispatch((int) $profile->id);
            }

            ModLogService::boot()
                ->objectUid($user->id)
                ->objectId($user->id)
                ->objectType('App\User::class')
                ->user($actor)
                ->action('admin.user.edit')
                ->metadata(['fields' => array_keys($changes)])
                ->accessLevel('admin')
                ->save();

            $this->audit($actor, 'user.edit', 'user', $user->id, [
                'username' => $user->username,
                'fields' => array_keys($changes),
            ]);
        }

        return $this->json($this->detail($user->refresh(), $actor));
    }

    public function message(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $data = $request->validate([
            'message' => 'required|string|min:5|max:500',
        ]);

        $user = $this->findUser($id);

        abort_if(! $user->email || in_array($user->status, ['delete', 'deleted'], true), 422, 'This account has no email address to write to.');

        try {
            Mail::to($user->email)->send(new AdminMessage($data['message']));
        } catch (Throwable $e) {
            report($e);

            return $this->json(['error' => 'The email could not be sent. Check the mail settings and try again.'], 502);
        }

        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\User::class')
            ->user($actor)
            ->action('admin.user.mail')
            ->metadata(['message' => $data['message']])
            ->accessLevel('admin')
            ->save();

        $this->audit($actor, 'user.message', 'user', $user->id, ['username' => $user->username]);

        return $this->json(['sent' => true]);
    }

    public function storeNote(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);

        $data = $request->validate([
            'note' => 'required|string|min:1|max:500',
        ]);

        $user = $this->findUser($id);

        ModLogService::boot()
            ->objectUid($user->id)
            ->objectId($user->id)
            ->objectType('App\User::class')
            ->user($actor)
            ->message(trim($data['note']))
            ->accessLevel('admin')
            ->save();

        $this->audit($actor, 'user.note', 'user', $user->id, ['username' => $user->username]);

        return $this->json($this->notes($user, $actor), 201);
    }

    public function destroyNote(Request $request, $id, $noteId): JsonResponse
    {
        $actor = $this->staff($request, 'users.act', true);
        $user = $this->findUser($id);

        $note = ModLog::query()
            ->where('object_uid', $user->id)
            ->whereNotNull('message')
            ->findOrFail((int) $noteId);

        abort_unless($note->user_id === $actor->id || $actor->is_admin, 403, 'You can only remove your own notes.');

        $note->delete();

        return $this->json($this->notes($user, $actor));
    }

    public function roles(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'roles', true);

        $data = $request->validate([
            'staff_roles' => 'sometimes|array|max:20',
            'staff_roles.*' => 'integer|min:1',
            'is_admin' => 'sometimes|boolean',
        ]);

        $user = $this->findUser($id);

        abort_if($user->id === $actor->id && array_key_exists('is_admin', $data) && ! $data['is_admin'], 422, 'You cannot remove your own admin access.');
        abort_if(in_array($user->status, ['delete', 'deleted', AccountSuspensionService::STATUS], true), 422, 'Staff roles can only be given to active accounts.');

        $changes = [];

        if (array_key_exists('is_admin', $data) && (bool) $data['is_admin'] !== (bool) $user->is_admin) {
            $user->is_admin = (bool) $data['is_admin'];
            $user->save();
            $changes['is_admin'] = $user->is_admin;
        }

        if (array_key_exists('staff_roles', $data)) {
            $wanted = StaffRole::query()->whereIn('id', $data['staff_roles'])->pluck('id')->map(fn ($v) => (int) $v)->all();
            $current = DB::table('staff_role_user')->where('user_id', $user->id)->pluck('staff_role_id')->map(fn ($v) => (int) $v)->all();
            $add = array_values(array_diff($wanted, $current));
            $remove = array_values(array_diff($current, $wanted));

            if ($remove) {
                DB::table('staff_role_user')->where('user_id', $user->id)->whereIn('staff_role_id', $remove)->delete();
            }

            foreach ($add as $roleId) {
                DB::table('staff_role_user')->insert([
                    'staff_role_id' => $roleId,
                    'user_id' => $user->id,
                    'created_by' => $actor->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($add || $remove) {
                $changes['added'] = $add;
                $changes['removed'] = $remove;
            }
        }

        StaffService::forget($user->id);

        if ($changes) {
            $this->audit($actor, 'user.roles', 'user', $user->id, ['username' => $user->username] + $changes);
        }

        return $this->json($this->detail($user->refresh(), $actor));
    }

    protected function findUser($id): User
    {
        $user = User::query()->findOrFail((int) $id);

        abort_if($user->status === 'deleted', 404);

        return $user;
    }

    protected function filtered(string $filter, string $q, array $filters = []): Builder
    {
        $query = User::query()->where(function ($w) use ($filter) {
            if ($filter === 'suspended') {
                $w->where('users.status', AccountSuspensionService::STATUS);

                return;
            }

            $w->whereNull('users.status')->orWhereIn('users.status', [AccountSuspensionService::STATUS, 'disabled']);
        });

        match ($filter) {
            'new' => $query->where('users.created_at', '>', now()->subDays(MemberRoleService::NEW_DAYS))->whereNotIn('users.id', MemberRoleService::madeMemberIds()),
            'staff' => $query->where(fn ($w) => $w->where('users.is_admin', true)->orWhereIn('users.id', DB::table('staff_role_user')->select('user_id'))),
            'limited' => $query->whereIn('users.id', array_keys(array_filter(MemberRoleService::assigned(), fn ($slug) => $slug === 'limited')) ?: [0]),
            'unverified' => $query->whereNull('users.email_verified_at'),
            default => null,
        };

        if (! empty($filters['network'])) {
            $query->where('users.signup_asn', (int) $filters['network']);
        }

        if (! empty($filters['country'])) {
            $query->where('users.signup_country', strtoupper((string) $filters['country']));
        }

        return $q === '' ? $query : $this->search($query, $q);
    }

    protected function networkFilters(array $data): array
    {
        $asn = ! empty($data['network']) ? (int) $data['network'] : null;
        $country = ! empty($data['country']) ? strtoupper((string) $data['country']) : null;

        return [
            'network' => $asn ? ['asn' => $asn, 'label' => IpDataService::asnLabels([$asn])[$asn] ?? null] : null,
            'country' => $country ? ['code' => $country, 'name' => IpDataService::countryLabels([$country])[$country] ?? null] : null,
        ];
    }

    protected function sorted(Builder $query, string $sort): Builder
    {
        $column = match ($sort) {
            'most_posts', 'fewest_posts' => 'profiles.status_count',
            'most_followers', 'fewest_followers' => 'profiles.followers_count',
            default => null,
        };

        if ($column === null) {
            return $sort === 'oldest' ? $query->orderBy('users.id') : $query->orderByDesc('users.id');
        }

        $direction = str_starts_with($sort, 'most_') ? 'desc' : 'asc';

        return $query
            ->leftJoin('profiles', 'profiles.id', '=', 'users.profile_id')
            ->select('users.*')
            ->orderBy($column, $direction)
            ->orderBy('users.id', $direction);
    }

    protected function search(Builder $query, string $search): Builder
    {
        if (preg_match('/^(asn|country|ip):\s*(\S+)$/i', $search, $m)) {
            $value = trim($m[2]);

            return match (strtolower($m[1])) {
                'asn' => $query->where('users.signup_asn', RegistrationBlockService::normalizeAsn($value) ?? 0),
                'country' => $query->where('users.signup_country', strtoupper(substr($value, 0, 2))),
                default => $query->where('users.app_register_ip', $value),
            };
        }

        $operator = DatabaseDriver::isPgsql() ? 'ILIKE' : 'LIKE';

        if (preg_match('/^(bio|website):\s*(.+)$/i', $search, $m)) {
            $field = strtolower($m[1]);
            $value = trim($m[2]);
            $pattern = strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_', '*' => '%']);

            if ($field === 'bio' && ! str_contains($value, '*')) {
                $pattern = '%'.$pattern.'%';
            }

            return $query->whereExists(function ($sub) use ($field, $operator, $pattern) {
                $sub->selectRaw('1')
                    ->from('profiles')
                    ->whereColumn('profiles.id', 'users.profile_id')
                    ->whereNull('profiles.domain')
                    ->whereRaw("profiles.{$field} {$operator} ? ESCAPE '!'", [$pattern]);
            });
        }

        $term = ltrim($search, '@');
        $like = strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);

        if (str_contains($term, '@')) {
            return $query->whereRaw("users.email {$operator} ? ESCAPE '!'", [$like.'%']);
        }

        return $query->where(function ($w) use ($like, $operator) {
            $w->whereRaw("users.username {$operator} ? ESCAPE '!'", ['%'.$like.'%'])
                ->orWhereRaw("users.name {$operator} ? ESCAPE '!'", ['%'.$like.'%']);
        });
    }

    protected function rows(Collection $users, User $actor): array
    {
        if ($users->isEmpty()) {
            return [];
        }

        $userIds = $users->pluck('id')->all();
        $profileIds = $users->pluck('profile_id')->filter()->all();
        $profiles = Profile::query()->whereIn('id', $profileIds)->get()->keyBy('id');
        $staffNames = DB::table('staff_role_user')
            ->join('staff_roles', 'staff_roles.id', '=', 'staff_role_user.staff_role_id')
            ->whereIn('staff_role_user.user_id', $userIds)
            ->orderBy('staff_roles.name')
            ->get(['staff_role_user.user_id', 'staff_roles.name'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('name')->all());
        $held = AccountInterstitial::query()
            ->where('type', 'post.autospam')
            ->whereNull('appeal_handled_at')
            ->whereIn('user_id', $userIds)
            ->selectRaw('user_id, count(*) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');
        $reports = Report::query()
            ->whereNull('admin_seen')
            ->whereIn('reported_profile_id', $profileIds)
            ->selectRaw('reported_profile_id, count(*) as total')
            ->groupBy('reported_profile_id')
            ->pluck('total', 'reported_profile_id');
        $networks = StaffService::can($actor, 'users.view') ? AdminPresenter::networks($users) : [];

        return $users->map(function (User $user) use ($profiles, $staffNames, $held, $reports, $networks) {
            $profile = $profiles->get($user->profile_id);
            $flags = [
                'held' => (int) ($held[$user->id] ?? 0),
                'reports' => (int) ($reports[$user->profile_id] ?? 0),
            ];

            return $this->row($user, $profile, $staffNames->get($user->id, []), $flags, $networks[$user->id] ?? null);
        })->values()->all();
    }

    protected function row(User $user, ?Profile $profile, array $staffRoles, array $flags, ?array $network): array
    {
        $memberRole = MemberRoleService::roleFor($user);
        $account = $profile ? AdminPresenter::account((int) $profile->id) : null;

        return [
            'id' => (string) $user->id,
            'profile_id' => $user->profile_id ? (string) $user->profile_id : null,
            'username' => $user->username,
            'display_name' => $account['display_name'] ?? ($user->name ?? ''),
            'emojis' => $account['emojis'] ?? [],
            'avatar' => $account['avatar'] ?? null,
            'url' => $account['url'] ?? null,
            'posts' => (int) ($profile->status_count ?? 0),
            'followers' => (int) ($profile->followers_count ?? 0),
            'following' => (int) ($profile->following_count ?? 0),
            'created_at' => $user->created_at?->toJSON(),
            'last_active_at' => $this->date($user->last_active_at),
            'email_verified' => $user->email_verified_at !== null,
            'is_admin' => (bool) $user->is_admin,
            'staff_roles' => $staffRoles,
            'member_role' => $memberRole,
            'role' => $user->is_admin ? 'Admin' : ($staffRoles[0] ?? ($memberRole === 'parental' ? 'Parental controls' : (MemberRoleService::roles()[$memberRole]['name'] ?? 'Member'))),
            'status' => $this->status($user, $memberRole, $flags),
            'held' => $flags['held'],
            'open_reports' => $flags['reports'],
            'network' => $network,
        ];
    }

    protected function status(User $user, string $memberRole, array $flags): string
    {
        return match (true) {
            $user->status === AccountSuspensionService::STATUS => 'suspended',
            $user->status === 'disabled' => 'deactivated',
            in_array($user->status, ['delete', 'deleted'], true) => 'deleting',
            $memberRole === 'limited' => 'limited',
            $flags['held'] > 0 || $flags['reports'] > 0 => 'flagged',
            $user->email_verified_at === null => 'unverified',
            $memberRole === 'new' => 'new',
            default => 'active',
        };
    }

    protected function stats(User $actor): array
    {
        $stats = Cache::remember($this->statsKey(), 60, function () {
            $assigned = MemberRoleService::assigned();

            return [
                'total' => User::query()->whereNull('status')->count(),
                'new_today' => User::query()->where('created_at', '>=', now()->startOfDay())->count(),
                'active_month' => User::query()->whereNull('status')->where('last_active_at', '>=', now()->subDays(30))->count(),
                'limited' => count(array_filter($assigned, fn ($slug) => $slug === 'limited')),
                'suspended' => User::query()->where('status', AccountSuspensionService::STATUS)->count(),
            ];
        });

        if (StaffService::can($actor, 'onboarding')) {
            $stats['waiting'] = AdminOverviewService::counts(['onboarding'])['onboarding'] ?? 0;
        }

        return $stats;
    }

    protected function statsKey(): string
    {
        return 'pf:admin:users:stats:v1';
    }

    protected function detail(User $user, User $actor): array
    {
        $profile = $user->profile_id ? Profile::find($user->profile_id) : null;
        $staffRoles = DB::table('staff_role_user')
            ->join('staff_roles', 'staff_roles.id', '=', 'staff_role_user.staff_role_id')
            ->where('staff_role_user.user_id', $user->id)
            ->orderBy('staff_roles.name')
            ->get(['staff_roles.id', 'staff_roles.name']);
        $heldIds = AccountInterstitial::query()
            ->where('type', 'post.autospam')
            ->whereNull('appeal_handled_at')
            ->where('user_id', $user->id)
            ->pluck('item_id')
            ->map(fn ($v) => (int) $v)
            ->all();
        $openReports = $profile ? Report::query()->whereNull('admin_seen')->where('reported_profile_id', $profile->id)->count() : 0;
        $network = AdminPresenter::network($user);
        $flags = ['held' => count($heldIds), 'reports' => $openReports];
        $row = $this->row($user, $profile, $staffRoles->pluck('name')->all(), $flags, $network);
        $protected = $this->protectedError($user, $actor);
        $canAct = StaffService::can($actor, 'users.act') && $protected === null;
        $canDelete = $canAct && (bool) config('pixelfed.account_deletion') && ! in_array($user->status, ['delete', 'deleted'], true);
        $parental = $user->has_roles && MemberRoleService::assignedSlug($user) === null;

        return $row + [
            'email' => AdminPresenter::email($user->email, $actor),
            'email_verified_at' => $user->email_verified_at?->toJSON(),
            'two_factor' => (bool) $user->{'2fa_enabled'},
            'stats' => [
                'posts' => (int) ($profile->status_count ?? 0),
                'followers' => (int) ($profile->followers_count ?? 0),
                'following' => (int) ($profile->following_count ?? 0),
                'reports' => $openReports,
            ],
            'signup' => [
                'ip' => $this->maskIp($user->app_register_ip, $actor),
                'country' => $network['country'] ?? null,
                'country_code' => $network['country_code'] ?? null,
                'network' => $network && $network['asn'] ? trim('AS'.$network['asn'].' '.($network['asn_name'] ?? '')) : null,
                'asn' => $network['asn'] ?? null,
                'source' => $this->source($user),
            ],
            'similar' => $this->similar($user),
            'posts_preview' => $profile ? $this->postsPreview($profile, $heldIds) : [],
            'reports_list' => $profile ? $this->reportsList($profile) : [],
            'history' => $this->history($user),
            'suspension' => $this->suspension($user),
            'notes' => $this->notes($user, $actor),
            'flags' => [
                'sensitive_profile' => $profile ? SensitiveProfileService::labels($profile->id) : null,
                'cw' => (bool) ($profile->cw ?? false),
                'no_autolink' => (bool) ($profile->no_autolink ?? false),
                'unlisted' => (bool) ($profile->unlisted ?? false),
                'feed_hidden' => $profile ? FeedFilterService::isHidden((int) $profile->id) : false,
            ],
            'details' => [
                'name' => (string) ($user->name ?? ''),
                'bio' => trim(html_entity_decode(strip_tags((string) ($profile->bio ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'website' => (string) ($profile->website ?? ''),
            ],
            'roles' => [
                'member' => $parental ? 'parental' : (MemberRoleService::assignedSlug($user) ?? 'member'),
                'new_until' => MemberRoleService::isNew($user) && $user->created_at ? $user->created_at->copy()->addDays(MemberRoleService::NEW_DAYS)->toJSON() : null,
                'staff' => $staffRoles->map(fn ($r) => ['id' => (string) $r->id, 'name' => $r->name])->values()->all(),
                'available' => StaffService::can($actor, 'roles')
                    ? StaffRole::query()->orderBy('name')->get(['id', 'name'])->map(fn (StaffRole $r) => ['id' => (string) $r->id, 'name' => $r->name])->all()
                    : null,
            ],
            'protected' => $protected,
            'self' => $user->id === $actor->id,
            'can' => [
                'act' => $canAct,
                'roles' => StaffService::can($actor, 'roles') && $user->id !== $actor->id,
                'message' => StaffService::can($actor, 'users.act') && (bool) $user->email,
                'delete' => $canDelete,
                'block_delete' => $canDelete && ModerationService::blockAndDeleteError($user, $profile) === null,
                'suspend' => $canAct && ! $user->is_admin,
                'limit' => $canAct && ! $parental,
                'edit' => $actor->is_admin && ! $user->is_admin && $user->id !== $actor->id && $profile !== null,
            ],
        ];
    }

    protected function postsPreview(Profile $profile, array $heldIds): array
    {
        return Status::query()
            ->where('profile_id', $profile->id)
            ->whereNull('reblog_of_id')
            ->whereNull('in_reply_to_id')
            ->whereIn('scope', ['public', 'unlisted', 'private'])
            ->orderByDesc('id')
            ->limit(9)
            ->pluck('id')
            ->map(function ($id) use ($heldIds) {
                $status = AdminPresenter::status((int) $id);

                if (! $status) {
                    return null;
                }

                return [
                    'id' => $status['id'],
                    'url' => $status['url'],
                    'image' => $status['media'][0]['preview_url'] ?? null,
                    'text' => AdminPresenter::text($status['text'], 80),
                    'emojis' => $status['emojis'],
                    'sensitive' => $status['sensitive'],
                    'held' => in_array((int) $id, $heldIds, true),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function reportsList(Profile $profile): array
    {
        return Report::query()
            ->where('reported_profile_id', $profile->id)
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Report $report) => [
                'id' => (string) $report->id,
                'reason' => $report->type ?: 'other',
                'reporter' => AdminPresenter::account($report->profile_id)['acct'] ?? null,
                'object' => match (true) {
                    in_array($report->object_type, ModerationService::STATUS_TYPES, true) => 'post',
                    in_array($report->object_type, ModerationService::PROFILE_TYPES, true) => 'account',
                    in_array($report->object_type, ModerationService::STORY_TYPES, true) => 'story',
                    default => 'other',
                },
                'open' => $report->admin_seen === null,
                'created_at' => $report->created_at?->toJSON(),
            ])
            ->all();
    }

    protected function history(User $user): array
    {
        $events = collect();

        $events->push(['type' => 'created', 'text' => 'Account created', 'at' => $user->created_at?->toJSON(), 'actor' => null]);

        if ($user->email_verified_at) {
            $events->push(['type' => 'verified', 'text' => 'Email verified', 'at' => $user->email_verified_at->toJSON(), 'actor' => null]);
        }

        $labels = [
            'post.autospam' => 'Autospam held a post',
            'post.cw' => 'Content warning added to a post',
            'post.unlist' => 'A post was hidden from public feeds',
            'post.removed' => 'A post was removed',
        ];

        AccountInterstitial::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get(['type', 'created_at'])
            ->each(fn (AccountInterstitial $item) => $events->push([
                'type' => 'warning',
                'text' => $labels[$item->type] ?? 'Moderation warning',
                'at' => $item->created_at?->toJSON(),
                'actor' => null,
            ]));

        $actions = [
            'user.limit' => 'Limited',
            'user.unlimit' => 'Limit lifted',
            'user.make_member' => 'Made a member early',
            'user.verify_email' => 'Email verified by staff',
            'user.password_reset' => 'Password reset sent',
            'user.cw' => 'Content warning added to profile',
            'user.uncw' => 'Profile content warning removed',
            'user.autolink_off' => 'Links turned off',
            'user.autolink_on' => 'Links turned back on',
            'user.unlist' => 'Hidden from public feeds',
            'user.relist' => 'Back in public feeds',
            'user.message' => 'Emailed by staff',
            'messages.open' => 'Messages opened by staff',
            'messages.remove' => 'A message removed by staff',
            'user.roles' => 'Staff roles changed',
            'user.update_suspension' => 'Suspension changed',
            'user.bulk.limit' => 'Limited',
            'user.bulk.unlimit' => 'Limit lifted',
            'user.bulk.verify_email' => 'Email verified by staff',
        ];

        AdminAuditLog::query()
            ->where('target_type', 'user')
            ->where(function ($q) use ($user) {
                $q->where('target_id', $user->id)
                    ->orWhere(fn ($w) => $w->whereNull('target_id')->where('action', 'like', 'user.bulk.%'));
            })
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->filter(fn (AdminAuditLog $log) => $log->target_id === $user->id || in_array((string) $user->id, (array) ($log->meta['ids'] ?? []), true))
            ->take(15)
            ->each(function (AdminAuditLog $log) use ($events, $actions) {
                if (! isset($actions[$log->action])) {
                    return;
                }

                $events->push([
                    'type' => 'staff',
                    'text' => $actions[$log->action],
                    'at' => $log->created_at?->toJSON(),
                    'actor' => AdminPresenter::account(User::find($log->user_id)?->profile_id)['acct'] ?? null,
                ]);
            });

        $this->suspensionHistory($user, $events);

        Report::query()
            ->where('reported_profile_id', $user->profile_id)
            ->orderByDesc('id')
            ->limit(5)
            ->get(['type', 'created_at'])
            ->each(fn (Report $report) => $events->push([
                'type' => 'report',
                'text' => 'Reported',
                'reason' => $report->type ?: 'other',
                'at' => $report->created_at?->toJSON(),
                'actor' => null,
            ]));

        return $events
            ->filter(fn ($event) => $event['at'] !== null)
            ->sortByDesc('at')
            ->take(12)
            ->values()
            ->all();
    }

    protected function suspensionHistory(User $user, Collection $events): void
    {
        $acct = fn (?int $id) => $id ? (AdminPresenter::account(User::query()->find($id)?->profile_id)['acct'] ?? null) : null;

        AccountSuspension::query()
            ->where('user_id', $user->id)
            ->with('appeals')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->each(function (AccountSuspension $suspension) use ($events, $acct) {
                $events->push([
                    'type' => 'staff',
                    'text' => $suspension->ends_at ? 'Suspended until '.$suspension->ends_at->toFormattedDateString() : 'Suspended',
                    'detail' => $suspension->reason,
                    'at' => $suspension->created_at?->toJSON(),
                    'actor' => $acct($suspension->actor_id),
                ]);

                foreach ($suspension->appeals as $appeal) {
                    $events->push([
                        'type' => 'appeal',
                        'text' => 'Appealed the suspension',
                        'detail' => Str::limit($appeal->message, 160),
                        'at' => $appeal->created_at?->toJSON(),
                        'actor' => null,
                    ]);

                    if (in_array($appeal->status, [AccountSuspensionAppeal::APPROVED, AccountSuspensionAppeal::DISMISSED], true)) {
                        $events->push([
                            'type' => 'staff',
                            'text' => $appeal->status === AccountSuspensionAppeal::APPROVED ? 'Appeal accepted' : 'Appeal turned down',
                            'at' => $appeal->handled_at?->toJSON(),
                            'actor' => $acct($appeal->handled_by),
                        ]);
                    }
                }

                if ($suspension->deletion_requested_at) {
                    $events->push([
                        'type' => 'warning',
                        'text' => 'Asked to delete their account',
                        'at' => $suspension->deletion_requested_at->toJSON(),
                        'actor' => null,
                    ]);
                }

                if ($suspension->lifted_at && in_array($suspension->lifted_via, [AccountSuspensionService::VIA_STAFF, AccountSuspensionService::VIA_EXPIRED], true)) {
                    $events->push([
                        'type' => 'staff',
                        'text' => $suspension->lifted_via === AccountSuspensionService::VIA_EXPIRED ? 'Suspension ended' : 'Suspension lifted',
                        'at' => $suspension->lifted_at->toJSON(),
                        'actor' => $acct($suspension->lifted_by),
                    ]);
                }
            });
    }

    protected function notes(User $user, User $actor): array
    {
        return ModLog::query()
            ->where('object_uid', $user->id)
            ->whereNotNull('message')
            ->whereNull('action')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (ModLog $log) => [
                'id' => (string) $log->id,
                'message' => (string) $log->message,
                'author' => $log->user_username,
                'mine' => $log->user_id === $actor->id,
                'created_at' => $log->created_at?->toJSON(),
            ])
            ->all();
    }

    protected function similar(User $user): ?array
    {
        if (! $user->signup_asn) {
            return null;
        }

        $ids = User::query()
            ->where('signup_asn', $user->signup_asn)
            ->where('id', '!=', $user->id)
            ->where('created_at', '>', now()->subDays(7))
            ->limit(500)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return ['asn' => (int) $user->signup_asn, 'week' => 0, 'held' => 0];
        }

        return [
            'asn' => (int) $user->signup_asn,
            'week' => $ids->count(),
            'held' => AccountInterstitial::query()->where('type', 'post.autospam')->whereIn('user_id', $ids)->distinct()->count('user_id'),
        ];
    }

    protected function source(User $user): string
    {
        return match ($user->register_source) {
            'cur_onboarding' => 'Approved application',
            'app' => 'Mobile app',
            'mastodon' => 'Signed in with Mastodon',
            'oidc' => 'Single sign-on',
            AdminInvite::SOURCE, AdminInvite::SOURCE_VERIFY => 'Admin invite',
            default => CuratedRegister::query()->where('email', $user->email)->where('is_approved', true)->exists() ? 'Approved application' : 'Open registration',
        };
    }

    protected function maskIp(?string $ip, User $actor): ?string
    {
        if (! $ip) {
            return null;
        }

        if ($actor->is_admin) {
            return $ip;
        }

        if (str_contains($ip, ':')) {
            $parts = explode(':', $ip);

            return implode(':', array_slice($parts, 0, 3)).':••••';
        }

        $parts = explode('.', $ip);

        return count($parts) === 4 ? $parts[0].'.'.$parts[1].'.••.••' : '••••';
    }

    protected function protectedError(User $user, User $actor): ?string
    {
        if ($user->id === $actor->id) {
            return 'You cannot do this to your own account.';
        }

        if ($user->is_admin) {
            return 'Admins cannot be changed from here.';
        }

        if (! $actor->is_admin && StaffService::isStaff($user)) {
            return self::PROTECTED;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{note: string|null, ends_at: Carbon|null, appealable: bool}
     */
    protected function suspensionOptions(array $data): array
    {
        return [
            'note' => $data['note'] ?? null,
            'ends_at' => ! empty($data['ends_at']) ? Carbon::parse($data['ends_at']) : null,
            'appealable' => (bool) ($data['appealable'] ?? true),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function suspension(User $user): ?array
    {
        $suspension = AccountSuspension::query()->whereNull('lifted_at')->where('user_id', $user->id)->latest('id')->first();

        if (! $suspension) {
            return null;
        }

        $state = AccountSuspensionService::appealState($suspension);
        $appeal = $state['open'] ?? $state['last'];

        return [
            'since' => $suspension->created_at?->toJSON(),
            'ends_at' => $suspension->ends_at?->toJSON(),
            'reason' => $suspension->reason,
            'note' => $suspension->staff_note,
            'appealable' => $suspension->appealable,
            'by' => $suspension->actor_id ? (AdminPresenter::account(User::query()->find($suspension->actor_id)?->profile_id)['acct'] ?? null) : null,
            'deletion_requested_at' => $suspension->deletion_requested_at?->toJSON(),
            'appeal' => $appeal ? [
                'id' => (string) $appeal->id,
                'status' => $appeal->status,
                'message' => $appeal->message,
                'created_at' => $appeal->created_at?->toJSON(),
                'handled_at' => $appeal->handled_at?->toJSON(),
            ] : null,
            'next_appeal_at' => $state['next_at']?->toJSON(),
        ];
    }

    protected function apply(User $user, string $action, User $actor, array $data): ?string
    {
        $profile = $user->profile_id ? Profile::find($user->profile_id) : null;

        switch ($action) {
            case 'suspend':
                return AccountSuspensionService::suspend($user, $actor, $data['reason'] ?? null, $this->suspensionOptions($data));

            case 'update_suspension':
                return AccountSuspensionService::revise($user, $actor, [
                    'reason' => $data['reason'] ?? null,
                    ...$this->suspensionOptions($data),
                ]);

            case 'unsuspend':
                return AccountSuspensionService::unsuspend($user, $actor);

            case 'limit':
                return MemberRoleService::assign($user, 'limited', $actor);

            case 'unlimit':
                return MemberRoleService::assign($user, null, $actor);

            case 'make_member':
                return MemberRoleService::makeMember($user, $actor);

            case 'verify_email':
                if (! $user->email_verified_at) {
                    $user->email_verified_at = now();
                    $user->save();
                }

                return null;

            case 'password_reset':
                if (! $user->email || $user->status !== null) {
                    return 'Password resets can only be sent to active accounts.';
                }

                $status = Password::sendResetLink(['email' => $user->email]);

                return $status === Password::RESET_LINK_SENT ? null : 'A reset link was sent recently. Try again later.';

            case 'cw':
            case 'uncw':
            case 'autolink_off':
            case 'autolink_on':
            case 'unlist':
            case 'relist':
                if (! $profile) {
                    return 'This account has no profile.';
                }

                if ($action === 'uncw' && SensitiveProfileService::has($profile->id)) {
                    return 'Remove the sensitive profile label first. Sensitive profiles always have a content warning.';
                }

                match ($action) {
                    'cw' => $profile->cw = true,
                    'uncw' => $profile->cw = false,
                    'autolink_off' => $profile->no_autolink = true,
                    'autolink_on' => $profile->no_autolink = false,
                    'unlist' => $profile->unlisted = true,
                    'relist' => $profile->unlisted = false,
                };
                $profile->save();
                AccountService::del($profile->id);

                ModLogService::boot()
                    ->objectUid($user->id)
                    ->objectId($user->id)
                    ->objectType('App\User::class')
                    ->user($actor)
                    ->action('admin.user.moderate')
                    ->metadata(['action' => $action])
                    ->accessLevel('admin')
                    ->save();

                return null;

            case 'feed_hide':
            case 'feed_show':
                if (! $profile) {
                    return 'This account has no profile.';
                }

                if ($action === 'feed_hide') {
                    FeedFilterService::hide($profile, (int) $actor->profile_id, $data['reason'] ?? null);
                } else {
                    FeedFilterService::show($profile);
                }

                return null;

            case 'delete':
            case 'block_delete':
                if (! config('pixelfed.account_deletion')) {
                    return 'Account deletion is disabled on this server.';
                }

                if (! $profile) {
                    return 'This account has no profile.';
                }

                if (in_array($user->status, ['delete', 'deleted'], true)) {
                    return 'This account is already being deleted.';
                }

                if ($action === 'block_delete') {
                    if ($error = ModerationService::blockAndDeleteError($user, $profile)) {
                        return $error;
                    }

                    $result = RegistrationBlockService::blockAccount($user, true, $actor->id);
                    ModerationService::logBlockAndDelete($actor, $user, $result, true);
                }

                ModerationService::deleteLocalAccount($actor, $user, $profile);

                return null;
        }

        return 'Unknown action.';
    }

    protected function date($value): ?string
    {
        return $value ? now()->parse($value)->toJSON() : null;
    }
}
