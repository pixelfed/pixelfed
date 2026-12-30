<?php

namespace App\Console\Commands\DirectMessage;

use App\Models\LinkPreview;
use App\Models\LinkPreviewUsage;
use App\Services\LinkPreviews\LinkPreviewService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BackfillLinkPreviews extends Command
{
    protected $signature = 'dm:backfill-link-previews
        {--chunk=500 : Messages to read per batch}
        {--force : Run without asking}';

    protected $description = 'Move link cards of existing direct messages into link_previews, without fetching anything';

    public function handle(LinkPreviewService $previews): int
    {
        $query = DB::table('dm_messages')
            ->where(fn ($q) => $q->where('body', 'like', '%http%')->orWhere('meta', 'like', '%"links"%'));

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('No messages with links.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Store link cards for {$total} messages?", true)) {
            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $query->select(['id', 'body', 'meta'])
            ->chunkById(max(50, (int) $this->option('chunk')), function (Collection $rows) use ($previews, $bar) {
                foreach ($rows as $row) {
                    $this->backfill($row, $previews);
                }

                $bar->advance($rows->count());
            });

        $bar->finish();
        $this->line('');
        $this->info('Done.');

        return self::SUCCESS;
    }

    protected function backfill(object $row, LinkPreviewService $previews): void
    {
        $meta = is_string($row->meta) ? json_decode($row->meta, true) : null;
        $meta = is_array($meta) ? $meta : [];

        $known = collect(is_array($meta['links'] ?? null) ? $meta['links'] : [])
            ->filter(fn ($ref) => is_array($ref) && isset($ref['url'], $ref['type'], $ref['id']) && in_array($ref['type'], LinkPreview::OBJECTS, true))
            ->keyBy('url');

        if (($meta['link_preview'] ?? true) !== false) {
            $found = [];

            foreach ($previews->urls(is_string($row->body) ? $row->body : null) as $position => $url) {
                $ref = $known->get($url);
                $object = $ref ? ['type' => (string) $ref['type'], 'id' => (string) $ref['id']] : null;

                if ($object && isset($ref['group_id'])) {
                    $object['group_id'] = (string) $ref['group_id'];
                }

                $preview = match (true) {
                    $object !== null => $previews->rememberObject($url, $object),
                    $previews->isLocal($url) => $previews->remember($url),
                    default => $previews->find($url),
                };

                if ($preview) {
                    $found[$position] = $preview;
                }
            }

            $previews->link(LinkPreviewUsage::DM_MESSAGE, (int) $row->id, $found);
        }

        if (array_key_exists('links', $meta)) {
            unset($meta['links']);

            DB::table('dm_messages')->where('id', $row->id)->update(['meta' => $meta ? json_encode($meta) : null]);
        }
    }
}
