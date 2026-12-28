<?php

namespace App\Jobs\StatusPipeline;

use App\Jobs\MediaPipeline\RemoteVideoPosterPipeline;
use App\Models\Media;
use App\Models\ModLog;
use App\Models\Profile;
use App\Models\Status;
use App\Models\StatusEdit;
use App\Services\ContentCredentials\ContentCredentialService;
use App\Services\Media\ExifData;
use App\Services\Media\FocalPoint;
use App\Services\Media\RemoteVideoPoster;
use App\Services\MediaService;
use App\Services\PostLanguageService;
use App\Services\QuotePostService;
use App\Services\SanitizeService;
use App\Services\SecureMediaFetchService;
use App\Services\StatusService;
use App\Util\ActivityPub\Helpers;
use App\Util\Media\License;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Purify;

class StatusRemoteUpdatePipeline implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $activity;

    /**
     * Create a new job instance.
     */
    public function __construct($activity)
    {
        $this->activity = $activity;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $activity = $this->activity;

        // Verify activity exists and has required fields
        if (! $activity) {
            Log::info('StatusRemoteUpdatePipeline: Activity not found, skipping job');

            return;
        }
        if (! isset($activity['id'])) {
            Log::info('StatusRemoteUpdatePipeline: Invalid activity data, skipping job');

            return;
        }

        $status = Status::with('media')->whereObjectUrl($activity['id'])->first();
        if (! $status) {
            Log::info("StatusRemoteUpdatePipeline: Status not found for activity {$activity['id']}, skipping job");

            return;
        }

        try {
            if ($this->onlyAltText($status, $activity)) {
                $this->updateAltText($status, $activity);

                return;
            }

            $this->createPreviousEdit($status);
            $this->updateMedia($status, $activity);
            $this->updateImmediateAttributes($status, $activity);
            $this->createEdit($status, $activity);
        } catch (\Exception $e) {
            Log::warning("StatusRemoteUpdatePipeline: Failed to update status {$status->id}: ".$e->getMessage());
            throw $e;
        }
    }

    protected function onlyAltText(Status $status, array $activity): bool
    {
        $media = $status->media->sortBy('order')->values();
        $attachments = array_values(array_filter((array) ($activity['attachment'] ?? []), 'is_array'));

        if ($media->isEmpty() || $media->count() !== count($attachments)) {
            return false;
        }

        if (
            $this->plainText($activity['content'] ?? null) !== $this->plainText($status->caption)
            || $this->plainText($activity['summary'] ?? null) !== $this->plainText($status->cw_summary)
        ) {
            return false;
        }

        if (isset($activity['sensitive']) && (bool) $activity['sensitive'] !== (bool) $status->is_nsfw) {
            return false;
        }

        if (isset($activity['commentsEnabled']) && (bool) $activity['commentsEnabled'] === (bool) $status->comments_disabled) {
            return false;
        }

        $changed = false;

        foreach ($media as $index => $item) {
            if (($attachments[$index]['url'] ?? null) !== $item->remote_url) {
                return false;
            }

            $changed = $changed || $this->plainText($attachments[$index]['name'] ?? null) !== $this->plainText($item->caption);
        }

        return $changed;
    }

    protected function updateAltText(Status $status, array $activity): void
    {
        $attachments = array_values(array_filter((array) $activity['attachment'], 'is_array'));

        foreach ($status->media->sortBy('order')->values() as $index => $item) {
            $license = License::fromActivityPub($attachments[$index]['license'] ?? $activity['license'] ?? null);

            $item->caption = $this->altText($attachments[$index]);
            $item->license = $license === null ? null : (string) $license;
            ExifData::applyRemote($item, $attachments[$index]);
            FocalPoint::applyRemote($item, $attachments[$index]);
            $item->save();
        }

        if ($status->profile) {
            $status->quote_policy = QuotePostService::remotePolicyFlags($activity, $status->profile);
            $status->save();
        }

        MediaService::del($status->id);
        StatusService::del($status->id);
    }

    protected function plainText(mixed $value): string
    {
        $text = is_string($value) ? app(SanitizeService::class)->html($value) : '';

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)));
    }

    protected function altText(array $attachment): ?string
    {
        $name = $attachment['name'] ?? null;

        return is_string($name) && $name !== '' ? Purify::clean($name) : null;
    }

    protected function createPreviousEdit($status)
    {
        try {
            if (! $status->edits()->count()) {
                StatusEdit::create([
                    'status_id' => $status->id,
                    'profile_id' => $status->profile_id,
                    'caption' => $status->caption,
                    'spoiler_text' => $status->cw_summary,
                    'is_nsfw' => $status->is_nsfw,
                    'ordered_media_attachment_ids' => $status->media()->orderBy('order')->pluck('id')->toArray(),
                    'created_at' => $status->created_at,
                ]);
            }
        } catch (\Exception $e) {
            Log::warning("StatusRemoteUpdatePipeline: Failed to create previous edit for status {$status->id}: ".$e->getMessage());
            throw $e;
        }
    }

    protected function updateMedia($status, $activity)
    {
        if (! isset($activity['attachment'])) {
            return;
        }
        $ogm = $status->media->count() ? $status->media()->orderBy('order')->get() : collect([]);
        $nm = collect($activity['attachment'])->filter(function ($nm) {
            return isset(
                $nm['type'],
                $nm['mediaType'],
                $nm['url']
            ) &&
            in_array($nm['type'], ['Document', 'Image', 'Video']) &&
            in_array($nm['mediaType'], explode(',', config_cache('pixelfed.media_types')));
        });

        // Skip when no media
        if (! $ogm->count() && ! $nm->count()) {
            return;
        }

        // Pass 1: validate every replacement attachment (URL + hardened HEAD +
        // served-MIME) and collect the survivors. Do NOT touch the existing
        // media yet, so a transient fetch/validation failure can't destroy it.
        $validated = [];
        $nm->each(function ($n, $key) use (&$validated) {
            // Validate the attacker-controlled attachment URL before issuing any
            // server-side request. This rejects http://, IP-literal, and
            // (with DNS checks) private-resolving hosts, closing the SSRF sink.
            $url = Helpers::validateUrl($n['url']);
            if (! $url) {
                return;
            }

            // Hardened HEAD: validate + resolve public IPs + pin the connection
            // (CURLOPT_RESOLVE) + re-validate every redirect hop + byte cap.
            // Matches the SSRF hardening applied to every other remote-media sink.
            $res = SecureMediaFetchService::head($url);
            if ($res === false) {
                return;
            }

            if (! in_array($res['mime'], explode(',', config_cache('pixelfed.media_types')))) {
                return;
            }

            $validated[] = ['n' => $n, 'key' => $key, 'url' => $url, 'res' => $res];
        });

        // If the sender supplied attachments but none survived validation while
        // the status previously had media, abort instead of orphaning what we
        // cannot replace (silent media loss). A genuine removal sends an empty
        // attachment array, which the pre-filter turns into an empty $nm; that
        // still reaches the orphan below so the media is cleared as intended.
        if (empty($validated) && $ogm->count() && ! empty($activity['attachment'])) {
            return;
        }

        // Pass 2: safe to detach existing media now — either we have validated
        // replacements to write, or the sender genuinely removed all media.
        Media::whereProfileId($status->profile_id)
            ->whereStatusId($status->id)
            ->update([
                'status_id' => null,
            ]);

        $videos = count(array_filter($validated, fn ($v) => str_starts_with((string) $v['res']['mime'], 'video/')));

        foreach ($validated as $v) {
            $n = $v['n'];
            $url = $v['url'];
            $res = $v['res'];

            $m = new Media;
            $m->status_id = $status->id;
            $m->profile_id = $status->profile_id;
            $m->remote_media = true;
            $m->media_path = $url;
            $m->mime = $res['mime'];
            $m->size = $res['length'] ?? null;
            $m->caption = isset($n['name']) && ! empty($n['name']) ? Purify::clean($n['name']) : null;
            $m->remote_url = $url;
            $m->blurhash = isset($n['blurhash']) && (strlen($n['blurhash']) < 50) ? $n['blurhash'] : null;
            $m->width = isset($n['width']) && ! empty($n['width']) ? $n['width'] : null;
            $m->height = isset($n['height']) && ! empty($n['height']) ? $n['height'] : null;
            $license = License::fromActivityPub($n['license'] ?? $activity['license'] ?? null);
            $m->license = $license === null ? null : (string) $license;
            $m->skip_optimize = true;
            $m->order = $v['key'] + 1;
            ExifData::applyRemote($m, $n);
            FocalPoint::applyRemote($m, $n);
            $m->save();

            ContentCredentialService::storeRemote($m, $n);

            if ($m->mimeType() === 'video') {
                RemoteVideoPosterPipeline::dispatch($m, RemoteVideoPoster::posterUrl($n, $activity, $videos === 1));
            }
        }

        MediaService::del($status->id);
    }

    protected function updateImmediateAttributes($status, $activity)
    {
        if (isset($activity['content'])) {
            $cleanedCaption = app(SanitizeService::class)->html($activity['content']);
            $status->caption = strip_tags($cleanedCaption);
            $status->rendered = $cleanedCaption;
            $status->language = PostLanguageService::fromObject($activity) ?? $status->language;
        }

        $sensitive = Helpers::getSensitive($activity, $status->object_url);

        if ($sensitive || isset($activity['sensitive'])) {
            if (! $sensitive) {
                $status->is_nsfw = false;
                // A remote sensitive:false edit must not clear an admin NSFW
                // mark. Accept both object_type literals and both object_id
                // conventions (report-handling rows were historically keyed by
                // profile_id), and gate on metadata.action = 'cw' so only a
                // genuine NSFW-add re-locks — not remove_cw/private/unlist.
                $exists = ModLog::whereAction('admin.status.moderate')
                    ->whereIn('object_type', ['App\Status::class', 'App\Models\Status::class'])
                    ->where(function ($q) use ($status) {
                        $q->where('object_id', $status->id)
                            ->orWhere('object_id', $status->profile_id);
                    })
                    ->where('metadata->action', 'cw')
                    ->exists();
                if ($exists == true) {
                    $status->is_nsfw = true;
                }
                $profile = Profile::find($status->profile_id);
                if (! $profile || $profile->cw == true) {
                    $status->is_nsfw = true;
                }
            } else {
                $status->is_nsfw = true;
            }
        }

        if (isset($activity['commentsEnabled'])) {
            $status->comments_disabled = (bool) $activity['commentsEnabled'] === false;
        }

        if (isset($activity['summary'])) {
            $status->cw_summary = app(SanitizeService::class)->html($activity['summary']);
        } else {
            $status->cw_summary = null;
        }

        $profile = $status->profile;

        if ($profile) {
            $status->quote_policy = QuotePostService::remotePolicyFlags($activity, $profile);
        }

        $status->edited_at = now();
        $status->save();
        StatusService::del($status->id);

        if ($status->in_reply_to_id === null) {
            QuotePostService::fromRemote($status, $activity);
        }
    }

    protected function createEdit($status, $activity)
    {
        $cleaned = isset($activity['content']) ? app(SanitizeService::class)->html($activity['content']) : null;
        $spoiler_text = isset($activity['summary']) ? app(SanitizeService::class)->html($activity['summary']) : null;
        $mids = $status->media()->count() ? $status->media()->orderBy('order')->pluck('id')->toArray() : null;
        StatusEdit::create([
            'status_id' => $status->id,
            'profile_id' => $status->profile_id,
            'caption' => $cleaned,
            'spoiler_text' => $spoiler_text,
            'is_nsfw' => $status->is_nsfw,
            'ordered_media_attachment_ids' => $mids,
        ]);
    }
}
