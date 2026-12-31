<?php

use App\Http\Controllers\Admin\AdminWebController;
use Illuminate\Contracts\View\Factory;
use Laravel\Horizon\Http\Controllers\HomeController as HorizonHomeController;
use Laravel\Pulse\Pulse;

// Laravel Pulse + Horizon dashboards, kept under `admin/*` so their routes can
// never collide with the `{username}` profile catch-all in routes/web.php
Route::domain(config('pixelfed.domain.app'))->middleware(['localization'])->group(function () {
    Route::get(config('pulse.path', 'admin/pulse'), function (Pulse $pulse, Factory $view) {
        return $view->make('pulse::dashboard');
    })->middleware('pulse')->name('pulse');

    Route::get(config('horizon.path'), [HorizonHomeController::class, 'index'])
        ->middleware('horizon')
        ->name('horizon.base');
});

Route::domain(config('pixelfed.domain.admin'))->prefix('i/admin')->middleware(['localization'])->group(function () {
    Route::get('dashboard', [AdminWebController::class, 'index'])->middleware('staff')->name('admin.home');
    Route::get('reports', [AdminWebController::class, 'index'])->middleware('staff:reports')->name('admin.reports');
    Route::get('autospam', [AdminWebController::class, 'index'])->middleware('staff:autospam')->name('admin.autospam');
    Route::get('appeals', [AdminWebController::class, 'index'])->middleware('staff:appeals')->name('admin.appeals');
    Route::get('messages', [AdminWebController::class, 'index'])->middleware('staff:messages')->name('admin.messages');
    Route::get('users', [AdminWebController::class, 'index'])->middleware('staff:users.view')->name('admin.users');
    Route::get('users/{id}', [AdminWebController::class, 'index'])->middleware('staff:users.view')->whereNumber('id')->name('admin.users.show');
    Route::get('users/remote/{id}', [AdminWebController::class, 'index'])->middleware('staff:users.view')->whereNumber('id')->name('admin.users.remote');
    Route::get('networks', [AdminWebController::class, 'index'])->middleware('staff:users.view')->name('admin.networks');
    Route::get('networks/{asn}', [AdminWebController::class, 'index'])->middleware('staff:users.view')->whereNumber('asn')->name('admin.networks.show');
    Route::get('roles', [AdminWebController::class, 'index'])->middleware('staff:roles')->name('admin.roles');
    Route::get('onboarding', [AdminWebController::class, 'index'])->middleware('staff:onboarding')->name('admin.onboarding');
    Route::get('invites', [AdminWebController::class, 'index'])->middleware('staff:settings')->name('admin.invites');
    Route::get('signups', [AdminWebController::class, 'index'])->middleware('staff:signups')->name('admin.signups');
    Route::get('ip-data', [AdminWebController::class, 'index'])->middleware('staff:ip_data')->name('admin.ip-data');
    Route::get('posts', [AdminWebController::class, 'index'])->middleware('staff:posts')->name('admin.posts');
    Route::get('stories', [AdminWebController::class, 'index'])->middleware('staff:stories')->name('admin.stories');
    Route::get('groups', [AdminWebController::class, 'index'])->middleware('staff:groups')->name('admin.groups');
    Route::get('hashtags', [AdminWebController::class, 'index'])->middleware('staff:hashtags')->name('admin.hashtags');
    Route::get('discover', [AdminWebController::class, 'index'])->middleware('staff:discover')->name('admin.discover');
    Route::get('discover/removed', [AdminWebController::class, 'index'])->middleware('staff:discover')->name('admin.discover.removed');
    Route::get('emoji', [AdminWebController::class, 'index'])->middleware('staff:emoji')->name('admin.emoji');
    Route::get('servers', [AdminWebController::class, 'index'])->middleware('staff:servers')->name('admin.servers');
    Route::get('servers/{domain}', [AdminWebController::class, 'index'])->middleware('staff:servers')->where('domain', '[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+')->name('admin.servers.show');
    Route::get('delivery', [AdminWebController::class, 'index'])->middleware('staff:delivery')->name('admin.delivery');
    Route::get('directory', [AdminWebController::class, 'index'])->middleware('staff:directory')->name('admin.directory');
    Route::get('settings', [AdminWebController::class, 'index'])->middleware('staff:settings')->name('admin.settings');
    Route::get('settings/{section}', [AdminWebController::class, 'index'])->middleware('staff:settings')->whereIn('section', ['general', 'landing', 'branding', 'appearance', 'registration', 'media', 'federation', 'moderation', 'email', 'storage', 'advanced'])->name('admin.settings.section');
    Route::get('settings/landing-preview', [AdminWebController::class, 'index'])->middleware('staff:settings')->name('admin.settings.landing-preview');
    Route::get('pages', [AdminWebController::class, 'index'])->middleware('staff:pages')->name('admin.pages');
    Route::get('newsroom', [AdminWebController::class, 'index'])->middleware('staff:newsroom')->name('admin.newsroom');
    Route::get('apps', [AdminWebController::class, 'index'])->middleware('staff:apps')->name('admin.apps');
    Route::get('queues', [AdminWebController::class, 'index'])->middleware('staff:queues')->name('admin.queues');
    Route::get('places', [AdminWebController::class, 'index'])->middleware('staff:places')->name('admin.places');
    Route::get('diagnostics', [AdminWebController::class, 'index'])->middleware('staff:diagnostics')->name('admin.diagnostics');

    Route::redirect('/', '/i/admin/dashboard');
    Route::redirect('timeline', config('app.url').'/timeline');
    Route::redirect('stats', '/i/admin/dashboard');

    Route::redirect('reports/legacy', '/i/admin/reports');
    Route::get('reports/show/{id}', [AdminWebController::class, 'report'])->middleware('staff:reports')->whereNumber('id');
    Route::redirect('reports/autospam', '/i/admin/autospam');
    Route::get('reports/autospam/{id}', [AdminWebController::class, 'autospamItem'])->middleware('staff:autospam')->whereNumber('id');
    Route::redirect('reports/appeals', '/i/admin/appeals');
    Route::get('reports/appeal/{id}', [AdminWebController::class, 'appeal'])->middleware('staff:appeals')->whereNumber('id');
    Route::redirect('reports/email-verifications', '/i/admin/users?email_checks=1');
    Route::redirect('autospam/home', '/i/admin/autospam?words=1');
    Route::redirect('messages/home', '/i/admin/messages');
    Route::get('messages/show/{id}', [AdminWebController::class, 'message'])->middleware('staff:messages')->whereNumber('id');

    Route::redirect('users/list', '/i/admin/users');
    Route::get('users/show/{id}', [AdminWebController::class, 'user'])->middleware('staff:users.view')->whereNumber('id');
    Route::get('users/edit/{id}', [AdminWebController::class, 'userEdit'])->middleware('staff:users.view')->whereNumber('id');
    Route::get('users/{id}/content', [AdminWebController::class, 'index'])->middleware('staff:users.view')->whereNumber('id');
    Route::get('users/{section}/{id}', [AdminWebController::class, 'userSection'])->middleware('staff:users.view')->whereIn('section', ['activity', 'message', 'modtools', 'modlogs', 'delete'])->whereNumber('id');
    Route::redirect('users/invites', '/i/admin/invites');
    Route::redirect('users/invites/create', '/i/admin/invites?new=1');
    Route::redirect('profiles', '/i/admin/users?scope=remote');
    Route::redirect('profiles/list', '/i/admin/users?scope=remote');
    Route::get('profiles/edit/{id}', [AdminWebController::class, 'profile'])->middleware('staff:users.view')->whereNumber('id');
    Route::redirect('asf', '/i/admin/users?hidden=1');
    Route::redirect('asf/home', '/i/admin/users?hidden=1');
    Route::redirect('asf/create', '/i/admin/users?hidden=1');
    Route::redirect('asf/edit/{id}', '/i/admin/users?hidden=1');

    Route::redirect('curated-onboarding', '/i/admin/onboarding');
    Route::redirect('curated-onboarding/home', '/i/admin/onboarding');
    Route::redirect('curated-onboarding/templates', '/i/admin/onboarding?templates=1');
    Route::redirect('curated-onboarding/templates/create', '/i/admin/onboarding?templates=1');
    Route::redirect('curated-onboarding/templates/edit/{id}', '/i/admin/onboarding?templates=1');
    Route::get('curated-onboarding/show/{id}', [AdminWebController::class, 'application'])->middleware('staff:onboarding')->whereNumber('id');
    Route::get('curated-onboarding/show/{id}/{preview}', [AdminWebController::class, 'application'])->middleware('staff:onboarding')->whereNumber('id')->whereIn('preview', ['preview-message', 'preview-details-message']);
    Route::redirect('registration-blocks', '/i/admin/signups');
    Route::redirect('registration-blocks/export', '/i/admin/signups');

    Route::redirect('statuses', '/i/admin/posts');
    Route::redirect('statuses/list', '/i/admin/posts');
    Route::get('statuses/show/{id}', [AdminWebController::class, 'post'])->middleware('staff:posts')->whereNumber('id');
    Route::get('media', [AdminWebController::class, 'media'])->middleware('staff:posts');
    Route::redirect('media/list', '/i/admin/posts');
    Route::get('media/show/{id}', [AdminWebController::class, 'mediaShow'])->middleware('staff:posts')->whereNumber('id');
    Route::redirect('stories/list', '/i/admin/stories');
    Route::redirect('hashtags/home', '/i/admin/hashtags');
    Route::redirect('discover/home', '/i/admin/discover');
    Route::redirect('discover/category/create', '/i/admin/discover');
    Route::redirect('discover/category/edit/{id}', '/i/admin/discover');
    Route::redirect('custom-emoji', '/i/admin/emoji');
    Route::redirect('custom-emoji/home', '/i/admin/emoji');
    Route::redirect('custom-emoji/new', '/i/admin/emoji');
    Route::redirect('custom-emoji/duplicates/{id}', '/i/admin/emoji');

    Route::redirect('instances', '/i/admin/servers');
    Route::get('instances/show/{id}', [AdminWebController::class, 'server'])->middleware('staff:servers')->whereNumber('id');
    Route::redirect('directory/home', '/i/admin/directory');

    Route::redirect('settings/custom-css', '/i/admin/settings?section=advanced');
    Route::redirect('settings/features', '/i/admin/settings?section=federation');
    Route::redirect('settings/storage', '/i/admin/settings?section=storage');
    Route::redirect('settings/system', '/i/admin/settings?section=advanced');
    Route::redirect('settings/maintenance', '/i/admin/settings');
    Route::redirect('settings/backups', '/i/admin/settings');
    Route::redirect('settings/pages', '/i/admin/pages');
    Route::redirect('settings/pages/edit', '/i/admin/pages');
    Route::redirect('site-news', '/i/admin/newsroom');
    Route::redirect('newsroom/create', '/i/admin/newsroom?new=1');
    Route::get('newsroom/edit/{id}', [AdminWebController::class, 'newsroom'])->middleware('staff:newsroom')->whereNumber('id');
    Route::redirect('apps/home', '/i/admin/apps');
    Route::redirect('diagnostics/home', '/i/admin/diagnostics');
});
