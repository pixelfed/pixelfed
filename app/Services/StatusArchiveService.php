<?php

namespace App\Services;

use App\Models\Status;
use App\Models\StatusArchived;
use App\Services\Account\AccountStatService;
use App\Transformer\Api\StatusStatelessTransformer;
use Illuminate\Support\Facades\Cache;
use League\Fractal;
use League\Fractal\Serializer\ArraySerializer;

class StatusArchiveService
{
    public const ARCHIVABLE_SCOPES = ['public', 'unlisted', 'private'];

    public const RESTORE_FALLBACK = 'private';

    public static function archivable(Status $status): bool
    {
        return $status->reblog_of_id === null
            && $status->in_reply_to_id === null
            && $status->uri === null
            && in_array($status->scope, self::ARCHIVABLE_SCOPES, true);
    }

    public static function archive(Status $status): Status
    {
        if (! in_array($status->scope, self::ARCHIVABLE_SCOPES, true)) {
            return $status;
        }

        if ($status->pinned_order !== null) {
            StatusService::unmarkPin($status->id);
            $status->refresh();
        }

        StatusArchived::updateOrCreate(
            ['status_id' => $status->id],
            ['profile_id' => $status->profile_id, 'original_scope' => $status->scope],
        );

        $status->scope = 'archived';
        $status->visibility = 'draft';
        $status->save();

        ProfileStatusService::delete($status->profile_id, $status->id);
        self::forget($status);

        return $status;
    }

    public static function unarchive(Status $status): Status
    {
        if ($status->scope !== 'archived') {
            return $status;
        }

        $archive = StatusArchived::whereStatusId($status->id)->first();
        $scope = $archive && in_array($archive->original_scope, self::ARCHIVABLE_SCOPES, true)
            ? $archive->original_scope
            : self::RESTORE_FALLBACK;

        $status->scope = $scope;
        $status->visibility = $scope;
        $status->save();

        StatusArchived::whereStatusId($status->id)->delete();
        self::forget($status);

        return $status;
    }

    public static function archivedAt(int $statusId): ?string
    {
        $at = StatusArchived::whereStatusId($statusId)->value('created_at');

        return $at ? $at->toIso8601String() : null;
    }

    public static function forOwner(string|int $id, int $profileId): ?array
    {
        if (! ctype_digit((string) $id)) {
            return null;
        }

        $status = Status::whereScope('archived')
            ->whereProfileId($profileId)
            ->whereNull('reblog_of_id')
            ->find($id);

        return $status ? self::present($status, $profileId) : null;
    }

    public static function present(Status $status, int $viewerId, ?string $archivedAt = null): array
    {
        $fractal = new Fractal\Manager;
        $fractal->setSerializer(new ArraySerializer);
        $res = $fractal->createData(new Fractal\Resource\Item($status, new StatusStatelessTransformer))->toArray();
        $res = CameraService::apply($res, true);

        $res['visibility'] = 'archived';
        $res['pinned'] = false;
        $res['archived_at'] = $archivedAt ?? self::archivedAt((int) $status->id);

        return array_merge($res, self::flags($status, $viewerId));
    }

    public static function flags(Status $status, int $viewerId): array
    {
        return [
            'favourited' => (bool) LikeService::liked($viewerId, $status->id),
            'reblogged' => (bool) ReblogService::get($viewerId, $status->id),
            'bookmarked' => (bool) BookmarkService::get($viewerId, $status->id),
        ];
    }

    private static function forget(Status $status): void
    {
        StatusService::del($status->id, true);
        Cache::forget('_api:statuses:recent_9:'.$status->profile_id);
        Cache::forget('profile:status_count:'.$status->profile_id);
        Cache::forget('profile:embed:'.$status->profile_id);
        AccountStatService::queueStatusCount($status->profile_id);
    }
}
