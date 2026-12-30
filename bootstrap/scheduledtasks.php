<?php

use App\Jobs\OauthAppPipeline\OauthAppStats;
use App\Services\Admin\DiagnosticsService;
use App\Services\SuggestionDismissalService;
use Illuminate\Console\Scheduling\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled Tasks
|--------------------------------------------------------------------------
|
| Central definition of the application's scheduled commands. This file is
| required from bootstrap/app.php's withSchedule() closure with the active
| Schedule instance available as $schedule.
|
*/

/** @var Schedule $schedule */
$schedule->command('media:optimize')->hourlyAt(40)->onOneServer();
$schedule->command('media:gc')->hourlyAt(5)->onOneServer();
$schedule->command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
$schedule->command('story:gc')->everyFiveMinutes()->onOneServer();
$schedule->command('story:repair-index')->everyTenMinutes()->onOneServer()->withoutOverlapping(10);
$schedule->command('gc:failedjobs')->dailyAt(3)->onOneServer();
$schedule->command('gc:passwordreset')->dailyAt('09:41')->onOneServer();
$schedule->command('gc:sessions')->twiceDaily(13, 23)->onOneServer();
$schedule->command('storage:maintenance')->dailyAt('04:15')->onOneServer();
$schedule->command('app:weekly-instance-scan')->weeklyOn(2, '4:20')->onOneServer();
$schedule->command('app:collections-prune-remote')->weeklyOn(4, '4:35')->onOneServer()->withoutOverlapping(720);
$schedule->command('app:starter-kits-prune-remote')->weeklyOn(4, '4:50')->onOneServer()->withoutOverlapping(720);
$schedule->command('app:cleanup-expired-app-registrations')->dailyAt(1)->onOneServer();
$schedule->command('passport:purge')->everyFourHours(20)->onOneServer();
$schedule->job(new OauthAppStats, 'low')->dailyAt('02:35')->onOneServer();
$schedule->call(fn () => DiagnosticsService::heartbeat())->everyMinute()->name('diagnostics:heartbeat')->onOneServer();
$schedule->command('notifications:prune-old')->everySixHours(33)->onOneServer()->withoutOverlapping(360);
$schedule->command('app:suspension-maintenance')->everyFiveMinutes()->onOneServer()->withoutOverlapping(30);

if ((bool) config_cache('pixelfed.cloud_storage') && (bool) config_cache('media.delete_local_after_cloud')) {
    // Upload any local stragglers to cloud and GC verified local copies.
    $schedule->command('admin:MediaMoveStorageLocalToCloud --force --limit=500')->hourlyAt(15)->onOneServer()->withoutOverlapping(3600);
}

if (config('import.instagram.enabled')) {
    $schedule->command('app:transform-imports')->twiceDaily(13, 22)->onOneServer();
    $schedule->command('app:import-upload-garbage-collection')->hourlyAt(51)->onOneServer();
    $schedule->command('app:import-remove-deleted-accounts')->hourlyAt(37)->onOneServer();
    $schedule->command('app:import-upload-clean-storage')->twiceDailyAt(1, 13, 32)->onOneServer();

    if (config('import.instagram.storage.cloud.enabled') && (bool) config_cache('pixelfed.cloud_storage')) {
        $schedule->command('app:import-upload-media-to-cloud-storage')->hourlyAt(39)->onOneServer();
    }
}

$schedule->command('app:hashtag-cached-count-update')->hourlyAt(25)->onOneServer();
$schedule->command('app:group-like-digests')->hourlyAt(12)->onOneServer()->withoutOverlapping(60);
$schedule->command('email:weekly-digest')->hourlyAt(9)->onOneServer()->withoutOverlapping(60);
$schedule->command('email:inactive')->dailyAt('15:20')->onOneServer()->withoutOverlapping(60);
$schedule->command('app:group-image-copies')->hourlyAt(47)->onOneServer()->withoutOverlapping(60);
$schedule->command('discover:rank')->everyFifteenMinutes()->onOneServer()->withoutOverlapping(30);
$schedule->command('discover:prune')->dailyAt('04:20')->onOneServer();
$schedule->call(fn () => SuggestionDismissalService::prune())->dailyAt('04:35')->name('suggestions:prune')->onOneServer();
$schedule->command('onboarding:close-expired')->dailyAt('04:50')->onOneServer();
$schedule->command('announcements:sync')->weeklyOn(1, '4:05')->onOneServer();
$schedule->command('app:profile-links-recheck')->dailyAt('05:10')->onOneServer()->withoutOverlapping(120);
$schedule->command('app:status-fetchers-prune')->dailyAt('05:40')->onOneServer()->withoutOverlapping(60);
$schedule->command('app:account-post-count-stat-update')->everySixHours(25)->onOneServer();

if ((bool) config('scheduledtasks.account_storage_reconcile')) {
    $schedule->command('user:storage:recalculate --stale=168')->weeklyOn(3, '3:30')->onOneServer()->withoutOverlapping(1440);
}

$schedule->command('app:instance-update-total-local-posts')->twiceDailyAt(1, 13, 45)->onOneServer();

if ((bool) config('federation.activitypub.block_sync.enabled', true)) {
    $schedule->command('federation:block-sync-reconcile')->dailyAt('03:40')->onOneServer()->withoutOverlapping(120);
}

if ((bool) config('federation.protected_comments.enabled', true)) {
    $schedule->command('protected-comments:sync')->hourlyAt(17)->onOneServer()->withoutOverlapping(60);
}
