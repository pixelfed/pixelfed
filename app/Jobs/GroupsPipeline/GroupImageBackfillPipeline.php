<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\Group;
use App\Models\GroupImageCopy;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Services\Groups\GroupImageCopyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class GroupImageBackfillPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    const STAGES = ['groups', 'photos', 'links'];

    const CHUNK = 200;

    public $timeout = 280;

    public $tries = 1;

    public function __construct(protected ?int $groupId = null, protected string $stage = 'groups', protected int $after = 0) {}

    public function groupId(): ?int
    {
        return $this->groupId;
    }

    public function stage(): string
    {
        return $this->stage;
    }

    public function handle(): void
    {
        if (! GroupImageCopyService::active()) {
            $this->finish();

            return;
        }

        $last = match ($this->stage) {
            'groups' => $this->groups(),
            'photos' => $this->photos(),
            'links' => $this->links(),
            default => null,
        };

        if ($last !== null) {
            self::dispatch($this->groupId, $this->stage, $last)->onQueue('groups');

            return;
        }

        $next = self::STAGES[array_search($this->stage, self::STAGES, true) + 1] ?? null;

        if ($next !== null) {
            self::dispatch($this->groupId, $next, 0)->onQueue('groups');

            return;
        }

        $this->finish();
    }

    protected function finish(): void
    {
        if ($this->groupId === null) {
            GroupImageCopyService::setState(null);
        }
    }

    protected function groups(): ?int
    {
        if (! GroupImageCopyService::enabled('avatar')) {
            return null;
        }

        $groups = GroupImageCopyService::joinedGroups()
            ->when($this->groupId, fn ($q) => $q->whereKey($this->groupId))
            ->where('id', '>', $this->after)
            ->orderBy('id')
            ->limit(self::CHUNK)
            ->get(['id', 'local', 'metadata']);

        $groups->each(fn (Group $group) => GroupImageCopyService::queueGroup($group));

        return $groups->count() === self::CHUNK ? (int) $groups->last()->id : null;
    }

    protected function photos(): ?int
    {
        if (! GroupImageCopyService::enabled('photo')) {
            return null;
        }

        $media = GroupMedia::query()
            ->where('local_user', false)
            ->where('is_cached', false)
            ->where(fn ($q) => $q->whereNull('mime')->orWhere('mime', 'not like', 'video/%'))
            ->whereIn('group_id', $this->scope())
            ->where('id', '>', $this->after)
            ->when(GroupImageCopyService::keepDays() > 0, fn ($q) => $q->where('created_at', '>=', now()->subDays(GroupImageCopyService::keepDays())))
            ->whereNotIn('id', $this->failed('photo'))
            ->orderBy('id')
            ->limit(self::CHUNK)
            ->get(['id', 'group_id']);

        $media->each(fn (GroupMedia $item) => GroupImageCopyService::queue('photo', (int) $item->group_id, (int) $item->id));

        return $media->count() === self::CHUNK ? (int) $media->last()->id : null;
    }

    protected function links(): ?int
    {
        if (! GroupImageCopyService::enabled('link')) {
            return null;
        }

        $posts = GroupPost::query()
            ->whereIn('group_id', $this->scope())
            ->where('id', '>', $this->after)
            ->where('metadata', 'like', '%"image":"https:%')
            ->when(GroupImageCopyService::keepDays() > 0, fn ($q) => $q->where('created_at', '>=', now()->subDays(GroupImageCopyService::keepDays())))
            ->whereNotIn('id', GroupImageCopy::query()->select('item_id')->where('kind', 'link'))
            ->orderBy('id')
            ->limit(self::CHUNK)
            ->get(['id', 'group_id', 'metadata']);

        foreach ($posts as $post) {
            /** @var GroupPost $post */
            if (GroupImageCopyService::linkImage($post) !== null) {
                GroupImageCopyService::queue('link', (int) $post->group_id, (int) $post->id);
            }
        }

        return $posts->count() === self::CHUNK ? (int) $posts->last()->id : null;
    }

    /**
     * @return Builder<Group>
     */
    protected function scope()
    {
        return GroupImageCopyService::joinedGroups()
            ->when($this->groupId, fn ($q) => $q->whereKey($this->groupId))
            ->select('id');
    }

    /**
     * @return Builder<GroupImageCopy>
     */
    protected function failed(string $kind)
    {
        return GroupImageCopy::query()
            ->select('item_id')
            ->where('kind', $kind)
            ->where('failed', true)
            ->where('updated_at', '>', now()->subHours(GroupImageCopyService::RETRY_HOURS));
    }
}
