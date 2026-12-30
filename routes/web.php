<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountInterstitialController;
use App\Http\Controllers\AdminInviteController;
use App\Http\Controllers\AppRegisterController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\OAuthAccountController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\AuthorizeInteractionController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CuratedRegisterController;
use App\Http\Controllers\DiscoverController;
use App\Http\Controllers\EmailUnsubscribeController;
use App\Http\Controllers\EmbedController;
use App\Http\Controllers\FederationController;
use App\Http\Controllers\GatedObjectController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GroupFederationController;
use App\Http\Controllers\Groups\GroupsTopicController;
use App\Http\Controllers\InternalApiController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MobileController;
use App\Http\Controllers\NewsroomController;
use App\Http\Controllers\OAuth\ApiTokenController;
use App\Http\Controllers\OAuth\OAuthClientController;
use App\Http\Controllers\OAuth\OobAuthorizationController;
use App\Http\Controllers\ParentalControlsController;
use App\Http\Controllers\PersonalAccessTokenController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\RemoteAuthController;
use App\Http\Controllers\RemoteOidcController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SpaController;
use App\Http\Controllers\StarterKitController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\StoryPageController;
use App\Http\Controllers\SuspensionController;
use App\Http\Controllers\TimelineController;
use App\Http\Controllers\UserEmailForgotController;
use App\Http\Controllers\WebUiController;
use App\Http\Middleware\OauthHeldClient;
use App\Services\ActivityIntentService;
use App\Services\Email\EmailPreferenceService;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizedAccessTokenController;
use Laravel\Passport\Http\Controllers\ClientController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;
use Laravel\Passport\Http\Controllers\TransientTokenController;
use Spatie\Honeypot\ProtectAgainstSpam;

Route::domain(config('pixelfed.domain.app'))->middleware(['localization'])->group(function () {
    Route::get('/', [SiteController::class, 'home'])->name('timeline.personal');
    Route::redirect('/home', '/')->name('home');
    Route::get('manifest.json', [PwaController::class, 'manifest']);
    Route::get('offline', [PwaController::class, 'offline']);
    Route::post('share-target', [PwaController::class, 'share']);
    Route::get('tags/{name}', [WebUiController::class, 'tag']);
    Route::middleware('auth')->group(function () {
        Route::get('search', [WebUiController::class, 'show']);
        Route::get('compose', [WebUiController::class, 'show']);
        Route::get('notifications', [WebUiController::class, 'show']);
        Route::get('messages/{id?}', [WebUiController::class, 'show'])->whereNumber('id');
        Route::get('bookmarks', [WebUiController::class, 'show']);
    });
    Route::get('web/directory', [LandingController::class, 'directoryRedirect']);
    Route::get('web/explore', [LandingController::class, 'exploreRedirect']);
    Route::get('authorize_interaction', [AuthorizeInteractionController::class, 'get']);

    Route::get('register', [RegisterController::class, 'showRegistrationForm'])->name('register')->middleware('registration.ip');
    Route::post('register', [RegisterController::class, 'register'])->middleware([ProtectAgainstSpam::class, 'registration.ip']);

    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [LoginController::class, 'login']);
    Route::post('login/2fa', [LoginController::class, 'verifyTwoFactor'])->middleware('throttle:10,1')->name('login.2fa');
    Route::get('login/cancel', [LoginController::class, 'cancelPendingLogin'])->name('login.cancel');
    Route::get('login/verify/continue', [LoginController::class, 'continueAfterVerification'])->middleware('throttle:20,1')->name('login.verify.continue');
    Route::post('login/verify/resend', [LoginController::class, 'resendVerification'])->middleware('throttle:3,10')->name('login.verify.resend');
    Route::post('login/verify/email', [LoginController::class, 'updatePendingEmail'])->middleware('throttle:3,10')->name('login.verify.email');
    Route::get('i/confirm-email/{userToken}/{randomToken}', [LoginController::class, 'confirmEmail'])->name('login.verify.confirm');
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('i/email/unsubscribe/{user}/{list}', [EmailUnsubscribeController::class, 'show'])->whereNumber('user')->whereIn('list', EmailPreferenceService::LISTS)->middleware(['signed:relative', 'throttle:30,1'])->name('email.unsubscribe');
    Route::post('i/email/unsubscribe/{user}/{list}', [EmailUnsubscribeController::class, 'store'])->whereNumber('user')->whereIn('list', EmailPreferenceService::LISTS)->middleware(['signed:relative', 'throttle:30,1']);
    Route::get('password/reset', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('password/email', [ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email');
    Route::get('password/reset/{token}', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('password/reset', [ResetPasswordController::class, 'reset'])->name('password.update');

    Route::get('auth/oidc/start', [RemoteOidcController::class, 'start']);
    Route::get('auth/oidc/callback', [RemoteOidcController::class, 'handleCallback']);

    Route::get('auth/raw/mastodon/start', [RemoteAuthController::class, 'startRedirect']);
    Route::post('auth/raw/mastodon/config', [RemoteAuthController::class, 'getConfig']);
    Route::post('auth/raw/mastodon/domains', [RemoteAuthController::class, 'getAuthDomains']);
    Route::post('auth/raw/mastodon/start', [RemoteAuthController::class, 'start']);
    Route::post('auth/raw/mastodon/redirect', [RemoteAuthController::class, 'redirect']);
    Route::get('auth/raw/mastodon/preflight', [RemoteAuthController::class, 'preflight']);
    Route::get('auth/mastodon/start', [RemoteAuthController::class, 'startPage']);
    Route::get('auth/mastodon/callback', [RemoteAuthController::class, 'handleCallback']);
    Route::get('auth/mastodon/getting-started', [RemoteAuthController::class, 'onboarding']);
    Route::post('auth/raw/mastodon/s/check', [RemoteAuthController::class, 'sessionCheck']);
    Route::post('auth/raw/mastodon/s/prefill', [RemoteAuthController::class, 'sessionGetMastodonData']);
    Route::post('auth/raw/mastodon/s/username-check', [RemoteAuthController::class, 'sessionValidateUsername']);
    Route::post('auth/raw/mastodon/s/email-check', [RemoteAuthController::class, 'sessionValidateEmail']);
    Route::post('auth/raw/mastodon/s/following', [RemoteAuthController::class, 'sessionGetMastodonFollowers']);
    Route::post('auth/raw/mastodon/s/submit', [RemoteAuthController::class, 'handleSubmit'])->middleware('registration.ip');
    Route::post('auth/raw/mastodon/s/store-bio', [RemoteAuthController::class, 'storeBio']);
    Route::post('auth/raw/mastodon/s/store-avatar', [RemoteAuthController::class, 'storeAvatar']);
    Route::post('auth/raw/mastodon/s/account-to-id', [RemoteAuthController::class, 'accountToId']);
    Route::post('auth/raw/mastodon/s/finish-up', [RemoteAuthController::class, 'finishUp']);
    Route::post('auth/raw/mastodon/s/login', [RemoteAuthController::class, 'handleLogin']);
    Route::get('auth/pci/{id}/{code}', [ParentalControlsController::class, 'inviteRegister']);
    Route::post('auth/pci/{id}/{code}', [ParentalControlsController::class, 'inviteRegisterStore'])->middleware(ProtectAgainstSpam::class);

    Route::get('auth/sign_up', [SiteController::class, 'curatedOnboarding'])->name('auth.curated-onboarding');
    Route::post('auth/sign_up', [CuratedRegisterController::class, 'proceed'])->middleware('registration.ip');
    Route::get('auth/sign_up/concierge/response-sent', [CuratedRegisterController::class, 'conciergeResponseSent']);
    Route::get('auth/sign_up/concierge', [CuratedRegisterController::class, 'concierge']);
    Route::post('auth/sign_up/concierge', [CuratedRegisterController::class, 'conciergeStore']);
    Route::get('auth/sign_up/concierge/form', [CuratedRegisterController::class, 'conciergeFormShow']);
    Route::post('auth/sign_up/concierge/form', [CuratedRegisterController::class, 'conciergeFormStore']);
    Route::get('auth/sign_up/confirm', [CuratedRegisterController::class, 'confirmEmail']);
    Route::post('auth/sign_up/confirm', [CuratedRegisterController::class, 'confirmEmailHandle']);
    Route::get('auth/sign_up/confirmed', [CuratedRegisterController::class, 'emailConfirmed']);
    Route::get('auth/sign_up/resend-confirmation', [CuratedRegisterController::class, 'resendConfirmation']);
    Route::post('auth/sign_up/resend-confirmation', [CuratedRegisterController::class, 'resendConfirmationProcess']);
    Route::get('auth/forgot/email', [UserEmailForgotController::class, 'index'])->name('email.forgot');
    Route::post('auth/forgot/email', [UserEmailForgotController::class, 'store'])->middleware('throttle:10,900,forgotEmail');

    Route::name('passport.')->prefix('oauth')->middleware('oauth-web')->group(function () {
        Route::post('/token', [ApiTokenController::class, 'issueToken'])
            ->name('token')
            ->middleware('throttle:10,1');

        Route::get('/authorize', [AuthorizationController::class, 'authorize'])
            ->name('authorizations.authorize')
            ->middleware(['throttle:10,1', OauthHeldClient::class]);

        Route::middleware(['auth:web'])->group(function () {
            Route::post('/token/refresh', [TransientTokenController::class, 'refresh'])
                ->name('token.refresh');

            Route::post('/authorize', [OobAuthorizationController::class, 'approve'])
                ->name('authorizations.approve');

            Route::post('/authorize/account', [OAuthAccountController::class, 'switch'])
                ->middleware('throttle:30,1')
                ->name('authorizations.account');

            Route::delete('/authorize', [DenyAuthorizationController::class, 'deny'])
                ->name('authorizations.deny');

            Route::get('/tokens', [AuthorizedAccessTokenController::class, 'forUser'])
                ->name('tokens.index');

            Route::delete('/tokens/{token_id}', [AuthorizedAccessTokenController::class, 'destroy'])
                ->name('tokens.destroy');

            Route::middleware('dangerzone')->group(function () {
                Route::get('/clients', [ClientController::class, 'forUser'])
                    ->name('clients.index');

                Route::post('/clients', [ClientController::class, 'store'])
                    ->name('clients.store');

                Route::put('/clients/{client_id}', [ClientController::class, 'update'])
                    ->name('clients.update');

                Route::delete('/clients/{client_id}', [OAuthClientController::class, 'destroy'])
                    ->name('clients.destroy');

                Route::get('/scopes', [PersonalAccessTokenController::class, 'scopes'])
                    ->name('scopes.index');

                Route::get('/personal-access-tokens', [PersonalAccessTokenController::class, 'index'])
                    ->name('personal.tokens.index');

                Route::post('/personal-access-tokens', [PersonalAccessTokenController::class, 'store'])
                    ->name('personal.tokens.store')
                    ->middleware('throttle:oauth-pat');

                Route::post('/personal-access-tokens/{token_id}/renew', [PersonalAccessTokenController::class, 'renew'])
                    ->name('personal.tokens.renew')
                    ->middleware('throttle:oauth-pat');

                Route::delete('/personal-access-tokens/{token_id}', [PersonalAccessTokenController::class, 'destroy'])
                    ->name('personal.tokens.destroy');
            });
        });
    });

    Route::get('discover', [WebUiController::class, 'discover'])->name('discover');
    Route::get('discover/c/{slug}', [WebUiController::class, 'discoverCategory'])->where('slug', '[A-Za-z0-9_-]+');

    Route::get('discover/tags/{hashtag}', [DiscoverController::class, 'showTags']);
    Route::get('discover/places/{id}/{slug}', [PlaceController::class, 'show'])->whereNumber('id');

    Route::get('/i/app-email-verify', [AppRegisterController::class, 'index'])->middleware('registration.ip');
    Route::post('/i/app-email-verify', [AppRegisterController::class, 'store'])->middleware(['throttle:app-signup', 'registration.ip']);
    Route::get('/i/app-email-resend', [AppRegisterController::class, 'resendVerification']);
    Route::post('/i/app-email-resend', [AppRegisterController::class, 'resendVerificationStore'])->middleware(['throttle:app-code-resend', 'registration.ip']);

    Route::prefix('i')->group(function () {
        Route::redirect('/', '/');
        Route::get('compose', [WebUiController::class, 'redirect'])->defaults('to', '/compose')->name('compose');
        Route::get('lang/{locale}', [SiteController::class, 'changeLocale']);
        Route::get('restored', [AccountController::class, 'accountRestored']);

        Route::get('auth/sudo', [AccountController::class, 'confirmPassword'])->name('password.confirm');
        Route::post('auth/sudo', [AccountController::class, 'confirmPasswordStore'])->middleware('throttle:5,1');

        Route::get('results', [WebUiController::class, 'searchResults']);
        Route::get('welcome', [WebUiController::class, 'show'])->middleware('auth');
        Route::get('archive', [WebUiController::class, 'show'])->middleware('auth');
        Route::get('circles', [WebUiController::class, 'show'])->middleware('auth');
        Route::get('every-color/{year?}', [WebUiController::class, 'show'])->middleware('auth')->whereNumber('year');

        Route::prefix('report')->group(function () {
            Route::get('/', [ReportController::class, 'showForm'])->name('report.form');
            Route::get('{reason}', [ReportController::class, 'showForm'])->whereIn('reason', ['not-interested', 'spam', 'sensitive', 'abusive']);
            Route::get('{reason}/{object}', [ReportController::class, 'showForm'])
                ->whereIn('reason', ['spam', 'sensitive', 'abusive'])
                ->whereIn('object', ['comment', 'post', 'profile']);
        });

        Route::get('collections/create', [CollectionController::class, 'create'])->middleware('auth');

        Route::get('me', [ProfileController::class, 'meRedirect']);
        Route::get('intent/follow', [SiteController::class, 'followIntent']);
        Route::get('intents/{type}', [AuthorizeInteractionController::class, 'intent'])->whereIn('type', ActivityIntentService::PAGES);
        Route::get('rs/{id}', [StoryPageController::class, 'remote']);
        Route::get('stories/new', [StoryPageController::class, 'compose']);
        Route::get('my/story', [StoryPageController::class, 'mine']);
        Route::get('web/profile/_/{id}', [InternalApiController::class, 'remoteProfile']);
        Route::get('web/post/_/{profileId}/{statusid}', [InternalApiController::class, 'remoteStatus']);

        Route::get('import/job/{uuid}/{step}', [WebUiController::class, 'redirect'])->whereIn('step', ['1', '2', '3'])->defaults('to', '/settings/import');

        Route::get('redirect', [SiteController::class, 'redirectUrl']);

        Route::get('warning', [AccountInterstitialController::class, 'get']);
        Route::post('warning', [AccountInterstitialController::class, 'read']);

        Route::get('suspended', [SuspensionController::class, 'show'])->name('account.suspended');
        Route::post('suspended/appeal', [SuspensionController::class, 'appeal'])->middleware('throttle:5,60');
        Route::post('suspended/export', [SuspensionController::class, 'export'])->middleware('throttle:20,60');
        Route::post('suspended/delete', [SuspensionController::class, 'destroy'])->middleware('throttle:5,60');

        Route::get('contact-admin-response/{id}', [ContactController::class, 'showAdminResponse']);

        Route::get('web/my-portfolio', [PortfolioController::class, 'myRedirect']);
        Route::get('web/hashtag/{tag}', [SpaController::class, 'hashtagRedirect']);
        Route::get('web/username/{id}', [SpaController::class, 'usernameRedirect']);
        Route::get('web/post/{id}', [SpaController::class, 'webPost']);
        Route::get('web/profile/{id}', [SpaController::class, 'webProfile']);

        Route::get('web/{q}', [SpaController::class, 'index'])->where('q', '.*');
        Route::get('web', [SpaController::class, 'index']);
    });

    Route::prefix('account')->group(function () {
        Route::redirect('/', '/');
        Route::get('direct', [WebUiController::class, 'redirect'])->defaults('to', '/messages');
        Route::get('direct/t/{id}', [WebUiController::class, 'directThread'])->middleware('auth');
        Route::get('activity', [WebUiController::class, 'redirect'])->defaults('to', '/notifications')->name('notifications');
        Route::get('follow-requests', [WebUiController::class, 'followRequests'])->name('follow-requests');
        Route::get('portfolio/{username}.json', [PortfolioController::class, 'getApFeed']);
        Route::get('portfolio/{username}.rss', [PortfolioController::class, 'getRssFeed']);
    });

    Route::prefix('settings')->group(function () {
        Route::middleware('auth')->group(function () {
            Route::get('/', [WebUiController::class, 'show'])->name('settings');
            Route::get('account', [WebUiController::class, 'show'])->name('settings.account');
            Route::get('account/language', [WebUiController::class, 'show'])->name('settings.language');
            Route::get('profile', [WebUiController::class, 'show'])->name('settings.profile');
            Route::get('profile/edit', [WebUiController::class, 'show'])->name('settings.profile.edit');
            Route::get('profile-layout', [WebUiController::class, 'show']);
            Route::get('privacy-and-safety', [WebUiController::class, 'show'])->name('settings.privacy-and-safety');
            Route::get('blocked-and-muted', [WebUiController::class, 'show'])->name('settings.blocked-and-muted');
            Route::get('feeds-and-media', [WebUiController::class, 'show'])->name('settings.feeds-and-media');
            Route::get('apps-and-data', [WebUiController::class, 'show'])->name('settings.apps-and-data');
            Route::get('email', [WebUiController::class, 'show'])->name('settings.email');
            Route::get('password', [WebUiController::class, 'show'])->name('settings.password');
            Route::get('privacy', [WebUiController::class, 'show'])->name('settings.privacy');
            Route::get('privacy/muted', [WebUiController::class, 'show']);
            Route::get('privacy/blocked', [WebUiController::class, 'show']);
            Route::get('privacy/domains', [WebUiController::class, 'show']);
            Route::get('privacy/featured', [WebUiController::class, 'show']);
            Route::get('privacy/quotes', [WebUiController::class, 'show'])->name('settings.privacy.quotes');
            Route::get('security', [WebUiController::class, 'show'])->name('settings.security');
            Route::get('security/two-factor', [WebUiController::class, 'show']);
            Route::get('security/sessions', [WebUiController::class, 'show']);
            Route::get('security/activity', [WebUiController::class, 'show']);
            Route::get('notifications', [WebUiController::class, 'show'])->name('settings.notifications');
            Route::get('notifications/groups', [WebUiController::class, 'show']);
            Route::get('media', [WebUiController::class, 'show'])->name('settings.media');
            Route::get('portfolio', [WebUiController::class, 'show']);
            Route::get('filters', [WebUiController::class, 'show'])->name('settings.filters');
            Route::get('timeline', [WebUiController::class, 'show'])->name('settings.timeline');
            Route::get('discover', [WebUiController::class, 'show'])->name('settings.discover');
            Route::get('relationships', [WebUiController::class, 'show'])->name('settings.relationships');
            Route::get('accessibility', [WebUiController::class, 'show'])->name('settings.accessibility');
            Route::get('accessibility/alt-text', [WebUiController::class, 'show'])->name('settings.accessibility.alt-text');
            Route::get('translation', [WebUiController::class, 'show'])->name('settings.translation');
            Route::get('applications', [WebUiController::class, 'show'])->name('settings.applications');
            Route::get('import', [WebUiController::class, 'show'])->name('settings.import');
            Route::get('data-export', [WebUiController::class, 'show'])->name('settings.dataexport');
            Route::get('aliases', [WebUiController::class, 'show']);
            Route::get('migration', [WebUiController::class, 'show']);
            Route::get('parental-controls', [WebUiController::class, 'show'])->name('settings.parental-controls');
            Route::get('parental-controls/add', [WebUiController::class, 'show'])->name('settings.pc.add');
            Route::get('parental-controls/manage/{id}', [WebUiController::class, 'show'])->whereNumber('id');
            Route::get('developers', [WebUiController::class, 'show'])->name('settings.developers')->middleware('dangerzone');
        });

        Route::get('home', [WebUiController::class, 'redirect'])->defaults('to', '/settings');
        Route::get('avatar', [WebUiController::class, 'redirect'])->defaults('to', '/settings/profile/edit')->name('settings.avatar');
        Route::get('privacy/muted-users', [WebUiController::class, 'redirect'])->defaults('to', '/settings/privacy/muted')->name('settings.privacy.muted-users');
        Route::get('privacy/blocked-users', [WebUiController::class, 'redirect'])->defaults('to', '/settings/privacy/blocked')->name('settings.privacy.blocked-users');
        Route::get('privacy/domain-blocks', [WebUiController::class, 'redirect'])->defaults('to', '/settings/privacy/domains')->name('settings.privacy.domain-blocks');
        Route::get('privacy/blocked-instances', [WebUiController::class, 'redirect'])->defaults('to', '/settings/privacy/domains')->name('settings.privacy.blocked-instances');
        Route::get('privacy/blocked-keywords', [WebUiController::class, 'redirect'])->defaults('to', '/settings/filters')->name('settings.privacy.blocked-keywords');
        Route::get('privacy/featured-collections', [WebUiController::class, 'redirect'])->defaults('to', '/settings/privacy/featured')->name('settings.privacy.featured-collections');
        Route::get('security/2fa/setup', [WebUiController::class, 'redirect'])->defaults('to', '/settings/security/two-factor')->name('settings.security.2fa.setup');
        Route::get('security/2fa/edit', [WebUiController::class, 'redirect'])->defaults('to', '/settings/security/two-factor')->name('settings.security.2fa.edit');
        Route::get('security/2fa/recovery-codes', [WebUiController::class, 'redirect'])->defaults('to', '/settings/security/two-factor')->name('settings.security.2fa.recovery');
        Route::get('relationships/home', [WebUiController::class, 'redirect'])->defaults('to', '/settings/relationships');
        Route::get('account/aliases/manage', [WebUiController::class, 'redirect'])->defaults('to', '/settings/aliases');
        Route::get('account/migration/manage', [WebUiController::class, 'redirect'])->defaults('to', '/settings/migration');
        Route::get('remove/request/temporary', [WebUiController::class, 'redirect'])->defaults('to', '/settings/security')->name('settings.remove.temporary');
        Route::get('remove/request/permanent', [WebUiController::class, 'redirect'])->defaults('to', '/settings/security')->name('settings.remove.permanent');
        Route::get('parental-controls/manage/{id}/cancel-invite', [WebUiController::class, 'parentalManage'])->whereNumber('id')->name('settings.pc.cancel-invite');
        Route::get('parental-controls/manage/{id}/stop-managing', [WebUiController::class, 'parentalManage'])->whereNumber('id')->name('settings.pc.stop-managing');
        Route::get('invites', [WebUiController::class, 'redirect'])->defaults('to', '/settings')->name('settings.invites');
        Route::get('invites/create', [WebUiController::class, 'redirect'])->defaults('to', '/settings')->name('settings.invites.create');
        Route::get('import/instagram', [WebUiController::class, 'redirect'])->defaults('to', '/settings/import')->name('settings.import.ig');
        Route::get('import/mastodon', [WebUiController::class, 'redirect'])->defaults('to', '/settings/import')->name('settings.import.mastodon');

        Route::get('labs', [WebUiController::class, 'redirect'])->defaults('to', '/settings')->name('settings.labs');
    });

    Route::prefix('site')->group(function () {
        Route::redirect('/', '/');
        Route::get('about', [SiteController::class, 'about'])->name('site.about');
        Route::view('help', 'site.help')->name('site.help');
        Route::redirect('developer-api', '/site/open-source')->name('site.developers');
        Route::view('fediverse', 'site.fediverse')->name('site.fediverse');
        Route::view('open-source', 'site.opensource')->name('site.opensource');
        Route::redirect('banned-instances', '/site/about')->name('site.bannedinstances');
        Route::get('terms', [SiteController::class, 'terms'])->name('site.terms');
        Route::get('privacy', [SiteController::class, 'privacy'])->name('site.privacy');
        Route::redirect('platform', '/site/about')->name('site.platform');
        Route::view('language', 'site.language')->name('site.language');
        Route::get('contact', [ContactController::class, 'show'])->name('site.contact');
        Route::post('contact', [ContactController::class, 'store']);
        Route::prefix('kb')->group(function () {
            Route::view('getting-started', 'site.help.getting-started')->name('help.getting-started');
            Route::view('sharing-media', 'site.help.sharing-media')->name('help.sharing-media');
            Route::view('your-profile', 'site.help.your-profile')->name('help.your-profile');
            Route::view('stories', 'site.help.stories')->name('help.stories');
            Route::view('embed', 'site.help.embed')->name('help.embed');
            Route::view('hashtags', 'site.help.hashtags')->name('help.hashtags');
            Route::view('instance-actor', 'site.help.instance-actor')->name('help.instance-actor');
            Route::view('discover', 'site.help.discover')->name('help.discover');
            Route::view('direct-messages', 'site.help.dm')->name('help.dm');
            Route::view('timelines', 'site.help.timelines')->name('help.timelines');
            Route::view('what-is-the-fediverse', 'site.help.what-is-fediverse')->name('help.what-is-fediverse');
            Route::view('safety-tips', 'site.help.safety-tips')->name('help.safety-tips');

            Route::get('community-guidelines', [SiteController::class, 'communityGuidelines'])->name('help.community-guidelines');
            Route::view('controlling-visibility', 'site.help.controlling-visibility')->name('help.controlling-visibility');
            Route::view('blocking-accounts', 'site.help.blocking-accounts')->name('help.blocking-accounts');
            Route::view('report-something', 'site.help.report-something')->name('help.report-something');
            Route::redirect('data-policy', '/site/privacy')->name('help.data-policy');
            Route::redirect('labs-deprecation', '/site/help')->name('help.labs-deprecation');
            Route::view('tagging-people', 'site.help.tagging-people')->name('help.tagging-people');
            Route::view('licenses', 'site.help.licenses')->name('help.licenses');
            Route::view('instance-max-users-limit', 'site.help.instance-max-users')->name('help.instance-max-users-limit');
            Route::view('import', 'site.help.import')->name('help.import');
            Route::view('parental-controls', 'site.help.parental-controls')->name('help.parental-controls');
            Route::view('email-confirmation-issues', 'site.help.email-confirmation-issues')->name('help.email-confirmation-issues');
            Route::view('curated-onboarding', 'site.help.curated-onboarding')->name('help.curated-onboarding');
            Route::view('account-migration', 'site.help.account-migration')->name('help.account-migration');
        });
        Route::get('newsroom/{year}/{month}/{slug}', [NewsroomController::class, 'show']);
        Route::get('newsroom/archive', [NewsroomController::class, 'archive']);
        Route::get('newsroom/search', [NewsroomController::class, 'search']);
        Route::get('newsroom', [NewsroomController::class, 'index']);
        Route::get('legal-notice', [SiteController::class, 'legalNotice']);
    });

    Route::prefix('timeline')->group(function () {
        Route::redirect('/', '/');
        Route::get('public', [TimelineController::class, 'local'])->name('timeline.public');
        Route::get('network', [TimelineController::class, 'network'])->name('timeline.network');
    });

    Route::prefix('users')->group(function () {
        Route::redirect('/', '/');
        Route::get('{user}.atom', [ProfileController::class, 'showAtomFeed'])->where('user', '.*');
        Route::get('{username}/outbox', [FederationController::class, 'userOutbox']);
        Route::get('{username}/followers', [FederationController::class, 'userFollowers']);
        Route::get('{username}/following', [FederationController::class, 'userFollowing']);
        Route::get('{username}/collections/pinned', [FederationController::class, 'userPinnedCollections']);
        Route::get('{username}/collections', [FederationController::class, 'userPostCollections']);
        Route::get('{username}/featured_collections', [FederationController::class, 'userFeaturedCollections']);
        Route::get('{username}/stamps/{id}', [FederationController::class, 'userFeatureAuthorization'])->where('id', '[0-9]+');
        Route::get('{username}/announce_authorizations/{id}', [FederationController::class, 'userAnnounceAuthorization'])->where('id', '[0-9]+');
        Route::get('{username}/quote_authorizations/{id}', [FederationController::class, 'userQuoteAuthorization'])->where('id', '[0-9]+');
        Route::get('{username}/reply_authorizations/{id}/{revision}', [GatedObjectController::class, 'stamp'])->whereNumber(['id', 'revision']);
        Route::get('{username}/circles/{id}', [GatedObjectController::class, 'circle'])->where('id', '[0-9]+');
        Route::get('{username}', [ProfileController::class, 'permalinkRedirect']);
    });

    Route::prefix('e')->group(function () {
        Route::get('terms', [MobileController::class, 'terms']);
        Route::get('privacy', [MobileController::class, 'privacy']);
    });

    Route::get('auth/invite/a/{code}', [AdminInviteController::class, 'index']);
    Route::post('auth/invite/a/{code}', [AdminInviteController::class, 'register'])->middleware(['throttle:10,60', 'registration.ip', ProtectAgainstSpam::class]);
    Route::post('api/v1.1/auth/invite/admin/re', [AdminInviteController::class, 'apiRegister'])->middleware(['throttle:5,1440', 'registration.ip']);

    Route::get('groups', [GroupController::class, 'index']);
    Route::redirect('groups/home', '/groups');

    Route::prefix('groups')->group(function () {
        // Route::get('feed', [GroupController::class, 'index']);
        Route::get('topics/{slug}', [GroupController::class, 'index'])->where('slug', '[a-z0-9-]+');
        Route::get('growing', [GroupController::class, 'index']);
        Route::get('recent', [GroupController::class, 'index']);
        Route::get('{id}/invite/claim', [GroupController::class, 'groupInviteClaim']);
        Route::get('{id}/invite', [GroupController::class, 'groupInviteLanding']);
        Route::get('{id}/settings', [GroupController::class, 'groupSettings']);
        Route::get('{id}/settings/{section}', [GroupController::class, 'groupSettings']);
        Route::get('{gid}/topics/{topic}', [GroupsTopicController::class, 'showTopicFeed']);
        Route::get('{gid}/p/{sid}.json', [GroupController::class, 'getStatusObject']);
        Route::get('{gid}/c/{cid}', [GroupFederationController::class, 'comment'])->whereNumber(['gid', 'cid']);
        Route::get('{id}/outbox', [GroupFederationController::class, 'outbox'])->whereNumber('id');
        Route::get('{id}/wall', [GroupFederationController::class, 'wall'])->whereNumber('id');
        Route::get('{id}/followers', [GroupFederationController::class, 'followers'])->whereNumber('id');
        Route::get('{id}/moderators', [GroupFederationController::class, 'moderators'])->whereNumber('id');
        Route::get('{id}/featured', [GroupFederationController::class, 'featured'])->whereNumber('id');
        Route::get('{gid}/p/{sid}', [GroupController::class, 'showStatus']);
        Route::get('{id}/user/{pid}', [GroupController::class, 'showProfile']);
        Route::get('{id}/un/{pid}', [GroupController::class, 'showProfile']);
        Route::get('{id}/username/{pid}', [GroupController::class, 'showProfileByUsername']);
        Route::get('{id}/{path}', [GroupController::class, 'show']);
        Route::get('{id}.json', [GroupController::class, 'getGroupObject']);
        Route::get('feed', [GroupController::class, 'index']);
        Route::get('create', [GroupController::class, 'index']);
        Route::get('discover', [GroupController::class, 'index']);
        Route::get('search', [GroupController::class, 'index']);
        Route::get('joins', [GroupController::class, 'index']);
        Route::get('notifications', [GroupController::class, 'index']);
        Route::get('invites', [GroupController::class, 'index']);
        Route::get('yours', [GroupController::class, 'index']);
        Route::get('preferences', [GroupController::class, 'index']);
        Route::get('lookup', [GroupController::class, 'index']);
        Route::get('{id}', [GroupController::class, 'show']);
    });
    Route::get('g/{hid}', [GroupController::class, 'groupShortLinkRedirect']);

    Route::redirect('/horizon', '/admin/horizon');
    Route::redirect('/horizon/dashboard', '/admin/horizon/dashboard');
    Route::redirect('/horizon/failed', '/admin/horizon/failed');

    Route::get('stories/{username}', [StoryPageController::class, 'show']);
    Route::get('p/{id}', [StatusController::class, 'shortcodeRedirect']);
    Route::get('c/{collection}', [CollectionController::class, 'show']);
    Route::get('kits', [WebUiController::class, 'starterKits']);
    Route::get('kits/{id}', [StarterKitController::class, 'show'])->whereNumber('id');
    Route::get('kits/{id}/items/{itemId}', [StarterKitController::class, 'item'])->whereNumber(['id', 'itemId']);
    Route::get('p/{username}/{id}/c', [CommentController::class, 'showAll']);
    Route::get('p/{username}/{id}/embed', [EmbedController::class, 'post'])->whereNumber('id')->middleware('throttle:embed')->withoutMiddleware(EmbedController::SESSIONLESS);
    Route::get('p/{username}/{id}/edit', [StatusController::class, 'edit']);
    Route::get('p/{username}/{id}/replies', [StatusController::class, 'replies'])->whereNumber('id');
    Route::get('p/{username}/{id}/context', [StatusController::class, 'context'])->whereNumber('id');
    Route::get('p/{username}/{id}.json', [StatusController::class, 'showObject']);
    Route::get('p/{username}/{id}', [StatusController::class, 'show']);
    Route::get('{username}/embed', [EmbedController::class, 'profile'])->middleware('throttle:embed')->withoutMiddleware(EmbedController::SESSIONLESS);
    Route::get('@{username}@{domain}', [SiteController::class, 'remoteProfile']);
    Route::get('@{username}', [SiteController::class, 'profile']);
    Route::get('{username}', [ProfileController::class, 'show']);
});
