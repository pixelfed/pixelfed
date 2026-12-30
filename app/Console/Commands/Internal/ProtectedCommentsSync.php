<?php

namespace App\Console\Commands\Internal;

use App\Jobs\Federation\SyncGatedContainer;
use App\Models\GatedConversation;
use App\Services\Federation\GatedFederationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('protected-comments:sync {--limit=500 : Maximum conversations to refresh} {--days=7 : Only conversations active in this many days}')]
#[Description('FEP-3a95: refresh the comments of protected posts from other servers')]
class ProtectedCommentsSync extends Command
{
    public function handle(): int
    {
        if (! GatedFederationService::enabled()) {
            $this->info('Protected Comments federation is not enabled.');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $days = max(1, (int) $this->option('days'));

        $ids = GatedConversation::query()
            ->whereNotNull('container_url')
            ->where('updated_at', '>=', now()->subDays($days))
            ->where(fn ($query) => $query->whereNull('synced_at')->orWhere('synced_at', '<', now()->subHour()))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $ids->each(fn ($id) => SyncGatedContainer::dispatch((int) $id)->onQueue('low'));

        $this->info('Queued '.$ids->count().' conversations.');

        return self::SUCCESS;
    }
}
