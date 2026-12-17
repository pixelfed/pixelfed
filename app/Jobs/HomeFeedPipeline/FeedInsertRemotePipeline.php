<?php

namespace App\Jobs\HomeFeedPipeline;

use App\Models\Profile;
use App\Models\RemoteVideo;
use App\Models\UserDomainBlock;
use App\Models\UserFilter;
use App\Services\FollowerService;
use App\Services\HomeTimelineService;
use App\Services\QuotePostService;
use App\Services\RemoteVideos\RemoteVideoService;
use App\Services\StatusService;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class FeedInsertRemotePipeline implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Remote statuses published more than this many days ago are not
     * inserted into home feeds.
     *
     * The home timeline is scored by status id, and a remote status gets
     * its id when we first store it, not when it was published. Without
     * this guard an old post that is fetched for the first time (a boost,
     * an edit, a reply to it) lands at the top of every follower's feed.
     */
    public const MAX_AGE_DAYS = 7;

    protected $sid;

    protected $pid;

    public $timeout = 900;

    public $tries = 3;

    public $maxExceptions = 1;

    public $failOnTimeout = true;

    /**
     * The number of seconds after which the job's unique lock will be released.
     *
     * @var int
     */
    public $uniqueFor = 3600;

    /**
     * Get the unique ID for the job.
     */
    public function uniqueId(): string
    {
        return 'hts:feed:insert:remote:sid:'.$this->sid;
    }

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("hts:feed:insert:remote:sid:{$this->sid}"))->shared()->expireAfter($this->timeout)->dontRelease()];
    }

    /**
     * Create a new job instance.
     */
    public function __construct($sid, $pid)
    {
        $this->sid = $sid;
        $this->pid = $pid;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $sid = $this->sid;
        $pid = $this->pid;

        // Verify status ID exists
        if (! $sid) {
            Log::info('FeedInsertRemotePipeline: Status ID not provided, skipping job');

            return;
        }

        // Verify profile ID exists
        if (! $pid) {
            Log::info('FeedInsertRemotePipeline: Profile ID not provided, skipping job');

            return;
        }

        $status = StatusService::get($sid, false);

        if (! $status || ! isset($status['account']) || ! isset($status['account']['id'], $status['url'])) {
            Log::info("FeedInsertRemotePipeline: Status {$sid} not found or invalid, skipping job");

            return;
        }

        $type = $status['pf_type'] ?? null;

        if (! QuotePostService::isFeedableType($type, $sid) && $type !== RemoteVideo::STATUS_TYPE) {
            return;
        }

        if (self::isTooOld($status['created_at'] ?? null)) {
            return;
        }

        $ids = RemoteVideoService::feedFollowerIds($sid, $type, FollowerService::localFollowerIds($pid));

        if (! $ids || ! count($ids)) {
            return;
        }

        $domain = parse_url($status['url'], PHP_URL_HOST);

        if (! is_string($domain) || $domain === '') {
            return;
        }

        $domain = strtolower($domain);
        $skipIds = [];

        if (strtolower(config('pixelfed.domain.app')) !== $domain) {
            $skipIds = UserDomainBlock::where('domain', $domain)->pluck('profile_id')->toArray();
        }

        $filterableIds = [$status['account']['id']];

        // For a reblog, also honor mutes/blocks against the ORIGINAL author,
        // not just the sharer.
        if (isset($status['reblog']['account']['id'])) {
            $filterableIds[] = $status['reblog']['account']['id'];
        }

        $filters = UserFilter::whereIn('filterable_type', ['App\Profile', Profile::class])
            ->whereIn('filterable_id', array_unique($filterableIds))
            ->whereIn('filter_type', ['mute', 'block'])
            ->pluck('user_id')
            ->toArray();

        if ($filters && count($filters)) {
            $skipIds = array_merge($skipIds, $filters);
        }

        $skipIds = array_unique(array_values($skipIds));

        foreach ($ids as $id) {
            if (in_array($id, $skipIds)) {
                continue;
            }

            if (HomeTimelineService::cacheKeyExists($id)) {
                HomeTimelineService::add($id, $sid);
            } else {
                HomeTimelineService::clearEmptyWarmed($id);
            }
        }
    }

    public static function isTooOld(mixed $createdAt): bool
    {
        if ($createdAt === null || $createdAt === '') {
            return true;
        }

        if (is_array($createdAt)) {
            $createdAt = $createdAt['date']
                ?? $createdAt['created_at']
                ?? null;
        }

        if ($createdAt === null || $createdAt === '') {
            return true;
        }

        try {
            if ($createdAt instanceof DateTimeInterface) {
                $published = Carbon::instance($createdAt);
            } elseif (is_string($createdAt)) {
                $published = Carbon::parse($createdAt);
            } else {
                return true;
            }
        } catch (Throwable) {
            return true;
        }

        return $published->lt(now()->subDays(self::MAX_AGE_DAYS));
    }
}
