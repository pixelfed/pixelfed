<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Mail\CuratedRegisterAcceptUser;
use App\Mail\CuratedRegisterRejectUser;
use App\Mail\CuratedRegisterRequestDetailsFromUser;
use App\Models\CuratedRegister;
use App\Models\CuratedRegisterActivity;
use App\Models\CuratedRegisterTemplate;
use App\Models\Profile;
use App\Models\User;
use App\Services\Admin\AdminPresenter;
use App\Services\CuratedOnboardingService;
use App\Services\IpDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class OnboardingController extends AdminApiController
{
    public const STATUSES = ['open', 'asked', 'decided', 'unverified'];

    private const PER_PAGE = 20;

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding');

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $status = $data['status'] ?? 'open';
        $page = (int) ($data['page'] ?? 1);

        $items = $this->scoped($status)
            ->when($status === 'decided', fn ($q) => $q->orderByDesc('action_taken_at'), fn ($q) => $q->orderBy('id'))
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $items->count() > self::PER_PAGE;

        return $this->json([
            'data' => $items->take(self::PER_PAGE)->map(fn (CuratedRegister $record) => $this->row($record, $actor))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => $this->stats(),
        ]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding');

        return $this->json($this->detail(CuratedRegister::query()->findOrFail((int) $id), $actor));
    }

    public function approve(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding', true);
        $record = $this->openRecord($id);

        if (blank($record->username) || blank($record->password)) {
            return $this->json(['message' => 'This application has no username or password saved, so it cannot be approved. Reject it and ask them to apply again.'], 422);
        }

        $taken = User::withTrashed()->where('username', $record->username)->exists()
            || Profile::withTrashed()->whereNull('domain')->where('username', $record->username)->exists();
        $emailUsed = User::withTrashed()->where('email', $record->email)->exists();

        if ($taken && ! $emailUsed) {
            return $this->json(['message' => 'Someone took the username @'.$record->username.' while they waited. Ask them to apply again with another name.'], 422);
        }

        $record->is_approved = true;
        $record->is_closed = true;
        $record->action_taken_at = now();
        $record->approved_by_admin_id = $actor->id;
        $record->save();

        if (! $emailUsed) {
            User::create([
                'name' => $record->username,
                'username' => $record->username,
                'email' => $record->email,
                'password' => $record->password,
                'app_register_ip' => $record->ip_address,
                'email_verified_at' => now(),
                'register_source' => 'cur_onboarding',
            ]);

            try {
                Mail::to($record->email)->send(new CuratedRegisterAcceptUser($record));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->done();
        $this->audit($actor, 'onboarding.approve', 'application', $record->id, ['username' => $record->username]);

        return $this->json($this->detail($record->refresh(), $actor));
    }

    public function reject(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding', true);

        $data = $request->validate([
            'notify' => 'sometimes|boolean',
        ]);

        $record = $this->openRecord($id, true);
        $verified = $record->email_verified_at !== null;
        $notify = $verified && (bool) ($data['notify'] ?? true);

        $record->is_rejected = true;
        $record->is_closed = true;
        $record->action_taken_at = now();
        $record->save();

        if ($notify) {
            try {
                Mail::to($record->email)->send(new CuratedRegisterRejectUser($record));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->done();
        $this->audit($actor, $verified ? 'onboarding.reject' : 'onboarding.close', 'application', $record->id, [
            'username' => $record->username,
            'notified' => $notify,
        ]);

        return $this->json($this->detail($record->refresh(), $actor));
    }

    public function closeExpired(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding', true);

        $closed = CuratedOnboardingService::closeExpired();

        $this->done();
        $this->audit($actor, 'onboarding.close_expired', null, null, ['closed' => $closed]);

        return $this->json(['closed' => $closed, 'stats' => $this->stats()]);
    }

    public function message(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding', true);

        $data = $request->validate([
            'message' => 'required|string|min:5|max:3000',
        ]);

        $record = $this->openRecord($id);

        $activity = new CuratedRegisterActivity;
        $activity->register_id = $record->id;
        $activity->admin_id = $actor->id;
        $activity->secret_code = Str::random(32);
        $activity->type = 'request_details';
        $activity->from_admin = true;
        $activity->message = trim($data['message']);

        try {
            DB::transaction(function () use ($record, $activity) {
                $activity->save();
                Mail::to($record->email)->send(new CuratedRegisterRequestDetailsFromUser($record, $activity));
            });
        } catch (Throwable $e) {
            report($e);

            return $this->json(['message' => 'The email could not be sent. Check the mail settings and try again.'], 502);
        }

        $record->is_awaiting_more_info = true;
        $record->user_has_responded = false;
        $record->save();

        $this->done();
        $this->audit($actor, 'onboarding.ask', 'application', $record->id, ['username' => $record->username]);

        return $this->json($this->detail($record->refresh(), $actor));
    }

    public function templates(Request $request): JsonResponse
    {
        $this->staff($request, 'onboarding');

        $all = $request->boolean('all');

        return $this->json(
            CuratedRegisterTemplate::query()
                ->when(! $all, fn ($query) => $query->where('is_active', true))
                ->orderBy('order')
                ->orderBy('id')
                ->get()
                ->map(fn (CuratedRegisterTemplate $template) => $this->presentTemplate($template))
                ->values()
                ->all()
        );
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding', true);

        $data = $this->validateTemplate($request);

        $template = CuratedRegisterTemplate::query()->create([
            'name' => $data['name'],
            'description' => $data['description'],
            'content' => $data['content'],
            'is_active' => $data['active'],
            'order' => ((int) CuratedRegisterTemplate::query()->max('order')) + 1,
        ]);

        $this->audit($actor, 'onboarding.template_create', 'curated_register_template', (int) $template->id, ['name' => $template->name]);

        return $this->json($this->presentTemplate($template), 201);
    }

    public function updateTemplate(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding', true);

        $template = CuratedRegisterTemplate::query()->findOrFail((int) $id);
        $data = $this->validateTemplate($request);

        $template->name = $data['name'];
        $template->description = $data['description'];
        $template->content = $data['content'];
        $template->is_active = $data['active'];
        $template->save();

        $this->audit($actor, 'onboarding.template_update', 'curated_register_template', (int) $template->id, ['name' => $template->name]);

        return $this->json($this->presentTemplate($template));
    }

    public function destroyTemplate(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding', true);

        $template = CuratedRegisterTemplate::query()->findOrFail((int) $id);
        $name = $template->name;
        $template->delete();

        $this->audit($actor, 'onboarding.template_delete', 'curated_register_template', (int) $id, ['name' => $name]);

        return $this->json(['deleted' => true]);
    }

    public function orderTemplates(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'onboarding', true);

        $data = $request->validate([
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'required|integer|min:1',
        ]);

        foreach (array_values($data['ids']) as $index => $id) {
            CuratedRegisterTemplate::query()->whereKey((int) $id)->update(['order' => $index + 1]);
        }

        $this->audit($actor, 'onboarding.template_order');

        return $this->templates($request->merge(['all' => 1]));
    }

    /**
     * @return array{name: string, description: string|null, content: string, active: bool}
     */
    private function validateTemplate(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|min:1|max:30',
            'description' => 'sometimes|nullable|string|max:1000',
            'content' => 'required|string|min:5|max:3000',
            'active' => 'required|boolean',
        ]);

        return [
            'name' => trim(strip_tags($data['name'])),
            'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim(strip_tags((string) $data['description'])) : null,
            'content' => trim((string) $data['content']),
            'active' => (bool) $data['active'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTemplate(CuratedRegisterTemplate $template): array
    {
        return [
            'id' => (string) $template->id,
            'name' => (string) $template->name,
            'description' => $template->description,
            'content' => (string) $template->content,
            'active' => (bool) $template->is_active,
            'order' => (int) $template->order,
        ];
    }

    protected function scoped(string $status): Builder
    {
        return CuratedRegister::query()->where(function ($q) use ($status) {
            match ($status) {
                'open' => $q->where('is_rejected', false)
                    ->where('is_closed', false)
                    ->whereNotNull('email_verified_at')
                    ->where(fn ($w) => $w->where('user_has_responded', true)->orWhere('is_awaiting_more_info', false)),
                'asked' => $q->where('is_closed', false)
                    ->where('is_rejected', false)
                    ->where('is_awaiting_more_info', true)
                    ->where('user_has_responded', false),
                'decided' => $q->where('is_closed', true),
                'unverified' => $q->where('is_closed', false)->whereNull('email_verified_at'),
            };
        });
    }

    protected function openRecord($id, bool $allowUnverified = false): CuratedRegister
    {
        $record = CuratedRegister::query()->findOrFail((int) $id);

        abort_if($record->is_closed, 422, 'This application was already decided.');
        abort_if(! $allowUnverified && $record->email_verified_at === null, 422, 'They have not verified their email address yet.');

        return $record;
    }

    protected function row(CuratedRegister $record, User $actor): array
    {
        return [
            'id' => (string) $record->id,
            'username' => $record->username,
            'email' => AdminPresenter::email($record->email, $actor),
            'answer' => AdminPresenter::text($record->reason_to_join, 2000),
            'created_at' => $record->created_at?->toJSON(),
            'email_verified' => $record->email_verified_at !== null,
            'state' => match (true) {
                (bool) $record->is_approved && (bool) $record->is_closed => 'approved',
                (bool) $record->is_rejected && $record->email_verified_at === null => 'closed',
                (bool) $record->is_rejected => 'rejected',
                $record->email_verified_at === null => 'unverified',
                (bool) $record->is_awaiting_more_info && ! $record->user_has_responded => 'asked',
                (bool) $record->user_has_responded => 'replied',
                default => 'waiting',
            },
            'decided_at' => $record->action_taken_at?->toJSON(),
        ];
    }

    protected function detail(CuratedRegister $record, User $actor): array
    {
        $network = $record->ip_address ? IpDataService::lookup($record->ip_address) : null;
        $inviter = $record->invited_by ? User::find($record->invited_by) : null;
        $approver = $record->approved_by_admin_id ? User::find($record->approved_by_admin_id) : null;

        $activities = CuratedRegisterActivity::query()
            ->where('register_id', $record->id)
            ->where('type', '!=', 'user_resend_email_confirmation')
            ->orderBy('id')
            ->get();
        $admins = User::query()->whereIn('id', $activities->pluck('admin_id')->filter()->unique())->pluck('username', 'id');

        return [
            'email' => $record->email,
        ] + $this->row($record, $actor) + [
            'country' => $network['country']['name'] ?? null,
            'network' => isset($network['asn']['number']) ? trim('AS'.$network['asn']['number'].' '.($network['asn']['org'] ?? $network['asn']['name'] ?? '')) : null,
            'invited_by' => $inviter?->username,
            'decided_by' => $approver?->username,
            'thread' => $activities->map(fn (CuratedRegisterActivity $activity) => [
                'id' => (string) $activity->id,
                'from' => $activity->from_user ? 'applicant' : 'staff',
                'author' => $activity->from_user ? $record->username : ($admins[$activity->admin_id] ?? null),
                'message' => (string) $activity->message,
                'created_at' => $activity->created_at?->toJSON(),
            ])->values()->all(),
        ];
    }

    protected function stats(): array
    {
        return Cache::remember(CuratedOnboardingService::STATS_KEY, 60, function () {
            $decided = CuratedRegister::query()
                ->where('is_closed', true)
                ->whereNotNull('email_verified_at')
                ->where('action_taken_at', '>=', now()->subDays(30))
                ->get(['id', 'is_approved', 'is_rejected', 'created_at', 'email_verified_at', 'action_taken_at']);

            return [
                'open' => $this->scoped('open')->count(),
                'asked' => $this->scoped('asked')->count(),
                'unverified' => $this->scoped('unverified')->count(),
                'expired' => CuratedOnboardingService::expiredQuery()->count(),
                'approved_month' => $decided->where('is_approved', true)->count(),
                'rejected_month' => $decided->where('is_rejected', true)->count(),
                'average_wait' => CuratedOnboardingService::averageWait($decided),
            ];
        });
    }

    protected function done(): void
    {
        CuratedOnboardingService::forgetStats();
    }
}
