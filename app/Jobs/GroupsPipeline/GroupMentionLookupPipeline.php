<?php

namespace App\Jobs\GroupsPipeline;

use App\Models\DmMessage;
use App\Models\Group;
use App\Models\GroupComment;
use App\Models\GroupPost;
use App\Services\Groups\GroupApiService;
use App\Services\Groups\GroupMentionService;
use App\Services\Groups\GroupRichTextService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GroupMentionLookupPipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const string POST = 'post';

    public const string COMMENT = 'comment';

    public const string MESSAGE = 'message';

    public $tries = 1;

    public $timeout = 120;

    public $uniqueFor = 600;

    public function __construct(
        public string $kind,
        public int $id,
    ) {
        $this->onQueue('groups');
    }

    public function uniqueId(): string
    {
        return $this->kind.':'.$this->id;
    }

    public static function queueFor(string $kind, int $id, ?string $content): void
    {
        if (GroupMentionService::hasUnknownRemote($content)) {
            self::dispatch($kind, $id);
        }
    }

    public function handle(): void
    {
        if ($this->kind === self::MESSAGE) {
            GroupMentionService::resolveText(DmMessage::query()->whereKey($this->id)->value('body'));

            return;
        }

        $item = match ($this->kind) {
            self::POST => GroupPost::query()->find($this->id),
            self::COMMENT => GroupComment::query()->find($this->id),
            default => null,
        };

        if (! $item || $item->remote_url) {
            return;
        }

        $group = Group::query()->find($item->group_id);

        if (! $group) {
            return;
        }

        $content = html_entity_decode((string) $item->caption, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        GroupMentionService::resolveText($content);

        $rendered = GroupRichTextService::rendered($group, $content);

        if ($rendered === $item->rendered) {
            return;
        }

        $item->rendered = $rendered;
        $item->saveQuietly();

        if ($item instanceof GroupPost) {
            GroupApiService::forgetPost($group->id, $item->id);
        }
    }
}
