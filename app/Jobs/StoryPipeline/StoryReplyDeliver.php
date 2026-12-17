<?php

namespace App\Jobs\StoryPipeline;

use App\Models\DmMessage;
use App\Models\Media;
use App\Models\Status;
use App\Models\Story;
use App\Util\ActivityPub\Helpers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class StoryReplyDeliver implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $story;

    protected $status;

    /**
     * Delete the job if its models no longer exist.
     *
     * @var bool
     */
    public $deleteWhenMissingModels = true;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(Story $story, Status $status)
    {
        $this->story = $story;
        $this->status = $status;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $story = $this->story;
        $status = $this->status;

        if ($story->local == true) {
            return;
        }

        $target = $story->profile;
        $actor = $status->profile;
        $to = $target->inbox_url;

        $media = DmMessage::query()->where('status_id', $status->id)->first()?->media()->get() ?? collect();
        $content = trim((string) $status->caption);

        $first = $media->first();

        if ($content === '' && $first instanceof Media) {
            $content = (string) $first->url();
        }

        $payload = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $status->permalink(),
            'type' => 'Story:Reply',
            'to' => $target->permalink(),
            'actor' => $actor->permalink(),
            'content' => $content,
            'inReplyTo' => $story->object_id,
            'published' => $status->created_at->toAtomString(),
        ];

        if ($media->isNotEmpty()) {
            $payload['attachment'] = $media->map(fn (Media $item) => array_filter([
                'type' => $item->activityVerb(),
                'mediaType' => $item->mime,
                'url' => $item->url(),
                'name' => $item->caption,
                'width' => $item->width ? (int) $item->width : null,
                'height' => $item->height ? (int) $item->height : null,
            ], fn ($value) => $value !== null))->values()->all();
        }

        Helpers::sendSignedObject($actor, $to, $payload);
    }
}
