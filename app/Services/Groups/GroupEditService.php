<?php

namespace App\Services\Groups;

use App\Models\CustomEmoji;
use App\Models\GroupComment;
use App\Models\GroupEdit;
use App\Models\GroupMedia;
use App\Models\GroupPost;
use App\Services\AccountService;
use Illuminate\Support\Carbon;

class GroupEditService
{
    public const string POST = 'post';

    public const string COMMENT = 'comment';

    public const int LIMIT = 10;

    /**
     * @return array{caption: string|null, title: string|null, spoiler_text: string|null, is_nsfw: bool, media: list<array{id: string, description: string|null}>}
     */
    public static function snapshot(GroupPost|GroupComment $item): array
    {
        $comment = $item instanceof GroupComment;

        $media = GroupMedia::query()
            ->where('status_id', $item->id)
            ->where('is_comment', $comment)
            ->orderBy('order')
            ->get()
            ->map(fn (GroupMedia $media) => ['id' => (string) $media->id, 'description' => $media->cw_summary])
            ->values()
            ->all();

        return [
            'caption' => $item->caption,
            'title' => $item instanceof GroupPost ? $item->title : null,
            'spoiler_text' => $item->cw_summary,
            'is_nsfw' => (bool) $item->is_nsfw,
            'media' => $media,
        ];
    }

    public static function count(string $type, int|string $id): int
    {
        return GroupEdit::query()->where('item_type', $type)->where('item_id', $id)->count();
    }

    /**
     * @param  array{caption: string|null, title: string|null, spoiler_text: string|null, is_nsfw: bool, media: list<array{id: string, description: string|null}>}  $before
     * @param  array{caption: string|null, title: string|null, spoiler_text: string|null, is_nsfw: bool, media: list<array{id: string, description: string|null}>}  $after
     */
    public static function record(string $type, GroupPost|GroupComment $item, array $before, array $after): void
    {
        if (self::count($type, $item->id) === 0) {
            self::store($type, $item, $before, $item->created_at);
        }

        self::store($type, $item, $after, null);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function history(string $type, int|string $id): array
    {
        return GroupEdit::query()
            ->where('item_type', $type)
            ->where('item_id', $id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (GroupEdit $edit) {
                $account = AccountService::get($edit->profile_id, true);

                if (! $account) {
                    return null;
                }

                return [
                    'content_text' => GroupApiService::plain($edit->caption) ?? '',
                    'title' => $edit->title,
                    'spoiler_text' => GroupApiService::plain($edit->spoiler_text) ?? '',
                    'sensitive' => $edit->is_nsfw,
                    'media' => collect($edit->media ?? [])
                        ->map(fn ($media) => ['description' => $media['description'] ?? null])
                        ->values()
                        ->all(),
                    'created_at' => $edit->created_at?->toAtomString(),
                    'account' => $account,
                    'emojis' => CustomEmoji::scan(
                        trim($edit->title."\n".$edit->caption."\n".$edit->spoiler_text),
                        false,
                        CustomEmoji::domainFor($edit->profile_id)
                    ),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    public static function forget(string $type, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        GroupEdit::query()->where('item_type', $type)->whereIn('item_id', $ids)->delete();
    }

    /**
     * @param  array{caption: string|null, title: string|null, spoiler_text: string|null, is_nsfw: bool, media: list<array{id: string, description: string|null}>}  $version
     */
    protected static function store(string $type, GroupPost|GroupComment $item, array $version, ?Carbon $at): void
    {
        $edit = new GroupEdit;
        $edit->group_id = $item->group_id;
        $edit->profile_id = (int) $item->profile_id;
        $edit->item_type = $type;
        $edit->item_id = $item->id;
        $edit->caption = $version['caption'];
        $edit->title = $version['title'];
        $edit->spoiler_text = $version['spoiler_text'];
        $edit->is_nsfw = $version['is_nsfw'];
        $edit->media = $version['media'];

        if ($at) {
            $edit->created_at = $at;
            $edit->updated_at = $at;
        }

        $edit->save();
    }
}
