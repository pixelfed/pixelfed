<?php

namespace App\Providers;

use App\Listeners\AuthLogin;
use App\Listeners\LogFailedLogin;
use App\Models\AccountInterstitial;
use App\Models\Avatar;
use App\Models\CustomFilter;
use App\Models\DirectMessage;
use App\Models\Follower;
use App\Models\HashtagFollow;
use App\Models\Like;
use App\Models\Media;
use App\Models\MediaTag;
use App\Models\ModLog;
use App\Models\Notification;
use App\Models\OAuthToken;
use App\Models\Profile;
use App\Models\Report;
use App\Models\Status;
use App\Models\StatusHashtag;
use App\Models\Story;
use App\Models\User;
use App\Models\UserFilter;
use App\Observers\AvatarObserver;
use App\Observers\FollowerObserver;
use App\Observers\HashtagFollowObserver;
use App\Observers\LikeObserver;
use App\Observers\ModLogObserver;
use App\Observers\NotificationObserver;
use App\Observers\ProfileObserver;
use App\Observers\StatusHashtagObserver;
use App\Observers\StatusObserver;
use App\Observers\UserFilterObserver;
use App\Observers\UserObserver;
use App\Policies\CustomFilterPolicy;
use App\Services\AccountService;
use App\Services\CloudDiskService;
use App\Services\ConfigCacheService;
use App\Services\EmbedService;
use App\Services\LinkPreviews\LinkPreviewFetcher;
use App\Services\LinkPreviews\LocalLinkPreviewFetcher;
use App\Services\OauthAppService;
use App\Services\QueueMetricsService;
use App\Services\RemoteActorRefresher;
use App\Services\UserOidcService;
use App\Util\Localization\EmptyStrippingFileLoader;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;
use Laravel\Passport\Client;
use Laravel\Passport\Events\AccessTokenCreated;
use Laravel\Passport\Passport;
use Laravel\Pulse\Facades\Pulse;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        if (config('instance.force_https_urls', true)) {
            URL::forceScheme('https');
        }

        ConfigCacheService::applyRuntime();

        $this->callAfterResolving('filesystem', fn (FilesystemManager $disks) => $disks->extend('s3', fn ($app, array $config) => $disks->createS3Driver(
            isset($config['admin_settings']) ? CloudDiskService::config($config['admin_settings']) : $config
        )));

        ResetPassword::toMailUsing(fn (User $user, string $token): MailMessage => (new MailMessage)
            ->subject(__('emails.reset.subject'))
            ->markdown('emails.account.password-reset', [
                'username' => $user->username,
                'minutes' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
                'url' => url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)),
            ]));

        Passport::$clientUuids = false;
        Passport::authorizationView('auth.oauth.authorize');

        Avatar::observe(AvatarObserver::class);
        Follower::observe(FollowerObserver::class);
        HashtagFollow::observe(HashtagFollowObserver::class);
        Like::observe(LikeObserver::class);
        Notification::observe(NotificationObserver::class);
        ModLog::observe(ModLogObserver::class);
        Profile::observe(ProfileObserver::class);
        StatusHashtag::observe(StatusHashtagObserver::class);
        User::observe(UserObserver::class);
        Status::observe(StatusObserver::class);
        UserFilter::observe(UserFilterObserver::class);

        Relation::morphMap([
            'App\AccountInterstitial' => AccountInterstitial::class,
            'App\DirectMessage' => DirectMessage::class,
            'App\Follower' => Follower::class,
            'App\Like' => Like::class,
            'App\Media' => Media::class,
            'App\MediaTag' => MediaTag::class,
            'App\Notification' => Notification::class,
            'App\Profile' => Profile::class,
            'App\Report' => Report::class,
            'App\Status' => Status::class,
            'App\Story' => Story::class,
            'App\User' => User::class,
            'App\UserFilter' => UserFilter::class,
        ]);

        Horizon::auth(function ($request) {
            return Auth::check() && $request->user()->is_admin;
        });
        Validator::includeUnvalidatedArrayKeys();

        Gate::policy(CustomFilter::class, CustomFilterPolicy::class);

        Event::listen(Login::class, AuthLogin::class);
        Event::listen(Failed::class, LogFailedLogin::class);
        Event::listen(AccessTokenCreated::class, fn (AccessTokenCreated $event) => OauthAppService::recordToken($event->tokenId, $event->clientId));

        Queue::after(fn (JobProcessed $event) => QueueMetricsService::record($event->job->getQueue(), false));
        Queue::failing(fn (JobFailed $event) => QueueMetricsService::record($event->job->getQueue(), true));

        Passport::clientModel()::created(function (Client $client) {
            try {
                OauthAppService::attach($client);
            } catch (Throwable) {
            }
        });

        Gate::define('viewPulse', function (User $user) {
            // is_admin is cast to bool on the User model, so a strict `=== 1`
            // never matches. Use a boolean check, consistent with viewHorizon.
            return (bool) $user->is_admin === true;
        });

        if (config('pulse.enabled', false)) {
            Pulse::user(function ($user) {
                $acct = AccountService::get($user->profile_id, true);

                return $acct ? [
                    'name' => $acct['username'],
                    'extra' => $user->email,
                    'avatar' => $acct['avatar'],
                ] : [
                    'name' => $user->username,
                    'extra' => 'DELETED',
                    'avatar' => '/storage/avatars/default.jpg',
                ];
            });
        }

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(512)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('embed', fn (Request $request) => EmbedService::limit($request));

        RateLimiter::for('klipy', function (Request $request) {
            return Limit::perMinute(max(1, (int) config('klipy.searches_per_minute', 30)))->by('klipy:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('app-signup', function (Request $request) {
            return Limit::perDay(100)->by($request->ip());
        });

        RateLimiter::for('app-code-verify', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email')));

            $emailKey = $email !== ''
                ? hash('sha256', $email)
                : 'missing';

            return [
                Limit::perHour(20)->by('app-code-verify:ip:'.$request->ip()),
                Limit::perHour(10)->by('app-code-verify:email:'.$emailKey),
            ];
        });

        RateLimiter::for('app-registration-confirm', function (Request $request) {
            $email = $request->input('email');

            $emailKey = is_string($email) && trim($email) !== ''
                ? hash('sha256', strtolower(trim($email)))
                : 'missing';

            return [
                Limit::perHour(20)->by('app-registration-confirm:ip:'.$request->ip()),
                Limit::perHour(10)->by('app-registration-confirm:email:'.$emailKey),
            ];
        });

        RateLimiter::for('app-code-resend', function (Request $request) {
            return Limit::perHour(10)->by($request->ip());
        });

        RateLimiter::for('account-lookup', function (Request $request) {
            return Limit::perDay(50)->by($request->ip());
        });

        RateLimiter::for('oauth-pat', function (Request $request) {
            $user = $request->user('web');

            $actor = $user
                ? 'u:'.$user->getAuthIdentifier()
                : 'ip:'.$request->ip();

            $tooMany = function (Request $request, array $headers) {
                return response()->json([
                    'message' => 'Too many requests',
                    'retry_after' => isset($headers['Retry-After'])
                        ? (int) $headers['Retry-After']
                        : null,
                    'debug' => 'oauth-pat limiter hit',
                    'headers' => $headers,
                ], 429)->withHeaders($headers)->header('X-Debug-Limiter', 'oauth-pat');
            };

            return [
                Limit::perMinute(3)
                    ->by("minute:{$actor}"),

                Limit::perHour(15)
                    ->by("hour:{$actor}"),

                Limit::perDay(20)
                    ->by("day:{$actor}"),
            ];
        });

        Passport::useTokenModel(OAuthToken::class);
        Passport::tokensExpireIn(now()->addDays(config('instance.oauth.token_expiration', 356)));
        Passport::refreshTokensExpireIn(now()->addDays(config('instance.oauth.refresh_expiration', 400)));

        Passport::tokensCan([
            'read' => 'Full read access to your account',
            'write' => 'Full write access to your account',
            'follow' => 'Ability to follow other profiles',
            'admin:read' => 'Read all data on the server',
            'admin:read:domain_blocks' => 'Read sensitive information of all domain blocks',
            'admin:read:registration_blocks' => 'Read registration blocks',
            'admin:write' => 'Modify all data on the server',
            'admin:write:domain_blocks' => 'Perform moderation actions on domain blocks',
            'admin:write:registration_blocks' => 'Create, change and remove registration blocks',
            'push' => 'Receive your push notifications',
            'security:read' => 'See which apps and devices have access to your account',
            'security:write' => 'Change your password and revoke access for other apps and devices',
        ]);

        Passport::defaultScopes([
            'read',
            'write',
            'follow',
            'push',
        ]);

        URL::useOrigin(config('app.url'));

        // Enable strict testing in dev/test only (false in production)
        // Model::preventLazyLoading(! $this->app->isProduction());
        // Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        // Model::preventAccessingMissingAttributes(! $this->app->isProduction());
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        Passport::ignoreRoutes();
        Pulse::ignoreRoutes();

        $this->app->scoped(RemoteActorRefresher::class);

        $this->app->bind(LinkPreviewFetcher::class, LocalLinkPreviewFetcher::class);

        $this->app->bind(UserOidcService::class, function () {
            return UserOidcService::build();
        });

        // Swap the translation loader so empty (untranslated) strings are
        // dropped at load time. This lets Laravel fall back to the fallback
        // locale for partially-translated locales instead of rendering blanks.
        $this->app->extend('translation.loader', function ($loader, $app) {
            return new EmptyStrippingFileLoader(
                $app['files'],
                $app['path.lang']
            );
        });
    }
}
