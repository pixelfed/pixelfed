<?php

namespace App\Jobs\OauthAppPipeline;

use App\Services\OauthAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class OauthAppRevokeTokens implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $timeout = 1800;

    public function __construct(public int $appId) {}

    public function handle(): void
    {
        DB::table('oauth_clients')
            ->where('app_id', $this->appId)
            ->where('pf_hold', OauthAppService::HOLD_REVOKED)
            ->select('id')
            ->chunkById(500, function ($clients) {
                $ids = $clients->pluck('id')->all();

                DB::table('oauth_refresh_tokens')
                    ->whereIn('access_token_id', DB::table('oauth_access_tokens')->select('id')->whereIn('client_id', $ids))
                    ->update(['revoked' => true]);

                DB::table('oauth_access_tokens')
                    ->whereIn('client_id', $ids)
                    ->where('revoked', false)
                    ->update(['revoked' => true, 'updated_at' => now()]);
            });
    }
}
