<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Mail\AdminMessageResponse;
use App\Models\Contact;
use App\Models\User;
use App\Services\Admin\AdminOverviewService;
use App\Services\Admin\AdminPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MessagesController extends AdminApiController
{
    public const REPLY_MAX = 500;

    private const PER_PAGE = 30;

    public function index(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'messages');

        $data = $request->validate([
            'status' => 'sometimes|in:open,closed,all',
            'page' => 'sometimes|integer|min:1|max:1000',
        ]);

        $status = $data['status'] ?? 'open';
        $page = (int) ($data['page'] ?? 1);

        $items = $this->scoped($status)
            ->with('user')
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $items->count() > self::PER_PAGE;

        return $this->json([
            'data' => $items->take(self::PER_PAGE)->map(fn (Contact $contact) => $this->present($contact, $actor))->values()->all(),
            'meta' => [
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => $hasMore,
            ],
            'stats' => [
                'open' => $this->scoped('open')->count(),
                'waiting' => $this->scoped('open')->where('response_requested', true)->count(),
            ],
            'reply_from' => config('mail.from.address'),
            'reply_max' => self::REPLY_MAX,
        ]);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'messages');

        return $this->json($this->present(Contact::with('user')->findOrFail((int) $id), $actor));
    }

    public function reply(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'messages', true);

        $data = $request->validate([
            'message' => 'required|string|min:1|max:'.self::REPLY_MAX,
        ]);

        $contact = Contact::with('user')->findOrFail((int) $id);

        if ($contact->responded_at) {
            return $this->json(['error' => 'This message already has a reply.'], 422);
        }

        $user = $this->sender($contact);

        if (! $user || ! $user->email) {
            return $this->json(['error' => 'This account was deleted, so there is no one to reply to.'], 422);
        }

        $contact->response = trim($data['message']);
        $contact->read_at = now();
        $contact->responded_at = now();

        try {
            Mail::to($user->email)->send(new AdminMessageResponse($contact));
        } catch (Throwable $e) {
            report($e);

            return $this->json(['error' => 'The email could not be sent. Check the mail settings and try again.'], 502);
        }

        $contact->save();
        AdminOverviewService::forgetCounts();

        $this->audit($actor, 'message.reply', 'message', $contact->id, ['account' => $user->username]);

        return $this->json($this->present($contact, $actor));
    }

    public function resolve(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'messages', true);

        $data = $request->validate([
            'resolved' => 'required|boolean',
        ]);

        $contact = Contact::with('user')->findOrFail((int) $id);
        $resolved = (bool) $data['resolved'];

        if ($resolved !== ($contact->read_at !== null)) {
            $contact->read_at = $resolved ? now() : null;
            $contact->save();
            AdminOverviewService::forgetCounts();

            $this->audit($actor, $resolved ? 'message.resolve' : 'message.reopen', 'message', $contact->id);
        }

        return $this->json($this->present($contact, $actor));
    }

    protected function scoped(string $status): Builder
    {
        return Contact::query()
            ->when($status === 'open', fn ($q) => $q->whereNull('read_at'))
            ->when($status === 'closed', fn ($q) => $q->whereNotNull('read_at'));
    }

    protected function sender(Contact $contact): ?User
    {
        $user = $contact->user;

        return $user && $user->status === null ? $user : null;
    }

    protected function present(Contact $contact, User $actor): array
    {
        $user = $this->sender($contact);

        return [
            'id' => (string) $contact->id,
            'account' => $user ? AdminPresenter::account((int) $user->profile_id) : null,
            'email' => AdminPresenter::email($user?->email, $actor),
            'message' => (string) $contact->message,
            'wants_reply' => (bool) $contact->response_requested,
            'response' => $contact->response,
            'created_at' => $contact->created_at?->toJSON(),
            'read_at' => $contact->read_at ? now()->parse($contact->read_at)->toJSON() : null,
            'responded_at' => $contact->responded_at?->toJSON(),
            'gone' => $user === null,
        ];
    }
}
