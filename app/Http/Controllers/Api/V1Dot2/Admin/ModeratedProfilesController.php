<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Http\Resources\Admin\AdminModeratedProfileResource;
use App\Jobs\DeletePipeline\DeleteRemoteProfilePipeline;
use App\Models\ModeratedProfile;
use App\Models\Profile;
use App\Models\User;
use App\Services\AccountService;
use App\Services\SensitiveProfileService;
use App\Services\WebfingerService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class ModeratedProfilesController extends AdminApiController
{
    public const FILTERS = ['all', 'blocked', 'sensitive', 'unlisted'];

    private const PER_PAGE = 25;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'servers');

        $data = $request->validate([
            'filter' => ['sometimes', Rule::in(self::FILTERS)],
            'q' => 'sometimes|nullable|string|max:200',
            'domain' => 'sometimes|nullable|string|max:253',
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $filter = $data['filter'] ?? 'all';
        $page = (int) ($data['page'] ?? 1);
        $q = strtolower(trim((string) ($data['q'] ?? '')));
        $domain = strtolower(trim((string) ($data['domain'] ?? '')));

        $rules = $this->filtered($this->scoped($domain), $filter)
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.addcslashes(ltrim($q, '@'), '%_\\').'%';
                $w->where(fn ($m) => $m->where('profile_url', 'like', $like)->orWhere('domain', 'like', $like)->orWhere('note', 'like', $like));
            })
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $rules->count() > self::PER_PAGE;
        $rules = $rules->take(self::PER_PAGE);
        $profiles = $this->profiles($rules);

        return $this->json([
            'data' => $rules->map(fn (ModeratedProfile $rule) => $this->present($rule, $profiles))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'counts' => [
                'all' => $this->scoped($domain)->count(),
                'blocked' => $this->filtered($this->scoped($domain), 'blocked')->count(),
                'sensitive' => $this->filtered($this->scoped($domain), 'sensitive')->count(),
                'unlisted' => $this->filtered($this->scoped($domain), 'unlisted')->count(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $data = $request->validate([
            'account' => 'required|string|max:500',
            'blocked' => 'required|boolean',
            'sensitive' => 'required|boolean',
            'unlisted' => 'required|boolean',
            'note' => 'sometimes|nullable|string|max:500',
            ...$this->labelRules(),
        ]);

        $labeled = (bool) ($data['sensitive_profile'] ?? false);

        abort_unless($data['blocked'] || $data['sensitive'] || $data['unlisted'] || $labeled, 422, 'Pick at least one rule.');

        $this->checkLabels($data);

        $profile = $this->resolve(trim($data['account']));

        abort_unless($profile, 422, 'That profile could not be found. Use a profile link or @name@server.');

        $exists = ModeratedProfile::query()
            ->where(function ($w) use ($profile) {
                $w->where('profile_id', $profile->id);
                if ($profile->remote_url) {
                    $w->orWhere('profile_url', $profile->remote_url);
                }
            })
            ->exists();

        abort_if($exists, 422, 'This profile already has rules. Edit them instead.');

        $rule = new ModeratedProfile;
        $rule->profile_id = $profile->id;
        $rule->profile_url = $profile->remote_url;
        $rule->domain = $profile->domain;
        $rule->note = filled($data['note'] ?? null) ? trim((string) $data['note']) : null;
        $rule->is_banned = (bool) $data['blocked'];
        $rule->is_nsfw = (bool) $data['sensitive'] || $labeled;
        $rule->is_unlisted = (bool) $data['unlisted'];
        $rule->save();

        $this->apply($rule, ['blocked' => false, 'sensitive' => false, 'unlisted' => false]);
        $this->label($profile, $data, $actor);

        $this->audit($actor, 'moderated_profile.create', 'moderated_profile', (int) $rule->id, [
            'profile_url' => $rule->profile_url,
            'rules' => $this->flags($rule),
            'labels' => SensitiveProfileService::labels($rule->profile_id),
        ]);

        return $this->json($this->present($rule, $this->profiles(new Collection([$rule]))), 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $data = $request->validate([
            'blocked' => 'sometimes|boolean',
            'sensitive' => 'sometimes|boolean',
            'unlisted' => 'sometimes|boolean',
            'note' => 'sometimes|nullable|string|max:500',
            ...$this->labelRules(),
        ]);

        $this->checkLabels($data);

        $rule = ModeratedProfile::query()->findOrFail((int) $id);
        $before = $this->flags($rule);

        if (array_key_exists('blocked', $data)) {
            $rule->is_banned = (bool) $data['blocked'];
        }

        if (array_key_exists('sensitive', $data)) {
            $rule->is_nsfw = (bool) $data['sensitive'];
        }

        if (array_key_exists('unlisted', $data)) {
            $rule->is_unlisted = (bool) $data['unlisted'];
        }

        if (array_key_exists('note', $data)) {
            $rule->note = filled($data['note']) ? trim((string) $data['note']) : null;
        }

        if ($data['sensitive_profile'] ?? false) {
            $rule->is_nsfw = true;
        }

        $rule->save();
        $this->apply($rule, $before);

        if (array_key_exists('sensitive_profile', $data) && $rule->profile_id) {
            $profile = Profile::query()->find($rule->profile_id);

            if ($profile) {
                $this->label($profile, $data, $actor);
            }
        }

        $this->audit($actor, 'moderated_profile.update', 'moderated_profile', (int) $rule->id, [
            'profile_url' => $rule->profile_url,
            'before' => $before,
            'after' => $this->flags($rule),
            'labels' => SensitiveProfileService::labels($rule->profile_id),
        ]);

        return $this->json($this->present($rule, $this->profiles(new Collection([$rule]))));
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'servers', true);

        $rule = ModeratedProfile::query()->findOrFail((int) $id);
        $before = $this->flags($rule);

        $rule->is_banned = false;
        $rule->is_nsfw = false;
        $rule->is_unlisted = false;
        $this->apply($rule, $before);

        $profile = $rule->profile_id ? Profile::query()->find($rule->profile_id) : null;

        if ($profile) {
            SensitiveProfileService::clear($profile);
        }

        $this->audit($actor, 'moderated_profile.delete', 'moderated_profile', (int) $rule->id, [
            'profile_url' => $rule->profile_url,
            'rules' => $before,
        ]);

        $rule->delete();

        return $this->json(['deleted' => true]);
    }

    public function export(Request $request): JsonResponse
    {
        $this->staff($request, 'servers');

        return $this->json([
            '_pixelfed_export' => true,
            'meta' => [
                'ns' => 'https://pixelfed.org',
                'origin' => config('pixelfed.domain.app'),
                'date' => now()->format('c'),
                'type' => 'moderated-profiles',
                'version' => '1.0',
            ],
            'data' => AdminModeratedProfileResource::collection(ModeratedProfile::query()->orderBy('id')->get())->resolve($request),
        ]);
    }

    private function labelRules(): array
    {
        return [
            'sensitive_profile' => 'sometimes|boolean',
            'labels' => 'sometimes|array',
            'labels.*' => ['string', Rule::in(SensitiveProfileService::LABELS)],
            'label_note' => 'sometimes|nullable|string|max:'.SensitiveProfileService::NOTE_MAX,
        ];
    }

    private function checkLabels(array $data): void
    {
        if (! ($data['sensitive_profile'] ?? false)) {
            return;
        }

        $labels = SensitiveProfileService::sanitize($data['labels'] ?? []);

        abort_if($labels === [], 422, 'Pick what the profile includes.');
        abort_if(in_array('other', $labels, true) && blank($data['label_note'] ?? null), 422, 'Describe what Other covers.');
    }

    private function label(Profile $profile, array $data, User $actor): void
    {
        if ($data['sensitive_profile'] ?? false) {
            SensitiveProfileService::set($profile, $data['labels'] ?? [], $data['label_note'] ?? null, (int) $actor->id);
        } elseif (array_key_exists('sensitive_profile', $data)) {
            SensitiveProfileService::clear($profile);
        }
    }

    private function resolve(string $value): ?Profile
    {
        $local = strtolower((string) config('pixelfed.domain.app'));

        if (str_starts_with($value, 'https://')) {
            $host = strtolower((string) parse_url($value, PHP_URL_HOST));

            abort_if($host === '' || $host === $local, 422, 'Rules here are for people on other servers. Use Users for people on this server.');

            $profile = Profile::query()->where('remote_url', $value)->first();

            if (! $profile) {
                try {
                    $profile = Helpers::profileFetch($value);
                } catch (Throwable) {
                    $profile = null;
                }
            }

            return $profile && $profile->domain ? $profile : null;
        }

        $acct = ltrim($value, '@');

        if (! preg_match('/^[a-z0-9_.\-]+@[a-z0-9.\-]+\.[a-z]{2,}$/i', $acct)) {
            return null;
        }

        [, $host] = explode('@', $acct, 2);

        abort_if(strtolower($host) === $local, 422, 'Rules here are for people on other servers. Use Users for people on this server.');

        $profile = Profile::query()->where('username', '@'.$acct)->first();

        if (! $profile) {
            try {
                $account = WebfingerService::lookup('@'.$acct);
                $profile = is_array($account) && isset($account['id']) ? Profile::query()->find((int) $account['id']) : null;
            } catch (Throwable) {
                $profile = null;
            }
        }

        return $profile && $profile->domain ? $profile : null;
    }

    /**
     * @param  array{blocked: bool, sensitive: bool, unlisted: bool}  $before
     */
    private function apply(ModeratedProfile $rule, array $before): void
    {
        $profile = $rule->profile_id ? Profile::query()->find($rule->profile_id) : null;

        if (! $profile || ! $profile->domain) {
            return;
        }

        $after = $this->flags($rule);

        if ($before['sensitive'] !== $after['sensitive'] || $before['unlisted'] !== $after['unlisted']) {
            $profile->cw = $after['sensitive'];
            $profile->unlisted = $after['unlisted'];
            $profile->save();
            AccountService::del($profile->id);
        }

        if (! $before['blocked'] && $after['blocked'] && $profile->status !== 'delete') {
            DeleteRemoteProfilePipeline::dispatch($profile)->onQueue('high');
        }
    }

    /**
     * @return array{blocked: bool, sensitive: bool, unlisted: bool}
     */
    private function flags(ModeratedProfile $rule): array
    {
        return [
            'blocked' => (bool) $rule->is_banned,
            'sensitive' => (bool) $rule->is_nsfw,
            'unlisted' => (bool) $rule->is_unlisted,
        ];
    }

    /**
     * @return Builder<ModeratedProfile>
     */
    private function scoped(string $domain): Builder
    {
        return ModeratedProfile::query()->when($domain !== '', fn ($w) => $w->where('domain', $domain));
    }

    /**
     * @param  Builder<ModeratedProfile>  $query
     * @return Builder<ModeratedProfile>
     */
    private function filtered(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'blocked' => $query->where('is_banned', true),
            'sensitive' => $query->where('is_nsfw', true),
            'unlisted' => $query->where('is_unlisted', true),
            default => $query,
        };
    }

    /**
     * @param  Collection<int, ModeratedProfile>  $rules
     * @return array<int, Profile>
     */
    private function profiles(Collection $rules): array
    {
        $ids = $rules->pluck('profile_id')->filter()->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        return Profile::withTrashed()
            ->whereIn('id', $ids)
            ->get(['id', 'username', 'name', 'remote_url', 'domain', 'status'])
            ->keyBy('id')
            ->all();
    }

    /**
     * @param  array<int, Profile>  $profiles
     * @return array<string, mixed>
     */
    private function present(ModeratedProfile $rule, array $profiles): array
    {
        $profile = $rule->profile_id ? ($profiles[$rule->profile_id] ?? null) : null;
        $account = $profile && $profile->status !== 'delete' ? AccountService::get($profile->id, true) : null;
        $domain = $rule->domain ?: (string) parse_url((string) $rule->profile_url, PHP_URL_HOST);

        $acct = $profile && is_string($profile->username) && str_contains($profile->username, '@')
            ? ltrim($profile->username, '@')
            : $this->acctFromUrl((string) $rule->profile_url, $domain);

        return [
            'id' => (string) $rule->id,
            'url' => $rule->profile_url,
            'domain' => $domain ?: null,
            'acct' => $acct,
            'name' => $profile?->name ?: null,
            'emojis' => is_array($account) ? ($account['emojis'] ?? []) : [],
            'avatar' => is_array($account) ? ($account['avatar'] ?? null) : null,
            'profile_id' => $profile && $profile->status !== 'delete' ? (string) $profile->id : null,
            'removed' => ! $profile || $profile->status === 'delete' || $profile->trashed(),
            'note' => $rule->note,
            'blocked' => (bool) $rule->is_banned,
            'sensitive' => (bool) $rule->is_nsfw,
            'unlisted' => (bool) $rule->is_unlisted,
            'sensitive_profile' => SensitiveProfileService::labels($rule->profile_id),
            'created_at' => $rule->created_at?->toIso8601String(),
        ];
    }

    private function acctFromUrl(string $url, string $domain): ?string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        if ($path === '' || $domain === '') {
            return null;
        }

        $last = basename($path);

        return ltrim($last, '@').'@'.$domain;
    }
}
