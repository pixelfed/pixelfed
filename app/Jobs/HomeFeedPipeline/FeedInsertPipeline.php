<?php

namespace App\Jobs\HomeFeedPipeline;

use App\Models\Profile;
use App\Models\UserDomainBlock;
use App\Models\UserFilter;
use App\Services\FollowerService;
use App\Services\HomeTimelineService;
use App\Services\QuotePostService;
use App\Services\StatusService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class FeedInsertPipeline implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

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
        return 'hts:feed:insert:sid:'.$this->sid;
    }

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("hts:feed:insert:sid:{$this->sid}"))->shared()->expireAfter($this->timeout)->dontRelease()];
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

        // Verify required IDs are provided
        if (! $sid) {
            Log::info('FeedInsertPipeline: Missing status ID, skipping job');

            return;
        }
        if (! $pid) {
            Log::info('FeedInsertPipeline: Missing profile ID, skipping job');

            return;
        }

        $status = StatusService::get($sid, false);

        if (! $status || ! isset($status['account']) || ! isset($status['account']['id'], $status['url'])) {
            Log::info("FeedInsertPipeline: Status {$sid} not found or invalid, skipping job");

            return;
        }

        if ($status['pf_type'] !== 'share' && ! QuotePostService::isFeedableType($status['pf_type'], $sid)) {
            Log::info("FeedInsertPipeline: Status {$sid} type {$status['pf_type']} not supported, skipping job");

            return;
        }

        if (HomeTimelineService::cacheKeyExists($this->pid)) {
            HomeTimelineService::add($this->pid, $this->sid);
        } else {
            // Posting is the clearest possible contradiction of "this feed
            // has nothing in it", but creating the key here would leave the
            // author with a one-post timeline and no cold boot to fill it.
            HomeTimelineService::clearEmptyWarmed($this->pid);
        }

        $ids = FollowerService::localFollowerIds($this->pid);

        if (! $ids || ! count($ids)) {
            return;
        }

        $domain = strtolower(parse_url($status['url'], PHP_URL_HOST));
        $skipIds = [];

        if (strtolower(config('pixelfed.domain.app')) !== $domain) {
            $skipIds = UserDomainBlock::where('domain', $domain)->pluck('profile_id')->toArray();
        }

        $filterableIds = [$status['account']['id']];

        // For a reblog, also honor mutes/blocks against the ORIGINAL author,
        // not just the sharer — otherwise a blocked account's post reappears
        // in a viewer's feed when a followed account boosts it.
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
                HomeTimelineService::add($id, $this->sid);
            } else {
                HomeTimelineService::clearEmptyWarmed($id);
            }
        }
    }
}
