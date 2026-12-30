<?php

namespace App\Services;

use App\Jobs\StatusPipeline\StatusActivityPubDeliver;
use App\Models\Profile;
use App\Models\RemoteVideo;
use App\Models\ReplyApproval;
use App\Models\Status;
use App\Util\ActivityPub\Helpers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;

class ReplyApprovalService
{
    public const CACHE_KEY = 'pf:reply-approval:v1:';

    public const CACHE_TTL = 86400;

    public const MAX_DEPTH = 32;

    public const NOTE_CONTEXT_TERMS = [
        'replyApproval' => [
            '@id' => 'http://joinmastodon.org/ns#replyApproval',
            '@type' => '@id',
        ],
    ];

    public static function opened(Status $status): void
    {
        if (! $status->local || ! $status->in_reply_to_id) {
            return;
        }

        $root = self::approvalRoot((int) $status->in_reply_to_id);

        if ($root === null) {
            return;
        }

        try {
            ReplyApproval::query()->firstOrCreate(['status_id' => $status->id], [
                'parent_status_id' => $status->in_reply_to_id,
                'root_status_id' => $root->status_id,
                'approver_profile_id' => $root->profile_id,
                'state' => ReplyApproval::STATE_PENDING,
            ]);
        } catch (UniqueConstraintViolationException) {
        }

        self::forget($status->id);
    }

    public static function approvalRoot(int $parentId): ?RemoteVideo
    {
        $video = self::videoRoot($parentId);

        return $video && (int) $video->comments_policy === RemoteVideo::COMMENTS_APPROVAL ? $video : null;
    }

    public static function videoRoot(int $statusId): ?RemoteVideo
    {
        $id = $statusId;

        for ($depth = 0; $depth < self::MAX_DEPTH && $id; $depth++) {
            $row = Status::query()->whereKey($id)->first(['id', 'in_reply_to_id', 'type']);

            if (! $row) {
                return null;
            }

            if ($row->type === RemoteVideo::STATUS_TYPE) {
                return RemoteVideo::query()->where('status_id', $row->id)->first(['status_id', 'profile_id', 'comments_policy']);
            }

            $id = (int) $row->in_reply_to_id;
        }

        return null;
    }

    public static function state(int|string $statusId): ?string
    {
        $row = self::get($statusId);

        return $row['state'] ?? null;
    }

    public static function isPending(int|string $statusId): bool
    {
        return self::state($statusId) === ReplyApproval::STATE_PENDING;
    }

    public static function pendingAmong(array $statusIds): array
    {
        if ($statusIds === []) {
            return [];
        }

        return ReplyApproval::query()
            ->whereIn('status_id', $statusIds)
            ->where('state', ReplyApproval::STATE_PENDING)
            ->pluck('status_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function get(int|string $statusId): ?array
    {
        $row = Cache::remember(self::CACHE_KEY.$statusId, self::CACHE_TTL, function () use ($statusId) {
            $approval = ReplyApproval::query()->where('status_id', $statusId)->first();

            return $approval ? [
                'state' => $approval->state,
                'approval_url' => $approval->approval_url,
                'approver_profile_id' => (int) $approval->approver_profile_id,
            ] : false;
        });

        return is_array($row) ? $row : null;
    }

    public static function forget(int|string $statusId): void
    {
        Cache::forget(self::CACHE_KEY.$statusId);
    }

    public static function noteFields(Status $status): array
    {
        $row = self::get($status->id);

        if (! $row || $row['state'] !== ReplyApproval::STATE_APPROVED || ! $row['approval_url']) {
            return [];
        }

        return ['replyApproval' => $row['approval_url']];
    }

    public static function approverInboxes(Status $status): array
    {
        $row = self::get($status->id);
        $approver = $row ? Profile::query()->find($row['approver_profile_id']) : null;

        if (! $approver || $approver->domain === null) {
            return [];
        }

        $inbox = $approver->sharedInbox ?? $approver->inbox_url;

        return is_string($inbox) && $inbox !== '' ? [$inbox] : [];
    }

    public static function approve(array $payload, Profile $actor): bool
    {
        $id = Helpers::pluckval($payload['id'] ?? null);
        $object = Helpers::pluckval($payload['object'] ?? null);

        if (! is_string($id) || ! is_string($object) || ! Helpers::validateUrl($id) || ! Helpers::validateLocalUrl($object)) {
            return false;
        }

        if (strcasecmp((string) parse_url($id, PHP_URL_HOST), (string) $actor->domain) !== 0) {
            return false;
        }

        $status = Helpers::findExistingStatus($object);

        if (! $status || ! $status->local) {
            return false;
        }

        $row = ReplyApproval::query()->where('status_id', $status->id)->first();

        if (! $row || (int) $row->approver_profile_id !== (int) $actor->id) {
            return false;
        }

        if ($row->state === ReplyApproval::STATE_APPROVED) {
            return true;
        }

        $inReplyTo = Helpers::pluckval($payload['inReplyTo'] ?? null);
        $parent = Status::query()->find($row->parent_status_id);

        if (is_string($inReplyTo) && $parent && ! in_array($inReplyTo, array_filter([$parent->object_url, $parent->uri, $parent->url()]), true)) {
            return false;
        }

        $row->state = ReplyApproval::STATE_APPROVED;
        $row->approval_url = $id;
        $row->approved_at = now();
        $row->save();

        self::forget($status->id);
        Cache::forget('pf:status:ap:v1:sid:'.$status->id);
        StatusService::del($status->id);

        StatusActivityPubDeliver::dispatch($status);

        return true;
    }
}
