<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\Group;
use App\Models\GroupBlock;
use App\Models\GroupEvent;
use App\Models\GroupInteraction;
use App\Models\GroupInvitation;
use App\Models\GroupLimit;
use App\Models\GroupMember;
use App\Models\GroupNotificationMute;
use App\Models\GroupPost;
use App\Models\GroupReport;
use App\Models\GroupRole;
use App\Models\GroupStore;
use App\Models\Notification;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupContentService;
use App\Services\Groups\GroupDiscoverService;
use App\Services\Groups\GroupImageCopyService;
use App\Services\Groups\GroupRemoteService;
use App\Services\GroupService;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RemoveRemoteGroupPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    const CHUNK = 200;

    public $timeout = 280;

    public $tries = 1;

    public function __construct(protected int $groupId, protected int $actorId) {}

    public function groupId(): int
    {
        return $this->groupId;
    }

    public function handle(): void
    {
        $group = Group::query()->whereKey($this->groupId)->where('local', false)->first();

        if (! $group) {
            return;
        }

        if (GroupRemoteService::leaveAll($group, self::CHUNK) === self::CHUNK) {
            self::dispatch($this->groupId, $this->actorId)->onQueue('groups');

            return;
        }

        $posts = GroupPost::query()->where('group_id', $group->id)->orderBy('id')->limit(self::CHUNK)->get();

        foreach ($posts as $post) {
            GroupContentService::deletePost($group, $post, $this->actorId, null, false);
        }

        if ($posts->count() === self::CHUNK) {
            self::dispatch($this->groupId, $this->actorId)->onQueue('groups');

            return;
        }

        GroupInvitation::query()->where('group_id', $group->id)->delete();
        GroupReport::query()->where('group_id', $group->id)->delete();
        GroupBlock::query()->where('group_id', $group->id)->delete();
        GroupNotificationMute::query()->where('group_id', $group->id)->delete();
        GroupDiscoverService::forgetGroup((int) $group->id);
        GroupLimit::query()->where('group_id', $group->id)->delete();
        GroupRole::query()->where('group_id', $group->id)->delete();
        GroupStore::query()->where('group_id', $group->id)->delete();
        GroupEvent::query()->where('group_id', $group->id)->delete();
        GroupInteraction::query()->where('group_id', $group->id)->delete();
        GroupImageCopyService::dropGroup((int) $group->id);
        GroupMember::query()->where('group_id', $group->id)->delete();

        Notification::query()
            ->where('item_type', Group::class)
            ->where('item_id', $group->id)
            ->get(['id', 'profile_id'])
            ->each(function (Notification $notification) {
                NotificationService::del($notification->profile_id, $notification->id);
                $notification->delete();
            });

        GroupApiService::del($group->id);
        GroupService::del($group->id);

        $group->forceDelete();
    }
}
