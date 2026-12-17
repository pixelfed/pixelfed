<?php

namespace App\Jobs\OauthAppPipeline;

use App\Services\OauthAppService;
use App\Services\OauthAppUsageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

class OauthAppStats implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 1800;

    public $uniqueFor = 3600;

    public function handle(): void
    {
        Passport::clientModel()::query()
            ->whereNull('app_id')
            ->orderBy('id')
            ->limit(5000)
            ->get()
            ->each(fn ($client) => OauthAppService::attach($client, true));

        $rows = DB::table('oauth_access_tokens as t')
            ->join('oauth_clients as c', 'c.id', '=', 't.client_id')
            ->where('t.revoked', false)
            ->where(fn ($query) => $query->whereNull('t.expires_at')->orWhere('t.expires_at', '>', now()))
            ->whereNotNull('c.app_id')
            ->groupBy('c.app_id')
            ->select(['c.app_id', DB::raw('count(distinct t.user_id) as people'), DB::raw('count(*) as sessions')])
            ->get();

        $now = now();
        $sessions = 0;

        DB::transaction(function () use ($rows, $now, &$sessions) {
            DB::table('oauth_apps')->where('people', '>', 0)->update(['people' => 0, 'people_at' => $now]);

            foreach ($rows as $row) {
                $sessions += (int) $row->sessions;
                DB::table('oauth_apps')->where('id', (int) $row->app_id)->update(['people' => (int) $row->people, 'people_at' => $now]);
            }
        });

        Cache::forever(OauthAppUsageService::SESSIONS_KEY, ['sessions' => $sessions, 'at' => $now->toIso8601String()]);
    }
}
