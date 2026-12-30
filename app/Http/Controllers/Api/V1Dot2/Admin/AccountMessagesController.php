<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\AdminAuditLog;
use App\Models\DmConversation;
use App\Models\DmConversationParticipant;
use App\Models\DmMessage;
use App\Models\Profile;
use App\Models\Report;
use App\Models\User;
use App\Services\Admin\AccountContentService;
use App\Services\Admin\AdminPresenter;
use App\Services\DirectMessagePayloadService;
use App\Services\DirectMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * Direct messages stay private: staff see who an account talked to and
 * when. Admins can open one conversation at a time for a while after
 * giving a reason, and every opening is kept in the audit log.
 */
class AccountMessagesController extends AdminApiController
{
    public const REASONS = ['report', 'investigation', 'legal'];

    public const GRANT_MINUTES = 30;

    public const ONLY_ADMINS = 'Only admins can open messages.';

    private const PER_PAGE = 25;

    private const MESSAGES_PER_PAGE = 50;

    private const GRANT_KEY = 'pf:admin:dm-grant:';

    public function local(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.view');
        [$profile, $user] = $this->localAccount($id);

        return $this->index($request, $actor, $profile, $user);
    }

    public function remote(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'users.view');

        return $this->index($request, $actor, $this->remoteAccount($id), null);
    }

    public function localShow(Request $request, $id, $conversationId): JsonResponse
    {
        $actor = $this->admin($request);
        [$profile] = $this->localAccount($id);

        return $this->show($request, $actor, $profile, $conversationId);
    }

    public function remoteShow(Request $request, $id, $conversationId): JsonResponse
    {
        $actor = $this->admin($request);

        return $this->show($request, $actor, $this->remoteAccount($id), $conversationId);
    }

    public function localUnlock(Request $request, $id, $conversationId): JsonResponse
    {
        $actor = $this->admin($request, true);
        [$profile, $user] = $this->localAccount($id);

        return $this->unlock($request, $actor, $profile, $user, $conversationId);
    }

    public function remoteUnlock(Request $request, $id, $conversationId): JsonResponse
    {
        $actor = $this->admin($request, true);

        return $this->unlock($request, $actor, $this->remoteAccount($id), null, $conversationId);
    }

    public function localRemove(Request $request, $id, $conversationId, $messageId): JsonResponse
    {
        $actor = $this->admin($request, true);
        [$profile, $user] = $this->localAccount($id);

        return $this->remove($actor, $profile, $user, $conversationId, $messageId);
    }

    public function remoteRemove(Request $request, $id, $conversationId, $messageId): JsonResponse
    {
        $actor = $this->admin($request, true);

        return $this->remove($actor, $this->remoteAccount($id), null, $conversationId, $messageId);
    }

    protected function index(Request $request, User $actor, Profile $profile, ?User $user): JsonResponse
    {
        $data = $request->validate([
            'page' => 'sometimes|integer|min:1|max:4000',
        ]);

        $page = (int) ($data['page'] ?? 1);
        $conversations = DmConversation::query()
            ->join('dm_conversation_participants', 'dm_conversation_participants.conversation_id', '=', 'dm_conversations.id')
            ->where('dm_conversation_participants.profile_id', $profile->id)
            ->orderByDesc('dm_conversations.last_message_at')
            ->orderByDesc('dm_conversations.id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get(['dm_conversations.*', 'dm_conversation_participants.state as account_state']);

        $more = $conversations->count() > self::PER_PAGE;
        $conversations = $conversations->take(self::PER_PAGE)->values();

        return $this->json([
            'data' => $this->rows($conversations, $profile, $actor),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $more,
            ],
            'can_read' => (bool) $actor->is_admin,
            'grant_minutes' => self::GRANT_MINUTES,
            'opened' => $page === 1 ? $this->openings($profile, $user) : [],
        ]);
    }

    protected function show(Request $request, User $actor, Profile $profile, $conversationId): JsonResponse
    {
        $data = $request->validate([
            'before' => 'sometimes|nullable|string|regex:/^\d{1,20}$/',
        ]);

        $conversation = $this->conversation($profile, $conversationId);
        $until = $this->grantUntil($actor, (int) $conversation->id);

        abort_unless($until, 403, 'Open this conversation with a reason first.');

        $messages = DmMessage::query()
            ->with('media')
            ->where('conversation_id', $conversation->id)
            ->when(! empty($data['before']), fn ($q) => $q->where('id', '<', $data['before']))
            ->orderByDesc('id')
            ->limit(self::MESSAGES_PER_PAGE + 1)
            ->get();

        $more = $messages->count() > self::MESSAGES_PER_PAGE;
        $messages = $messages->take(self::MESSAGES_PER_PAGE)->reverse()->values();
        $payload = app(DirectMessagePayloadService::class);
        $senders = $this->accounts($messages->pluck('profile_id')->unique()->all());

        return $this->json([
            'conversation' => $this->rows(collect([$conversation]), $profile, $actor)[0],
            'messages' => $messages->map(fn (DmMessage $message) => $payload->message($message, (int) $profile->id) + [
                'sender' => $senders[$message->profile_id] ?? null,
            ])->all(),
            'meta' => [
                'before' => $more ? (string) $messages->first()?->id : null,
            ],
            'unlocked_until' => $until->toJSON(),
        ]);
    }

    protected function unlock(Request $request, User $actor, Profile $profile, ?User $user, $conversationId): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(self::REASONS)],
            'report_id' => 'required_if:reason,report|nullable|integer',
            'note' => 'required_unless:reason,report|nullable|string|max:500',
        ], [
            'report_id.required_if' => 'Pick the report you are looking into.',
            'note.required_unless' => 'Write a short note so other admins know why.',
        ]);

        $conversation = $this->conversation($profile, $conversationId);
        $reportId = null;

        if ($data['reason'] === 'report') {
            $reportId = (int) $data['report_id'];

            abort_unless(
                $this->reports($profile, collect([$conversation]))->flatten(1)->contains(fn (array $report) => (int) $report['id'] === $reportId),
                422,
                'That report is not about this conversation.'
            );
        }

        $until = now()->addMinutes(self::GRANT_MINUTES);
        Cache::put($this->grantKey($actor, (int) $conversation->id), $until->getTimestamp(), $until);

        $note = isset($data['note']) ? trim(strip_tags((string) $data['note'])) : null;

        $this->audit($actor, 'messages.open', $user ? 'user' : 'profile', (int) ($user ? $user->id : $profile->id), array_filter([
            'acct' => ltrim((string) $profile->username, '@'),
            'conversation_id' => (string) $conversation->id,
            'reason' => $data['reason'],
            'report_id' => $reportId,
            'note' => $note !== '' ? $note : null,
        ]));

        return $this->json(['unlocked_until' => $until->toJSON()]);
    }

    protected function remove(User $actor, Profile $profile, ?User $user, $conversationId, $messageId): JsonResponse
    {
        $conversation = $this->conversation($profile, $conversationId);

        abort_unless($this->grantUntil($actor, (int) $conversation->id), 403, 'Open this conversation with a reason first.');
        abort_unless(is_numeric($messageId), 404);

        $message = DmMessage::query()
            ->where('conversation_id', $conversation->id)
            ->findOrFail((int) $messageId);

        $sender = AdminPresenter::account((int) $message->profile_id)['acct'] ?? null;

        app(DirectMessageService::class)->deleteMessage($message);

        Report::query()
            ->where('object_type', DmMessage::class)
            ->where('object_id', $message->id)
            ->whereNull('admin_seen')
            ->update(['admin_seen' => now()]);

        AccountContentService::forgetCounts($profile);

        $this->audit($actor, 'messages.remove', $user ? 'user' : 'profile', (int) ($user ? $user->id : $profile->id), array_filter([
            'acct' => ltrim((string) $profile->username, '@'),
            'conversation_id' => (string) $conversation->id,
            'message_id' => (string) $message->id,
            'sender' => $sender,
        ]));

        return $this->json(['removed' => true, 'id' => (string) $message->id]);
    }

    protected function admin(Request $request, bool $write = false): User
    {
        $actor = $this->staff($request, 'users.view', $write);

        abort_unless($actor->is_admin, 403, self::ONLY_ADMINS);

        return $actor;
    }

    protected function conversation(Profile $profile, $conversationId): DmConversation
    {
        abort_unless(is_numeric($conversationId), 404);

        $conversation = DmConversation::query()->findOrFail((int) $conversationId);

        abort_unless(
            DmConversationParticipant::query()
                ->where('conversation_id', $conversation->id)
                ->where('profile_id', $profile->id)
                ->exists(),
            404
        );

        return $conversation;
    }

    protected function grantKey(User $actor, int $conversationId): string
    {
        return self::GRANT_KEY.$actor->id.':'.$conversationId;
    }

    protected function grantUntil(User $actor, int $conversationId): ?Carbon
    {
        $until = Cache::get($this->grantKey($actor, $conversationId));

        if (! is_numeric($until)) {
            return null;
        }

        $until = (int) $until;

        return $until > now()->getTimestamp() ? Carbon::createFromTimestamp($until) : null;
    }

    /**
     * @param  Collection<int, DmConversation>  $conversations
     * @return list<array<string, mixed>>
     */
    protected function rows(Collection $conversations, Profile $profile, User $actor): array
    {
        if ($conversations->isEmpty()) {
            return [];
        }

        $ids = $conversations->pluck('id')->map(fn ($id) => (int) $id)->all();
        $participants = DmConversationParticipant::query()
            ->whereIn('conversation_id', $ids)
            ->get(['conversation_id', 'profile_id', 'state']);
        $accounts = $this->accounts($participants->pluck('profile_id')->unique()->all());
        $totals = DmMessage::query()
            ->whereIn('conversation_id', $ids)
            ->selectRaw('conversation_id, count(*) as total, count(case when profile_id = ? then 1 end) as mine', [$profile->id])
            ->groupBy('conversation_id')
            ->get()
            ->keyBy('conversation_id');
        $reports = $this->reports($profile, $conversations, $participants);

        return $conversations->map(function (DmConversation $conversation) use ($participants, $accounts, $totals, $reports, $profile, $actor) {
            $others = $participants
                ->where('conversation_id', $conversation->id)
                ->where('profile_id', '!=', $profile->id);
            $state = $conversation->getAttribute('account_state')
                ?? $participants->where('conversation_id', $conversation->id)->firstWhere('profile_id', $profile->id)?->state;
            $total = $totals->get($conversation->id);
            $until = $actor->is_admin ? $this->grantUntil($actor, (int) $conversation->id) : null;

            return [
                'id' => (string) $conversation->id,
                'type' => $conversation->isGroup() ? 'group' : 'dm',
                'name' => $conversation->name,
                'participants' => $others->take(5)->map(fn ($row) => $accounts[$row->profile_id] ?? null)->filter()->values()->all(),
                'participant_count' => $others->count(),
                'messages' => (int) ($total?->getAttribute('total') ?? 0),
                'from_account' => (int) ($total?->getAttribute('mine') ?? 0),
                'last_message_at' => $conversation->last_message_at ? Carbon::parse($conversation->last_message_at)->toJSON() : null,
                'state' => $state ?: DmConversationParticipant::STATE_ACTIVE,
                'reports' => $reports->get((int) $conversation->id, []),
                'unlocked_until' => $until?->toJSON(),
            ];
        })->values()->all();
    }

    /**
     * Open reports staff can point to when opening a conversation: reports
     * about one of its messages, and reports against the account filed by
     * someone in it.
     *
     * @param  Collection<int, DmConversation>  $conversations
     * @param  Collection<int, DmConversationParticipant>|null  $participants
     * @return Collection<int, list<array<string, mixed>>>
     */
    protected function reports(Profile $profile, Collection $conversations, ?Collection $participants = null): Collection
    {
        $ids = $conversations->pluck('id')->map(fn ($id) => (int) $id)->all();
        $participants ??= DmConversationParticipant::query()->whereIn('conversation_id', $ids)->get(['conversation_id', 'profile_id']);

        $byMessage = Report::query()
            ->whereNull('reports.admin_seen')
            ->where('reports.object_type', DmMessage::class)
            ->join('dm_messages', 'dm_messages.id', '=', 'reports.object_id')
            ->whereIn('dm_messages.conversation_id', $ids)
            ->get(['reports.id', 'reports.profile_id', 'reports.type', 'reports.created_at', 'dm_messages.conversation_id']);

        $againstAccount = Report::query()
            ->whereNull('admin_seen')
            ->where('reported_profile_id', $profile->id)
            ->whereIn('profile_id', $participants->pluck('profile_id')->unique()->all())
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'profile_id', 'type', 'created_at']);

        $out = collect();

        foreach ($ids as $id) {
            $members = $participants->where('conversation_id', $id)->pluck('profile_id')->map(fn ($pid) => (int) $pid)->all();
            $rows = $byMessage->where('conversation_id', $id)
                ->concat($againstAccount->filter(fn (Report $report) => in_array((int) $report->profile_id, $members, true)))
                ->unique('id')
                ->sortByDesc('id')
                ->take(5)
                ->map(fn (Report $report) => [
                    'id' => (string) $report->id,
                    'reporter' => AdminPresenter::account((int) $report->profile_id)['acct'] ?? null,
                    'reason' => $report->type ?: 'other',
                    'about_message' => $report->getAttribute('conversation_id') !== null,
                    'created_at' => $report->created_at?->toJSON(),
                ])
                ->values()
                ->all();

            if ($rows) {
                $out->put($id, $rows);
            }
        }

        return $out;
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<int, array<string, mixed>>
     */
    protected function accounts(array $ids): array
    {
        $out = [];

        foreach ($ids as $id) {
            $account = AdminPresenter::account((int) $id);

            if ($account) {
                $out[(int) $id] = [
                    'id' => $account['id'],
                    'acct' => $account['acct'],
                    'display_name' => $account['display_name'],
                    'emojis' => $account['emojis'],
                    'avatar' => $account['avatar'],
                    'local' => $account['local'],
                ];
            }
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function openings(Profile $profile, ?User $user): array
    {
        return AdminAuditLog::query()
            ->whereIn('action', ['messages.open', 'messages.remove'])
            ->where('target_type', $user ? 'user' : 'profile')
            ->where('target_id', $user ? $user->id : $profile->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (AdminAuditLog $log) => [
                'id' => (string) $log->id,
                'action' => $log->action === 'messages.remove' ? 'remove' : 'open',
                'actor' => AdminPresenter::account(User::query()->find($log->user_id)?->profile_id)['acct'] ?? null,
                'reason' => $log->meta['reason'] ?? null,
                'note' => $log->meta['note'] ?? null,
                'conversation_id' => $log->meta['conversation_id'] ?? null,
                'created_at' => $log->created_at?->toJSON(),
            ])
            ->values()
            ->all();
    }
}
