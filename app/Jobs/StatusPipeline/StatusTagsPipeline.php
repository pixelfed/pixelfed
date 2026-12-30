<?php

namespace App\Jobs\StatusPipeline;

use App\Jobs\MentionPipeline\MentionPipeline;
use App\Models\Hashtag;
use App\Models\Mention;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Services\AccountService;
use App\Services\CircleService;
use App\Services\CustomEmojiService;
use App\Services\GatedConversationService;
use App\Services\StatusService;
use App\Services\TrendingHashtagService;
use App\Util\ActivityPub\Helpers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StatusTagsPipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Same limit local posts use when they are parsed.
     */
    public const MAX_HASHTAG_LENGTH = 124;

    /**
     * Longest mention link worth looking at.
     */
    public const MAX_HREF_LENGTH = 2000;

    protected $activity;

    protected $status;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($activity, $status)
    {
        $this->activity = $activity;
        $this->status = $status;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $res = $this->activity;
        $status = $this->status;

        // Verify status exists
        if (! $status) {
            Log::info('StatusTagsPipeline: Status no longer exists, skipping job');

            return;
        }

        // Verify activity data exists
        if (! $res || ! isset($res['tag'])) {
            Log::info("StatusTagsPipeline: No tag data in activity for status {$status->id}, skipping job");

            return;
        }

        if (isset($res['tag']['type'], $res['tag']['name'])) {
            $res['tag'] = [$res['tag']];
        }

        $tags = collect($res['tag']);

        // Emoji
        foreach (CustomEmojiService::emojiTagIds(['tag' => $tags->all()]) as $id) {
            CustomEmojiService::import($id, $status->id);
        }

        // Hashtags
        $gated = GatedConversationService::isComment($status) || CircleService::isScope($status->scope);

        $tags->filter(function ($tag) use ($gated) {
            return ! $gated && is_array($tag) && ($tag['type'] ?? null) == 'Hashtag' && isset($tag['href'], $tag['name']);
        })
            ->map(fn ($tag) => self::hashtagName($tag['name']))
            ->filter()
            ->unique()
            ->take(Status::MAX_HASHTAGS)
            ->each(function (string $name) use ($status) {
                $banned = TrendingHashtagService::getBannedHashtagNames();

                if (count($banned)) {
                    if (in_array(strtolower($name), array_map('strtolower', $banned))) {
                        return;
                    }
                }

                // Resolve a slug that does not collide with a *different* name,
                // so two distinct names sharing a base slug keep separate rows.
                $baseSlug = Str::slug($name, '-', false);
                $slug = $baseSlug;
                $counter = 1;
                while (Hashtag::where('slug', $slug)->where('name', '!=', $name)->exists()) {
                    $slug = $baseSlug.'-'.$counter++;
                }

                // Keyed on the unique `name` column: firstOrCreate -> createOrFirst
                // catches the unique-constraint violation and re-selects, so two
                // workers racing the same brand-new hashtag resolve to one row
                // instead of throwing (SQLSTATE 23505 on pgsql, 1062 on mysql).
                $hashtag = Hashtag::firstOrCreate(
                    ['name' => $name],
                    ['slug' => $slug],
                );

                StatusHashtag::firstOrCreate([
                    'status_id' => $status->id,
                    'hashtag_id' => $hashtag->id,
                    'profile_id' => $status->profile_id,
                    'status_visibility' => $status->scope,
                ]);
            });

        // Mentions
        if (GatedConversationService::isComment($status) && ! GatedConversationService::isAdmittedComment($status->id)) {
            StatusService::del($status->id);

            return;
        }

        $known = Mention::whereStatusId($status->id)
            ->pluck('profile_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $circle = CircleService::isScope($status->scope) ? CircleService::postCircle($status->id) : null;

        foreach (self::mentionHrefs($tags->all()) as $href) {
            $pid = self::mentionProfileId($href);
            if (! $pid || in_array($pid, $known, true)) {
                continue;
            }

            if (CircleService::isScope($status->scope) && ! CircleService::isMember($circle['id'] ?? null, $pid)) {
                continue;
            }
            $known[] = $pid;

            $mention = new Mention;
            $mention->status_id = $status->id;
            $mention->profile_id = $pid;
            $mention->save();
            MentionPipeline::dispatch($status, $mention);
        }

        StatusService::refresh($status->id);
    }

    /**
     * @param  array<int|string, mixed>  $tags
     * @return array<int, string>
     */
    public static function mentionHrefs(array $tags): array
    {
        $local = [];
        $remote = [];

        foreach ($tags as $tag) {
            if (count($local) >= Status::MAX_MENTIONS) {
                break;
            }

            if (! is_array($tag) || ($tag['type'] ?? null) !== 'Mention') {
                continue;
            }

            $href = $tag['href'] ?? null;
            if (! is_string($href) || ! str_starts_with($href, 'https://') || strlen($href) > self::MAX_HREF_LENGTH) {
                continue;
            }

            if (isset($local[$href]) || isset($remote[$href])) {
                continue;
            }

            if (Helpers::isAppDomain(parse_url($href, PHP_URL_HOST) ?: null)) {
                $local[$href] = $href;
            } elseif (count($remote) < Status::MAX_MENTIONS) {
                $remote[$href] = $href;
            }
        }

        return array_slice([...array_values($local), ...array_values($remote)], 0, Status::MAX_MENTIONS);
    }

    protected static function mentionProfileId(string $href): ?int
    {
        if (Helpers::validateLocalUrl($href)) {
            $parts = explode('/', $href);
            $pid = AccountService::usernameToId(end($parts));

            return $pid ? (int) $pid : null;
        }

        $acct = Helpers::profileFetch($href);

        return $acct ? (int) $acct->id : null;
    }

    public static function hashtagName($value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $name = trim($value);

        if (str_starts_with($name, '#')) {
            $name = trim(substr($name, 1));
        }

        if ($name === '' || mb_strlen($name) > self::MAX_HASHTAG_LENGTH) {
            return null;
        }

        return Str::slug($name, '-', false) === '' ? null : $name;
    }
}
