<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Mail\AdminInviteEmail;
use App\Models\AdminInvite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

class InvitesController extends AdminApiController
{
    public const EXPIRY_DAYS = [0, 1, 7, 30, 90];

    private const PER_PAGE = 25;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'settings');

        $data = $request->validate([
            'page' => 'sometimes|integer|min:1|max:1000',
            'show' => 'sometimes|in:active,all',
        ]);

        $page = (int) ($data['page'] ?? 1);
        $all = ($data['show'] ?? 'active') === 'all';

        $invites = AdminInvite::query()
            ->when(! $all, fn ($query) => $query
                ->where(fn ($inner) => $inner->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($inner) => $inner->whereNull('max_uses')->orWhere('max_uses', 0)->orWhereColumn('uses', '<', 'max_uses')))
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get();

        return $this->json([
            'data' => $invites->take(self::PER_PAGE)->map(fn (AdminInvite $invite) => $this->present($invite))->values()->all(),
            'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'has_more' => $invites->count() > self::PER_PAGE],
            'enabled' => (bool) config('instance.admin_invites.enabled'),
            'registration_open' => (bool) config_cache('pixelfed.open_registration'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        abort_unless(config('instance.admin_invites.enabled'), 422, 'Invite links are turned off with PF_ADMIN_INVITES_ENABLED.');

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'message' => 'sometimes|nullable|string|max:1000',
            'max_uses' => 'required|integer|min:0|max:10000',
            'expires_in' => 'required|integer|in:'.implode(',', self::EXPIRY_DAYS),
            'skip_email_verification' => 'required|boolean',
            'email' => 'sometimes|nullable|email:rfc|max:255',
        ]);

        $invite = AdminInvite::query()->create([
            'name' => trim(strip_tags($data['name'])),
            'message' => isset($data['message']) ? trim(strip_tags((string) $data['message'])) : null,
            'max_uses' => (int) $data['max_uses'],
            'uses' => 0,
            'skip_email_verification' => (bool) $data['skip_email_verification'],
            'expires_at' => (int) $data['expires_in'] > 0 ? now()->addDays((int) $data['expires_in']) : null,
            'admin_user_id' => $actor->id,
        ]);

        $emailed = false;

        if (! empty($data['email'])) {
            try {
                Mail::to($data['email'])->queue(new AdminInviteEmail($invite));
                $emailed = true;
            } catch (Throwable) {
                $emailed = false;
            }
        }

        $this->audit($actor, 'invite.create', 'admin_invite', (int) $invite->id, [
            'name' => $invite->name,
            'max_uses' => $invite->max_uses,
            'emailed' => $emailed,
        ]);

        return $this->json($this->present($invite->refresh()) + ['emailed' => $emailed], 201);
    }

    public function expire(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        $invite = AdminInvite::query()->findOrFail((int) $id);
        $invite->expires_at = now()->subMinute();
        $invite->save();

        $this->audit($actor, 'invite.expire', 'admin_invite', (int) $invite->id, ['name' => $invite->name]);

        return $this->json($this->present($invite));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AdminInvite $invite): array
    {
        $usedBy = array_values(array_filter((array) ($invite->used_by ?? []), 'is_array'));

        return [
            'id' => (string) $invite->id,
            'name' => (string) ($invite->name ?? 'Untitled invite'),
            'message' => $invite->message,
            'url' => $invite->url(),
            'uses' => (int) ($invite->uses ?? 0),
            'max_uses' => $invite->max_uses ? (int) $invite->max_uses : null,
            'skip_email_verification' => (bool) $invite->skip_email_verification,
            'expires_at' => $invite->expires_at?->toIso8601String(),
            'active' => $invite->isActive(),
            'created_at' => $invite->created_at?->toIso8601String(),
            'used_by' => array_map(fn (array $entry) => [
                'user_id' => isset($entry['user_id']) ? (string) $entry['user_id'] : null,
                'username' => (string) ($entry['username'] ?? ''),
            ], array_slice($usedBy, -10)),
        ];
    }
}
