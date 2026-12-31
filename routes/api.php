<?php

use App\Http\Controllers\AdminInviteController;
use App\Http\Controllers\Api\AdminApiController;
use App\Http\Controllers\Api\ApiV1Controller;
use App\Http\Controllers\Api\ApiV1Dot1Controller;
use App\Http\Controllers\Api\ApiV2Controller;
use App\Http\Controllers\Api\ApiV2Dot1Controller;
use App\Http\Controllers\Api\V1\Admin\DomainBlocksController;
use App\Http\Controllers\Api\V1\Admin\RegistrationBlocksController;
use App\Http\Controllers\Api\V1\DomainBlockController;
use App\Http\Controllers\Api\V1\StarterKitsController as StarterKitsV1Controller;
use App\Http\Controllers\Api\V1\SuggestionsController;
use App\Http\Controllers\Api\V1\TagsController;
use App\Http\Controllers\Api\V1Dot2\ActivityIntentsController;
use App\Http\Controllers\Api\V1Dot2\Admin\AccountContentController as AdminAccountContentV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\AccountMessagesController as AdminAccountMessagesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\AppealsController as AdminAppealsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\AppsController as AdminAppsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\AutospamController as AdminAutospamV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\BlockedMediaController as AdminBlockedMediaV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\BrandingController as AdminBrandingV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\DeliveryController as AdminDeliveryV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\DiagnosticsController as AdminDiagnosticsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\DirectoryController as AdminDirectoryV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\DiscoverCategoriesController as AdminDiscoverCategoriesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\DiscoverController as AdminDiscoverV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\EmailChecksController as AdminEmailChecksV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\EmojiController as AdminEmojiV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\FeedFiltersController as AdminFeedFiltersV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\GroupsController as AdminGroupsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\HashtagsController as AdminHashtagsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\InvitesController as AdminInvitesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\IpDataController as AdminIpDataV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\IslandController as AdminIslandV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\LandingController as AdminLandingV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\MessagesController as AdminMessagesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\ModeratedProfilesController as AdminModeratedProfilesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\NetworksController as AdminNetworksV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\NewsroomController as AdminNewsroomV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\OnboardingController as AdminOnboardingV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\OverviewController as AdminOverviewV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\PagesController as AdminPagesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\PlacesController as AdminPlacesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\PostsController as AdminPostsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\QueuesController as AdminQueuesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\RemoteAccountsController as AdminRemoteAccountsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\ReportsController as AdminReportsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\RolesController as AdminRolesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\SearchController as AdminSearchV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\ServersController as AdminServersV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\SessionController as AdminSessionV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\SettingsController as AdminSettingsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\SignupRulesController as AdminSignupRulesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\StarterKitsController as AdminStarterKitsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\StoriesController as AdminStoriesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\TranslationModelsController as AdminTranslationModelsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Admin\UsersController as AdminUsersV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\AltTextController;
use App\Http\Controllers\Api\V1Dot2\AnnouncementsController;
use App\Http\Controllers\Api\V1Dot2\CirclesController;
use App\Http\Controllers\Api\V1Dot2\CollectionsController;
use App\Http\Controllers\Api\V1Dot2\ComposeHashtagsController;
use App\Http\Controllers\Api\V1Dot2\CountsController;
use App\Http\Controllers\Api\V1Dot2\DirectChatController as DirectChatV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\DirectMessagesController as DirectMessagesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\DiscoverController as DiscoverV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\EmojiPreferencesController;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupAdminController as GroupAdminV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupCommentsController as GroupCommentsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupDiscoverController as GroupDiscoverV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupInvitesController as GroupInvitesV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupMembersController as GroupMembersV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupNotificationsController as GroupNotificationsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupPollsController as GroupPollsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupPostsController as GroupPostsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupReportsController as GroupReportsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Groups\GroupsController as GroupsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\KlipyController;
use App\Http\Controllers\Api\V1Dot2\LinkedAccountsController;
use App\Http\Controllers\Api\V1Dot2\MediaCameraController;
use App\Http\Controllers\Api\V1Dot2\MixedStatusesController;
use App\Http\Controllers\Api\V1Dot2\NewsroomController as NewsroomPublicController;
use App\Http\Controllers\Api\V1Dot2\PlaceController as PlaceApiController;
use App\Http\Controllers\Api\V1Dot2\PortfolioController as PortfolioApiController;
use App\Http\Controllers\Api\V1Dot2\ProfileController as ProfilePageController;
use App\Http\Controllers\Api\V1Dot2\ProtectedCommentsController;
use App\Http\Controllers\Api\V1Dot2\PublicContentController;
use App\Http\Controllers\Api\V1Dot2\SearchController as SearchV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\Settings\AccessibilityController as SettingsAccessibilityController;
use App\Http\Controllers\Api\V1Dot2\Settings\AccountController as SettingsAccountController;
use App\Http\Controllers\Api\V1Dot2\Settings\AliasesController as SettingsAliasesController;
use App\Http\Controllers\Api\V1Dot2\Settings\EmailController as SettingsEmailController;
use App\Http\Controllers\Api\V1Dot2\Settings\ExportController as SettingsExportController;
use App\Http\Controllers\Api\V1Dot2\Settings\LinksController as SettingsLinksController;
use App\Http\Controllers\Api\V1Dot2\Settings\MediaController as SettingsMediaController;
use App\Http\Controllers\Api\V1Dot2\Settings\MigrationController as SettingsMigrationController;
use App\Http\Controllers\Api\V1Dot2\Settings\NotificationsController as SettingsNotificationsController;
use App\Http\Controllers\Api\V1Dot2\Settings\ParentalControlsController as SettingsParentalControlsController;
use App\Http\Controllers\Api\V1Dot2\Settings\PasswordController as SettingsPasswordController;
use App\Http\Controllers\Api\V1Dot2\Settings\PortfolioController as SettingsPortfolioController;
use App\Http\Controllers\Api\V1Dot2\Settings\PrivacyController as SettingsPrivacyController;
use App\Http\Controllers\Api\V1Dot2\Settings\SecurityController as SettingsSecurityController;
use App\Http\Controllers\Api\V1Dot2\SitePagesController;
use App\Http\Controllers\Api\V1Dot2\StarterKitsController as StarterKitsV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\StatusArchivesController;
use App\Http\Controllers\Api\V1Dot2\StatusCommentsController;
use App\Http\Controllers\Api\V1Dot2\StatusesController;
use App\Http\Controllers\Api\V1Dot2\StatusLikesController;
use App\Http\Controllers\Api\V1Dot2\StatusQuotesController;
use App\Http\Controllers\Api\V1Dot2\StatusSharesController;
use App\Http\Controllers\Api\V1Dot2\TranslationController;
use App\Http\Controllers\Api\V1Dot2\TrendingController as TrendingV1Dot2Controller;
use App\Http\Controllers\Api\V1Dot2\WebUiBuildController;
use App\Http\Controllers\Api\V1Dot2\YearReviewsController;
use App\Http\Controllers\Api\V2Dot1\SearchController as SearchV2Dot1Controller;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\AppRegisterController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\ComposeController;
use App\Http\Controllers\CustomFilterController;
use App\Http\Controllers\DirectConversationController;
use App\Http\Controllers\DirectMessageController;
use App\Http\Controllers\DiscoverController;
use App\Http\Controllers\EmbedController;
use App\Http\Controllers\FederationController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\Groups\CreateGroupsController;
use App\Http\Controllers\Groups\GroupsAdminController;
use App\Http\Controllers\Groups\GroupsApiController;
use App\Http\Controllers\Groups\GroupsCommentController;
use App\Http\Controllers\Groups\GroupsDiscoverController;
use App\Http\Controllers\Groups\GroupsFeedController;
use App\Http\Controllers\Groups\GroupsMemberController;
use App\Http\Controllers\Groups\GroupsMetaController;
use App\Http\Controllers\Groups\GroupsNotificationsController;
use App\Http\Controllers\Groups\GroupsPostController;
use App\Http\Controllers\Groups\GroupsSearchController;
use App\Http\Controllers\Groups\GroupsTopicController;
use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\InstanceActorController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PixelfedDirectoryController;
use App\Http\Controllers\StatusEditController;
use App\Http\Controllers\Stories\StoryApiV1Controller;
use App\Http\Controllers\Stories\StoryPollController;
use App\Http\Controllers\StoryController;
use App\Http\Controllers\UserAppSettingsController;
use App\Http\Middleware\QuotesApi;
use App\Services\BrandImageService;
use App\Services\Klipy\KlipyService;

$middleware = ['auth:sanctum,api'];

Route::post('/f/inbox', [FederationController::class, 'sharedInbox']);
Route::post('groups/{id}/inbox', [FederationController::class, 'groupInbox'])->whereNumber('id');
Route::post('/users/{username}/inbox', [FederationController::class, 'userInbox']);
Route::get('/users/{username}/followers_synchronization', [FederationController::class, 'userFollowersSynchronization']);
Route::get('/f/block_sync', [FederationController::class, 'blockSynchronization']);
Route::get('i/actor', [InstanceActorController::class, 'profile']);
Route::post('i/actor/inbox', [InstanceActorController::class, 'inbox']);
Route::get('i/actor/outbox', [InstanceActorController::class, 'outbox']);
Route::get('/stories/{username}/{id}', [StoryController::class, 'getActivityObject']);

Route::get('.well-known/webfinger', [FederationController::class, 'webfinger'])->name('well-known.webfinger');
Route::get('.well-known/nodeinfo', [FederationController::class, 'nodeinfoWellKnown'])->name('well-known.nodeinfo');
Route::get('.well-known/host-meta', [FederationController::class, 'hostMeta'])->name('well-known.hostMeta');
Route::redirect('.well-known/change-password', '/settings/password');
Route::get('api/nodeinfo/2.0.json', [FederationController::class, 'nodeinfo']);
Route::get('api/oembed', [EmbedController::class, 'oembed'])->middleware('throttle:embed');
Route::get('api/service/health-check', [HealthCheckController::class, 'get']);
Route::post('api/auth/app-code-verify', [AppRegisterController::class, 'verifyCode'])->middleware('throttle:app-code-verify');
Route::post('api/auth/onboarding', [AppRegisterController::class, 'onboarding'])->middleware(['throttle:app-code-verify', 'registration.ip']);
Route::get('storage/m/_v2/{pid}/{mhash}/{uhash}/{f}', [MediaController::class, 'fallbackRedirect']);

Route::prefix('api/v0/groups')->middleware($middleware)->group(function () {
    Route::get('config', [GroupsApiController::class, 'getConfig']);
    Route::post('permission/create', [CreateGroupsController::class, 'checkCreatePermission']);
    Route::post('create', [CreateGroupsController::class, 'storeGroup']);

    Route::post('search/invite/friends/send', [GroupsSearchController::class, 'inviteFriendsToGroup']);
    Route::post('search/invite/friends', [GroupsSearchController::class, 'searchFriendsToInvite']);
    Route::post('search/global', [GroupsSearchController::class, 'searchGlobalResults']);
    Route::post('search/lac', [GroupsSearchController::class, 'searchLocalAutocomplete']);
    Route::post('search/addrec', [GroupsSearchController::class, 'searchAddRecent']);
    Route::get('search/getrec', [GroupsSearchController::class, 'searchGetRecent']);
    Route::get('comments', [GroupsCommentController::class, 'getComments']);
    Route::post('comment', [GroupsCommentController::class, 'storeComment']);
    Route::post('comment/photo', [GroupsCommentController::class, 'storeCommentPhoto']);
    Route::post('comment/delete', [GroupsCommentController::class, 'deleteComment']);
    Route::get('discover/popular', [GroupsDiscoverController::class, 'getDiscoverPopular']);
    Route::get('discover/new', [GroupsDiscoverController::class, 'getDiscoverNew']);
    Route::post('delete', [GroupsMetaController::class, 'deleteGroup']);
    Route::post('status/new', [GroupsPostController::class, 'storePost']);
    Route::post('status/delete', [GroupsPostController::class, 'deletePost']);
    Route::post('status/like', [GroupsPostController::class, 'likePost']);
    Route::post('status/unlike', [GroupsPostController::class, 'unlikePost']);
    Route::get('topics/list', [GroupsTopicController::class, 'groupTopics']);
    Route::get('topics/tag', [GroupsTopicController::class, 'groupTopicTag']);
    Route::get('accounts/{gid}/{pid}', [GroupsApiController::class, 'getGroupAccount']);
    Route::get('categories/list', [GroupsApiController::class, 'getGroupCategories']);
    Route::get('category/list', [GroupsApiController::class, 'getGroupsByCategory']);
    Route::get('self/recommended/list', [GroupsApiController::class, 'getRecommendedGroups']);
    Route::get('self/list', [GroupsApiController::class, 'getSelfGroups']);
    Route::get('media/list', [GroupsPostController::class, 'getGroupMedia']);
    Route::get('members/list', [GroupsMemberController::class, 'getGroupMembers']);
    Route::get('members/requests', [GroupsMemberController::class, 'getGroupMemberJoinRequests']);
    Route::post('members/request', [GroupsMemberController::class, 'handleGroupMemberJoinRequest']);
    Route::get('members/get', [GroupsMemberController::class, 'getGroupMember']);
    Route::get('member/intersect/common', [GroupsMemberController::class, 'getGroupMemberCommonIntersections']);
    Route::post('comment/like', [GroupsCommentController::class, 'likePost']);
    Route::post('comment/unlike', [GroupsCommentController::class, 'unlikePost']);
    Route::get('self/feed', [GroupsFeedController::class, 'getSelfFeed']);
    Route::get('self/notifications', [GroupsNotificationsController::class, 'selfGlobalNotifications']);
    Route::get('{id}/user/{pid}/feed', [GroupsFeedController::class, 'getGroupProfileFeed']);
    Route::get('{id}/feed', [GroupsFeedController::class, 'getGroupFeed']);
    Route::get('{id}/atabs', [GroupsAdminController::class, 'getAdminTabs']);
    Route::get('{id}/admin/interactions', [GroupsAdminController::class, 'getInteractionLogs']);
    Route::get('{id}/admin/blocks', [GroupsAdminController::class, 'getBlocks']);
    Route::post('{id}/admin/blocks/add', [GroupsAdminController::class, 'addBlock']);
    Route::post('{id}/admin/blocks/undo', [GroupsAdminController::class, 'undoBlock']);
    Route::post('{id}/admin/blocks/export', [GroupsAdminController::class, 'exportBlocks']);
    Route::get('{id}/reports/list', [GroupsAdminController::class, 'getReportList']);

    Route::get('{id}/members/interaction-limits', [GroupController::class, 'getMemberInteractionLimits']);
    Route::post('{id}/invite/check', [GroupController::class, 'groupMemberInviteCheck']);
    Route::post('{id}/invite/accept', [GroupController::class, 'groupMemberInviteAccept']);
    Route::post('{id}/invite/decline', [GroupController::class, 'groupMemberInviteDecline']);
    Route::post('{id}/members/interaction-limits', [GroupController::class, 'updateMemberInteractionLimits']);
    Route::post('{id}/report/action', [GroupController::class, 'reportAction']);
    Route::post('{id}/report/create', [GroupController::class, 'reportCreate']);
    Route::post('{id}/admin/mbs', [GroupController::class, 'metaBlockSearch']);
    Route::post('{id}/join', [GroupController::class, 'joinGroup']);
    Route::post('{id}/cjr', [GroupController::class, 'cancelJoinRequest']);
    Route::post('{id}/leave', [GroupController::class, 'groupLeave']);
    Route::post('{id}/settings', [GroupController::class, 'updateGroup']);
    Route::get('{id}/likes/{sid}', [GroupController::class, 'showStatusLikes']);
    Route::get('{id}', [GroupController::class, 'getGroup']);
});

Route::prefix('api')->group(function () use ($middleware) {

    Route::prefix('v1')->group(function () use ($middleware) {
        Route::post('apps', [ApiV1Controller::class, 'apps']);
        Route::get('apps/verify_credentials', [ApiV1Controller::class, 'getApp'])->middleware($middleware);
        Route::get('instance', [ApiV1Controller::class, 'instance']);
        Route::get('instance/peers', [ApiV1Controller::class, 'instancePeers']);
        Route::get('bookmarks', [ApiV1Controller::class, 'bookmarks'])->middleware($middleware);

        Route::get('accounts/verify_credentials', [ApiV1Controller::class, 'verifyCredentials'])->middleware($middleware);
        Route::match(['post', 'patch'], 'accounts/update_credentials', [ApiV1Controller::class, 'accountUpdateCredentials'])->middleware($middleware);
        Route::get('accounts/relationships', [ApiV1Controller::class, 'accountRelationshipsById'])->middleware($middleware);
        Route::get('accounts/lookup', [ApiV1Controller::class, 'accountLookupById'])->middleware('throttle:account-lookup');
        Route::get('accounts/search', [ApiV1Controller::class, 'accountSearch'])->middleware($middleware);
        Route::get('accounts/{id}/statuses', [ApiV1Controller::class, 'accountStatusesById'])->middleware($middleware);
        Route::get('accounts/{id}/collections', [StarterKitsV1Controller::class, 'accountIndex'])->whereNumber('id');
        Route::get('accounts/{id}/in_collections', [StarterKitsV1Controller::class, 'inCollections'])->middleware($middleware)->whereNumber('id');
        Route::post('collections', [StarterKitsV1Controller::class, 'store'])->middleware($middleware);
        Route::get('collections/{id}', [StarterKitsV1Controller::class, 'show'])->whereNumber('id');
        Route::match(['put', 'patch'], 'collections/{id}', [StarterKitsV1Controller::class, 'update'])->middleware($middleware)->whereNumber('id');
        Route::delete('collections/{id}', [StarterKitsV1Controller::class, 'destroy'])->middleware($middleware)->whereNumber('id');
        Route::post('collections/{id}/items', [StarterKitsV1Controller::class, 'addItem'])->middleware($middleware)->whereNumber('id');
        Route::delete('collections/{id}/items/{itemId}', [StarterKitsV1Controller::class, 'removeItem'])->middleware($middleware)->whereNumber(['id', 'itemId']);
        Route::post('collections/{id}/items/{itemId}/revoke', [StarterKitsV1Controller::class, 'revokeItem'])->middleware($middleware)->whereNumber(['id', 'itemId']);
        Route::get('accounts/{id}/following', [ApiV1Controller::class, 'accountFollowingById'])->middleware($middleware);
        Route::get('accounts/{id}/followers', [ApiV1Controller::class, 'accountFollowersById'])->middleware($middleware);
        Route::post('accounts/{id}/follow', [ApiV1Controller::class, 'accountFollowById'])->middleware($middleware);
        Route::post('accounts/{id}/unfollow', [ApiV1Controller::class, 'accountUnfollowById'])->middleware($middleware);
        Route::post('accounts/{id}/block', [ApiV1Controller::class, 'accountBlockById'])->middleware($middleware);
        Route::post('accounts/{id}/unblock', [ApiV1Controller::class, 'accountUnblockById'])->middleware($middleware);
        Route::post('accounts/{id}/remove_from_followers', [ApiV1Controller::class, 'accountRemoveFollowById'])->middleware($middleware);
        Route::post('accounts/{id}/pin', [ApiV1Controller::class, 'accountEndorsements'])->middleware($middleware);
        Route::post('accounts/{id}/unpin', [ApiV1Controller::class, 'accountEndorsements'])->middleware($middleware);
        Route::post('accounts/{id}/mute', [ApiV1Controller::class, 'accountMuteById'])->middleware($middleware);
        Route::post('accounts/{id}/unmute', [ApiV1Controller::class, 'accountUnmuteById'])->middleware($middleware);
        Route::get('accounts/{id}/lists', [ApiV1Controller::class, 'accountListsById'])->middleware($middleware);
        Route::get('lists/{id}/accounts', [ApiV1Controller::class, 'accountListsById'])->middleware($middleware);
        Route::get('accounts/{id}', [ApiV1Controller::class, 'accountById'])->middleware($middleware);

        Route::post('avatar/update', [ApiController::class, 'avatarUpdate'])->middleware($middleware);
        Route::get('blocks', [ApiV1Controller::class, 'accountBlocks'])->middleware($middleware);
        Route::get('conversations', [ApiV1Controller::class, 'conversations'])->middleware($middleware);
        Route::delete('conversations/{id}', [ApiV1Controller::class, 'conversationDelete'])->middleware($middleware);
        Route::post('conversations/{id}/read', [ApiV1Controller::class, 'conversationRead'])->middleware($middleware);
        Route::get('custom_emojis', [ApiV1Controller::class, 'customEmojis']);
        Route::get('domain_blocks', [DomainBlockController::class, 'index'])->middleware($middleware);
        Route::post('domain_blocks', [DomainBlockController::class, 'store'])->middleware($middleware);
        Route::delete('domain_blocks', [DomainBlockController::class, 'delete'])->middleware($middleware);
        Route::get('endorsements', [ApiV1Controller::class, 'accountEndorsements'])->middleware($middleware);
        Route::get('favourites', [ApiV1Controller::class, 'accountFavourites'])->middleware($middleware);
        Route::get('filters', [ApiV1Controller::class, 'accountFilters'])->middleware($middleware);
        Route::get('follow_requests', [ApiV1Controller::class, 'accountFollowRequests'])->middleware($middleware);
        Route::post('follow_requests/{id}/authorize', [ApiV1Controller::class, 'accountFollowRequestAccept'])->middleware($middleware);
        Route::post('follow_requests/{id}/reject', [ApiV1Controller::class, 'accountFollowRequestReject'])->middleware($middleware);
        Route::get('lists', [ApiV1Controller::class, 'accountLists'])->middleware($middleware);
        Route::post('media', [ApiV1Controller::class, 'mediaUpload'])->middleware($middleware);
        Route::get('media/{id}', [ApiV1Controller::class, 'mediaGet'])->middleware($middleware);
        Route::put('media/{id}', [ApiV1Controller::class, 'mediaUpdate'])->middleware($middleware);
        Route::get('mutes', [ApiV1Controller::class, 'accountMutes'])->middleware($middleware);
        Route::get('notifications', [ApiV1Controller::class, 'accountNotifications'])->middleware($middleware);
        Route::get('notifications/unread_count', [CountsController::class, 'notifications'])->middleware($middleware);
        Route::get('suggestions', [ApiV1Controller::class, 'accountSuggestions'])->middleware($middleware);
        Route::delete('suggestions/{id}', [SuggestionsController::class, 'destroy'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');

        Route::post('statuses/{id}/favourite', [ApiV1Controller::class, 'statusFavouriteById'])->middleware($middleware);
        Route::post('statuses/{id}/unfavourite', [ApiV1Controller::class, 'statusUnfavouriteById'])->middleware($middleware);
        Route::get('statuses/{id}/context', [ApiV1Controller::class, 'statusContext'])->middleware($middleware);
        Route::get('statuses/{id}/card', [ApiV1Controller::class, 'statusCard'])->middleware($middleware);
        Route::get('statuses/{id}/reblogged_by', [ApiV1Controller::class, 'statusRebloggedBy'])->middleware($middleware);
        Route::get('statuses/{id}/favourited_by', [ApiV1Controller::class, 'statusFavouritedBy'])->middleware($middleware);
        Route::post('statuses/{id}/reblog', [ApiV1Controller::class, 'statusShare'])->middleware($middleware);
        Route::post('statuses/{id}/unreblog', [ApiV1Controller::class, 'statusUnshare'])->middleware($middleware);
        Route::post('statuses/{id}/bookmark', [ApiV1Controller::class, 'bookmarkStatus'])->middleware($middleware);
        Route::post('statuses/{id}/unbookmark', [ApiV1Controller::class, 'unbookmarkStatus'])->middleware($middleware);
        Route::post('statuses/{id}/pin', [ApiV1Controller::class, 'statusPin'])->middleware($middleware);
        Route::post('statuses/{id}/unpin', [ApiV1Controller::class, 'statusUnpin'])->middleware($middleware);
        Route::delete('statuses/{id}', [ApiV1Controller::class, 'statusDelete'])->middleware($middleware);
        Route::get('statuses/{id}', [ApiV1Controller::class, 'statusById'])->middleware($middleware);
        Route::post('statuses', [ApiV1Controller::class, 'statusCreate'])->middleware($middleware);

        Route::get('timelines/home', [ApiV1Controller::class, 'timelineHome'])->middleware($middleware);
        Route::get('timelines/public', [ApiV1Controller::class, 'timelinePublic'])->middleware($middleware);
        Route::get('timelines/tag/{hashtag}', [ApiV1Controller::class, 'timelineHashtag'])->middleware($middleware);
        Route::get('discover/posts', [ApiV1Controller::class, 'discoverPosts'])->middleware($middleware);

        Route::get('preferences', [ApiV1Controller::class, 'getPreferences'])->middleware($middleware);
        Route::get('trends', [ApiV1Controller::class, 'getTrends'])->middleware($middleware);
        Route::get('announcements', [ApiV1Controller::class, 'getAnnouncements'])->middleware($middleware);
        Route::post('announcements/{id}/dismiss', [ApiV1Controller::class, 'dismissAnnouncement'])->middleware($middleware)->whereNumber('id');
        Route::get('markers', [ApiV1Controller::class, 'getMarkers'])->middleware($middleware);
        Route::post('markers', [ApiV1Controller::class, 'setMarkers'])->middleware($middleware);

        Route::get('followed_tags', [TagsController::class, 'getFollowedTags'])->middleware($middleware);
        Route::post('tags/{id}/follow', [TagsController::class, 'followHashtag'])->middleware($middleware);
        Route::post('tags/{id}/unfollow', [TagsController::class, 'unfollowHashtag'])->middleware($middleware);
        Route::get('tags/{id}/related', [TagsController::class, 'relatedTags'])->middleware($middleware);
        Route::get('tags/{id}', [TagsController::class, 'getHashtag'])->middleware($middleware);

        Route::get('statuses/{id}/history', [StatusEditController::class, 'history'])->middleware($middleware);
        Route::put('statuses/{id}/interaction_policy', [StatusEditController::class, 'interactionPolicy'])->middleware($middleware);
        Route::put('statuses/{id}', [StatusEditController::class, 'store'])->middleware($middleware);

        Route::prefix('admin')->group(function () use ($middleware) {
            Route::get('domain_blocks', [DomainBlocksController::class, 'index'])->middleware($middleware);
            Route::post('domain_blocks', [DomainBlocksController::class, 'create'])->middleware($middleware);
            Route::get('domain_blocks/{id}', [DomainBlocksController::class, 'show'])->middleware($middleware);
            Route::put('domain_blocks/{id}', [DomainBlocksController::class, 'update'])->middleware($middleware);
            Route::delete('domain_blocks/{id}', [DomainBlocksController::class, 'delete'])->middleware($middleware);

            Route::get('registration_blocks', [RegistrationBlocksController::class, 'index'])->middleware($middleware);
            Route::post('registration_blocks', [RegistrationBlocksController::class, 'create'])->middleware($middleware);
            Route::post('registration_blocks/test', [RegistrationBlocksController::class, 'test'])->middleware($middleware);
            Route::get('registration_blocks/export', [RegistrationBlocksController::class, 'export'])->middleware($middleware);
            Route::post('registration_blocks/import', [RegistrationBlocksController::class, 'import'])->middleware($middleware);
            Route::get('registration_blocks/{id}', [RegistrationBlocksController::class, 'show'])->middleware($middleware)->whereNumber('id');
            Route::put('registration_blocks/{id}', [RegistrationBlocksController::class, 'update'])->middleware($middleware)->whereNumber('id');
            Route::delete('registration_blocks/{id}', [RegistrationBlocksController::class, 'delete'])->middleware($middleware)->whereNumber('id');
        })->middleware($middleware);
    });

    Route::prefix('v2')->group(function () use ($middleware) {
        Route::get('search', [ApiV2Controller::class, 'search'])->middleware($middleware);
        Route::post('media', [ApiV2Controller::class, 'mediaUploadV2'])->middleware($middleware);
        Route::get('streaming/config', [ApiV2Controller::class, 'getWebsocketConfig']);
        Route::get('instance', [ApiV2Controller::class, 'instance']);

        Route::get('filters', [CustomFilterController::class, 'index'])->middleware($middleware);
        Route::get('filters/{id}', [CustomFilterController::class, 'show'])->middleware($middleware);
        Route::post('filters', [CustomFilterController::class, 'store'])->middleware($middleware);
        Route::put('filters/{id}', [CustomFilterController::class, 'update'])->middleware($middleware);
        Route::delete('filters/{id}', [CustomFilterController::class, 'delete'])->middleware($middleware);
    });

    Route::prefix('v1.1')->group(function () use ($middleware) {
        Route::post('report', [ApiV1Dot1Controller::class, 'report'])->middleware($middleware);

        Route::prefix('accounts')->group(function () use ($middleware) {
            Route::get('timelines/home', [ApiV1Controller::class, 'timelineHome'])->middleware($middleware);
            Route::delete('avatar', [ApiV1Dot1Controller::class, 'deleteAvatar'])->middleware($middleware);
            Route::get('{id}/posts', [ApiV1Dot1Controller::class, 'accountPosts'])->middleware($middleware);
            Route::post('change-password', [ApiV1Dot1Controller::class, 'accountChangePassword'])->middleware($middleware);
            Route::get('login-activity', [ApiV1Dot1Controller::class, 'accountLoginActivity'])->middleware($middleware);
            Route::get('two-factor', [ApiV1Dot1Controller::class, 'accountTwoFactor'])->middleware($middleware);
            Route::get('emails-from-pixelfed', [ApiV1Dot1Controller::class, 'accountEmailsFromPixelfed'])->middleware($middleware);
            Route::get('apps-and-applications', [ApiV1Dot1Controller::class, 'accountApps'])->middleware($middleware);
            Route::post('apps-and-applications/{id}/revoke', [ApiV1Dot1Controller::class, 'accountAppRevoke'])->middleware(array_merge($middleware, ['throttle:20,10']));
            Route::get('mutuals/{id}', [ApiV1Dot1Controller::class, 'getMutualAccounts'])->middleware($middleware);
            Route::get('username/{username}', [ApiV1Dot1Controller::class, 'accountUsernameToId'])->middleware($middleware);
        });

        Route::prefix('collections')->group(function () use ($middleware) {
            Route::get('accounts/{id}', [CollectionController::class, 'getUserCollections'])->middleware($middleware);
            Route::get('items/{id}', [CollectionController::class, 'getItems'])->middleware($middleware);
            Route::get('view/{id}', [CollectionController::class, 'getCollection'])->middleware($middleware);
            Route::post('add', [CollectionController::class, 'storeId'])->middleware($middleware);
            Route::post('update/{id}', [CollectionController::class, 'store'])->middleware($middleware);
            Route::delete('delete/{id}', [CollectionController::class, 'delete'])->middleware($middleware);
            Route::post('remove', [CollectionController::class, 'deleteId'])->middleware($middleware);
            Route::get('self', [CollectionController::class, 'getSelfCollections'])->middleware($middleware);
        });

        Route::prefix('direct')->group(function () use ($middleware) {
            Route::get('thread', [DirectMessageController::class, 'thread'])->middleware($middleware);
            Route::post('thread/send', [DirectMessageController::class, 'create'])->middleware($middleware);
            Route::delete('thread/message', [DirectMessageController::class, 'delete'])->middleware($middleware);
            Route::post('thread/mute', [DirectMessageController::class, 'mute'])->middleware($middleware);
            Route::post('thread/unmute', [DirectMessageController::class, 'unmute'])->middleware($middleware);
            Route::post('thread/media', [DirectMessageController::class, 'mediaUpload'])->middleware($middleware);
            Route::post('thread/read', [DirectMessageController::class, 'read'])->middleware($middleware);
            Route::post('lookup', [DirectMessageController::class, 'composeLookup'])->middleware($middleware);
            Route::get('compose/mutuals', [DirectMessageController::class, 'composeMutuals'])->middleware($middleware);

            Route::get('unread_count', [DirectConversationController::class, 'unreadCount'])->middleware($middleware);
            Route::get('conversations', [DirectConversationController::class, 'index'])->middleware($middleware);
            Route::post('conversations', [DirectConversationController::class, 'store'])->middleware($middleware);
            Route::get('conversations/{id}', [DirectConversationController::class, 'show'])->middleware($middleware);
            Route::get('conversations/{id}/messages', [DirectConversationController::class, 'messages'])->middleware($middleware);
            Route::post('conversations/{id}/messages', [DirectConversationController::class, 'send'])->middleware($middleware);
            Route::delete('conversations/{id}/messages/{messageId}', [DirectConversationController::class, 'deleteMessage'])->middleware($middleware);
            Route::post('conversations/{id}/read', [DirectConversationController::class, 'read'])->middleware($middleware);
            Route::post('conversations/{id}/accept', [DirectConversationController::class, 'accept'])->middleware($middleware);
            Route::post('conversations/{id}/mute', [DirectConversationController::class, 'mute'])->middleware($middleware);
            Route::post('conversations/{id}/unmute', [DirectConversationController::class, 'unmute'])->middleware($middleware);
            Route::post('conversations/{id}/hide', [DirectConversationController::class, 'hide'])->middleware($middleware);
            Route::post('conversations/{id}/unhide', [DirectConversationController::class, 'unhide'])->middleware($middleware);
            Route::post('conversations/{id}/leave', [DirectConversationController::class, 'leave'])->middleware($middleware);
        });

        Route::prefix('archive')->group(function () use ($middleware) {
            Route::post('add/{id}', [ApiV1Dot1Controller::class, 'archive'])->middleware($middleware);
            Route::post('remove/{id}', [ApiV1Dot1Controller::class, 'unarchive'])->middleware($middleware);
            Route::get('list', [ApiV1Dot1Controller::class, 'archivedPosts'])->middleware($middleware);
        });

        Route::prefix('places')->group(function () use ($middleware) {
            Route::get('posts/{id}/{slug}', [ApiV1Dot1Controller::class, 'placesById'])->middleware($middleware);
        });

        Route::prefix('stories')->group(function () use ($middleware) {
            Route::get('carousel', [StoryApiV1Controller::class, 'carousel'])->middleware($middleware);
            Route::post('add', [StoryApiV1Controller::class, 'add'])->middleware($middleware);
            Route::post('publish', [StoryApiV1Controller::class, 'publish'])->middleware($middleware);
            Route::post('seen', [StoryApiV1Controller::class, 'viewed'])->middleware($middleware);
            Route::post('self-expire/{id}', [StoryApiV1Controller::class, 'delete'])->middleware($middleware);
            Route::post('comment', [StoryApiV1Controller::class, 'comment'])->middleware($middleware);
        });

        Route::prefix('compose')->group(function () use ($middleware) {
            Route::get('search/location', [ComposeController::class, 'searchLocation'])->middleware($middleware);
            Route::get('settings', [ComposeController::class, 'composeSettings'])->middleware($middleware);
        });

        Route::prefix('discover')->group(function () use ($middleware) {
            Route::get('accounts/popular', [ApiV1Controller::class, 'discoverAccountsPopular'])->middleware($middleware);
            Route::get('posts/trending', [DiscoverController::class, 'trendingApi'])->middleware($middleware);
            Route::get('posts/hashtags', [DiscoverController::class, 'trendingHashtags'])->middleware($middleware);
            Route::get('posts/network/trending', [DiscoverController::class, 'discoverNetworkTrending'])->middleware($middleware);
        });

        Route::prefix('directory')->group(function () {
            Route::get('listing', [PixelfedDirectoryController::class, 'get']);
        });

        Route::prefix('auth')->group(function () {
            Route::get('iarpfc', [ApiV1Dot1Controller::class, 'inAppRegistrationPreFlightCheck']);
            Route::post('iar', [ApiV1Dot1Controller::class, 'inAppRegistration'])->middleware('registration.ip');
            Route::post('iarc', [ApiV1Dot1Controller::class, 'inAppRegistrationConfirm'])->middleware(['throttle:app-registration-confirm', 'registration.ip']);
            Route::get('iarer', [ApiV1Dot1Controller::class, 'inAppRegistrationEmailRedirect']);

            Route::post('invite/admin/verify', [AdminInviteController::class, 'apiVerifyCheck'])->middleware('throttle:20,120');
            Route::post('invite/admin/uc', [AdminInviteController::class, 'apiUsernameCheck'])->middleware('throttle:20,120');
            Route::post('invite/admin/ec', [AdminInviteController::class, 'apiEmailCheck'])->middleware('throttle:10,1440');
        });

        Route::prefix('push')->group(function () use ($middleware) {
            Route::get('state', [ApiV1Dot1Controller::class, 'getPushState'])->middleware($middleware);
            Route::post('compare', [ApiV1Dot1Controller::class, 'comparePush'])->middleware($middleware);
            Route::post('update', [ApiV1Dot1Controller::class, 'updatePush'])->middleware($middleware);
            Route::post('disable', [ApiV1Dot1Controller::class, 'disablePush'])->middleware($middleware);
        });

        Route::post('status/create', [ApiV1Dot1Controller::class, 'statusCreate'])->middleware($middleware);
        Route::get('nag/state', [ApiV1Dot1Controller::class, 'nagState']);
    });

    Route::prefix('v1.2')->group(function () use ($middleware) {
        Route::prefix('auth/accounts')->middleware($middleware)->group(function () {
            Route::get('/', [LinkedAccountsController::class, 'index']);
            Route::post('switch', [LinkedAccountsController::class, 'switch'])->middleware('throttle:30,1');
            Route::post('remove', [LinkedAccountsController::class, 'remove'])->middleware('throttle:30,1');
        });

        Route::get('counts', [CountsController::class, 'index'])->middleware($middleware);
        Route::post('notifications/read', [CountsController::class, 'read'])->middleware($middleware);
        Route::get('search', [SearchV1Dot2Controller::class, 'index'])->middleware($middleware);
        Route::get('activity-intents/resolve', [ActivityIntentsController::class, 'resolve'])->middleware($middleware)->middleware('throttle:60,1');
        Route::get('compose/recent-hashtags', [ComposeHashtagsController::class, 'recent'])->middleware($middleware);
        Route::get('emoji/preferences', [EmojiPreferencesController::class, 'show'])->middleware($middleware);
        Route::patch('emoji/preferences', [EmojiPreferencesController::class, 'update'])->middleware($middleware)->middleware('throttle:60,1');
        Route::prefix('translation')->middleware($middleware)->group(function () {
            Route::get('/', [TranslationController::class, 'show']);
            Route::put('/', [TranslationController::class, 'update'])->middleware('throttle:60,1');
            Route::get('catalog', [TranslationController::class, 'catalog'])->middleware('throttle:60,1');
            Route::get('files/{hash}', [TranslationController::class, 'file'])->where('hash', '[a-f0-9]{64}')->middleware('throttle:240,1');
        });

        Route::prefix('discover')->group(function () use ($middleware) {
            Route::get('accounts/popular', [ApiV1Controller::class, 'discoverAccountsPopularV2'])->middleware($middleware);
            Route::get('posts/trending/text', [TrendingV1Dot2Controller::class, 'text'])->middleware($middleware);
        });

        Route::prefix('klipy')->middleware($middleware)->group(function () {
            Route::get('{type}/trending', [KlipyController::class, 'trending'])->whereIn('type', KlipyService::TYPES)->middleware('throttle:klipy');
            Route::get('{type}/search', [KlipyController::class, 'search'])->whereIn('type', KlipyService::TYPES)->middleware('throttle:klipy');
            Route::post('media', [KlipyController::class, 'store'])->middleware('throttle:60,1');
        });

        Route::prefix('media')->middleware($middleware)->group(function () {
            Route::get('camera', [MediaCameraController::class, 'index']);
            Route::put('camera', [MediaCameraController::class, 'visibility'])->middleware('throttle:120,10');
            Route::post('camera/read', [MediaCameraController::class, 'read'])->middleware('throttle:120,10');
            Route::put('{id}/camera', [MediaCameraController::class, 'update'])->whereNumber('id')->middleware('throttle:120,10');
        });

        Route::prefix('places')->group(function () use ($middleware) {
            Route::get('countries', [PlaceApiController::class, 'countries'])->middleware($middleware);
            Route::get('countries/{code}/regions', [PlaceApiController::class, 'regions'])->middleware($middleware);
            Route::post('/', [PlaceApiController::class, 'store'])->middleware(array_merge($middleware, ['throttle:20,60']));
            Route::get('{id}', [PlaceApiController::class, 'show'])->whereNumber('id')->middleware($middleware);
            Route::get('{id}/statuses', [PlaceApiController::class, 'statuses'])->whereNumber('id')->middleware($middleware);
            Route::post('{id}/suggestions', [PlaceApiController::class, 'suggest'])->whereNumber('id')->middleware(array_merge($middleware, ['throttle:20,60']));
        });

        Route::prefix('stories')->group(function () use ($middleware) {
            Route::get('viewers', [StoryApiV1Controller::class, 'viewers'])->middleware($middleware);
            Route::post('publish', [StoryApiV1Controller::class, 'publishNext'])->middleware($middleware);
            Route::get('carousel', [StoryApiV1Controller::class, 'carouselNext'])->middleware($middleware);
            Route::get('mention-autocomplete', [StoryApiV1Controller::class, 'mentionAutocomplete'])->middleware($middleware);
            Route::post('{id}/reply', [StoryApiV1Controller::class, 'reply'])->whereNumber('id')->middleware($middleware);
            Route::post('{id}/poll/vote', [StoryPollController::class, 'vote'])->whereNumber('id')->middleware($middleware);
            Route::get('{id}/poll/voters', [StoryPollController::class, 'voters'])->whereNumber('id')->middleware($middleware);
            Route::get('share/{id}', [StoryApiV1Controller::class, 'shareCard'])->whereNumber('id')->middleware($middleware);
            Route::get('shared/{id}', [StoryApiV1Controller::class, 'sharedStory'])->whereNumber('id')->middleware($middleware);
            Route::get('share/{id}/image', [StoryApiV1Controller::class, 'shareImage'])->whereNumber('id')->middleware($middleware);
            Route::get('share/groups/{id}', [StoryApiV1Controller::class, 'shareGroupCard'])->whereNumber('id')->middleware($middleware);
            Route::get('share/groups/{id}/image', [StoryApiV1Controller::class, 'shareGroupImage'])->whereNumber('id')->middleware($middleware);
        });

        Route::prefix('collections')->group(function () use ($middleware) {
            Route::get('self', [CollectionsController::class, 'mine'])->middleware($middleware);
            Route::get('settings', [CollectionsController::class, 'settings'])->middleware($middleware);
            Route::put('settings', [CollectionsController::class, 'updateSettings'])->middleware($middleware);
            Route::post('/', [CollectionsController::class, 'store'])->middleware($middleware);
            Route::get('{id}', [CollectionsController::class, 'show'])->whereNumber('id');
            Route::match(['put', 'patch'], '{id}', [CollectionsController::class, 'update'])->middleware($middleware)->whereNumber('id');
            Route::delete('{id}', [CollectionsController::class, 'destroy'])->middleware($middleware)->whereNumber('id');
            Route::post('{id}/pin', [CollectionsController::class, 'pin'])->middleware($middleware)->whereNumber('id');
            Route::delete('{id}/pin', [CollectionsController::class, 'unpin'])->middleware($middleware)->whereNumber('id');
            Route::get('{id}/items', [CollectionsController::class, 'items'])->whereNumber('id');
            Route::get('{id}/sync', [CollectionsController::class, 'sync'])->whereNumber('id');
            Route::post('{id}/items', [CollectionsController::class, 'addItems'])->middleware($middleware)->whereNumber('id');
            Route::delete('{id}/items/{statusId}', [CollectionsController::class, 'removeItem'])->middleware($middleware)->whereNumber(['id', 'statusId']);
        });

        Route::get('accounts/{id}/collections', [CollectionsController::class, 'accountCollections'])->whereNumber('id');
        Route::get('accounts/{id}/starter-kits', [StarterKitsV1Dot2Controller::class, 'accountKits'])->whereNumber('id');
        Route::get('starter-kits', [StarterKitsV1Dot2Controller::class, 'index']);
        Route::get('starter-kits/explore', [StarterKitsV1Dot2Controller::class, 'explore']);
        Route::get('starter-kits/people', [StarterKitsV1Dot2Controller::class, 'people'])->middleware($middleware);
        Route::get('starter-kits/suggested', [StarterKitsV1Dot2Controller::class, 'suggested'])->middleware($middleware);
        Route::get('starter-kits/welcome', [StarterKitsV1Dot2Controller::class, 'welcome'])->middleware($middleware);
        Route::post('starter-kits/welcome/seen', [StarterKitsV1Dot2Controller::class, 'welcomeSeen'])->middleware($middleware);
        Route::get('starter-kits/resolve', [StarterKitsV1Dot2Controller::class, 'resolve'])->middleware($middleware);
        Route::get('starter-kits/picker', [StarterKitsV1Dot2Controller::class, 'picker'])->middleware($middleware);
        Route::get('starter-kits/{id}', [StarterKitsV1Dot2Controller::class, 'show'])->whereNumber('id');
        Route::post('starter-kits/{id}/follow-all', [StarterKitsV1Dot2Controller::class, 'followAll'])->middleware($middleware)->whereNumber('id');
        Route::post('starter-kits/{id}/unfollow', [StarterKitsV1Dot2Controller::class, 'unfollow'])->middleware($middleware)->whereNumber('id');
        Route::post('starter-kits/{id}/followed', [StarterKitsV1Dot2Controller::class, 'followed'])->middleware($middleware)->whereNumber('id');
        Route::post('starter-kits/{id}/report', [StarterKitsV1Dot2Controller::class, 'report'])->middleware($middleware)->whereNumber('id');

        Route::get('announcements/next', [AnnouncementsController::class, 'next'])->middleware($middleware);
        Route::post('announcements/{id}/respond', [AnnouncementsController::class, 'respond'])->middleware($middleware)->whereNumber('id');

        Route::prefix('discover')->group(function () use ($middleware) {
            Route::get('/', [DiscoverV1Dot2Controller::class, 'index']);
            Route::get('posts', [DiscoverV1Dot2Controller::class, 'posts']);
            Route::get('settings', [DiscoverV1Dot2Controller::class, 'settings'])->middleware($middleware);
            Route::patch('settings', [DiscoverV1Dot2Controller::class, 'updateSettings'])->middleware($middleware);
            Route::post('reset', [DiscoverV1Dot2Controller::class, 'reset'])->middleware($middleware);
            Route::post('hide', [DiscoverV1Dot2Controller::class, 'hide'])->middleware($middleware);
            Route::post('unhide', [DiscoverV1Dot2Controller::class, 'unhide'])->middleware($middleware);
        });
        Route::get('profiles/{acct}', [ProfilePageController::class, 'show'])->where('acct', '[^/]+')->middleware(QuotesApi::class);
        Route::get('profiles/{acct}/backfill', [ProfilePageController::class, 'backfillState'])->where('acct', '[^/]+');
        Route::get('profiles/{acct}/card', [ProfilePageController::class, 'card'])->where('acct', '[^/]+');
        Route::get('profiles/{acct}/details', [ProfilePageController::class, 'details'])->where('acct', '[^/]+');
        Route::get('webui/build', [WebUiBuildController::class, 'show']);
        Route::get('direct/conversations', [DirectMessagesV1Dot2Controller::class, 'conversations'])->middleware($middleware);
        Route::post('direct/conversations/read', [DirectMessagesV1Dot2Controller::class, 'readAll'])->middleware($middleware)->middleware('throttle:20,1');
        Route::get('direct/conversations/{id}', [DirectMessagesV1Dot2Controller::class, 'conversation'])->middleware($middleware)->whereNumber('id');
        Route::get('direct/conversations/{id}/chat', [DirectChatV1Dot2Controller::class, 'show'])->middleware($middleware)->whereNumber('id');
        Route::get('direct/conversations/{id}/messages', [DirectMessagesV1Dot2Controller::class, 'feed'])->middleware($middleware)->whereNumber('id');
        Route::post('direct/conversations/{id}/messages', [DirectMessagesV1Dot2Controller::class, 'compose'])->middleware($middleware)->whereNumber('id');
        Route::post('direct/conversations/{id}/messages/{messageId}/like', [DirectMessagesV1Dot2Controller::class, 'like'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber(['id', 'messageId']);
        Route::delete('direct/conversations/{id}/messages/{messageId}/like', [DirectMessagesV1Dot2Controller::class, 'unlike'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber(['id', 'messageId']);
        Route::get('direct/link-preview', [DirectMessagesV1Dot2Controller::class, 'preview'])->middleware($middleware)->middleware('throttle:30,1');
        Route::put('statuses/{id}', [StatusesController::class, 'update'])->middleware($middleware)->whereNumber('id');
        Route::delete('statuses/{id}', [StatusesController::class, 'destroy'])->middleware($middleware)->whereNumber('id');
        Route::prefix('alt-text')->middleware($middleware)->whereNumber('id')->group(function () {
            Route::get('/', [AltTextController::class, 'index'])->middleware('throttle:120,1,alt-text');
            Route::get('summary', [AltTextController::class, 'summary'])->middleware('throttle:120,1,alt-text-summary');
            Route::get('squares', [AltTextController::class, 'squares'])->middleware('throttle:30,1,alt-text-squares');
            Route::put('{id}', [AltTextController::class, 'update'])->middleware('throttle:60,1,alt-text-update');
        });

        Route::get('year-reviews', [YearReviewsController::class, 'index'])->middleware($middleware)->middleware('throttle:120,1,year-review-list');
        Route::prefix('year-reviews/{year}')->middleware($middleware)->whereNumber(['year', 'id'])->group(function () {
            Route::get('/', [YearReviewsController::class, 'show'])->middleware('throttle:120,1,year-review');
            Route::post('/', [YearReviewsController::class, 'store'])->middleware('throttle:5,60,year-review-build');
            Route::delete('/', [YearReviewsController::class, 'destroy'])->middleware('throttle:5,60,year-review-delete');
            Route::get('photos/{id}', [YearReviewsController::class, 'photo'])->middleware('throttle:60,1,year-review-photo');
            Route::post('photos/{id}/hide', [YearReviewsController::class, 'hide'])->middleware('throttle:60,1,year-review-hide');
            Route::delete('photos/{id}/hide', [YearReviewsController::class, 'unhide'])->middleware('throttle:60,1,year-review-hide');
        });

        Route::get('archives', [StatusArchivesController::class, 'index'])->middleware($middleware);
        Route::post('statuses/{id}/archive', [StatusArchivesController::class, 'store'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');
        Route::post('statuses/{id}/unarchive', [StatusArchivesController::class, 'destroy'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');
        Route::get('statuses/{id}/comments', [StatusCommentsController::class, 'index'])->whereNumber('id');
        Route::get('statuses/{id}/comments/backfill', [StatusCommentsController::class, 'backfillState'])->whereNumber('id');
        Route::get('statuses/{id}/likes', [StatusLikesController::class, 'index'])->whereNumber('id');
        Route::get('statuses/{id}/shares', [StatusSharesController::class, 'index'])->whereNumber('id');
        Route::get('statuses/{id}/quotes', [StatusQuotesController::class, 'index'])->whereNumber('id');
        Route::get('statuses/{id}/quote_approval', [StatusQuotesController::class, 'approval'])->whereNumber('id');
        Route::get('statuses/{id}/comment-settings', [ProtectedCommentsController::class, 'settings'])->middleware($middleware)->whereNumber('id');
        Route::patch('statuses/{id}/comment-settings', [ProtectedCommentsController::class, 'updateSettings'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');
        Route::get('statuses/{id}/comment-requests', [ProtectedCommentsController::class, 'requests'])->middleware($middleware)->whereNumber('id');
        Route::delete('statuses/{id}/comments/{commentId}', [ProtectedCommentsController::class, 'remove'])->middleware($middleware)->middleware('throttle:120,1')->whereNumber(['id', 'commentId']);
        Route::post('comment-requests/{id}/approve', [ProtectedCommentsController::class, 'approve'])->middleware($middleware)->middleware('throttle:120,1')->whereNumber('id');
        Route::post('comment-requests/{id}/decline', [ProtectedCommentsController::class, 'decline'])->middleware($middleware)->middleware('throttle:120,1')->whereNumber('id');
        Route::get('comment-blocks', [ProtectedCommentsController::class, 'blocks'])->middleware($middleware);
        Route::post('comment-blocks', [ProtectedCommentsController::class, 'storeBlock'])->middleware($middleware)->middleware('throttle:60,1');
        Route::delete('comment-blocks/{id}', [ProtectedCommentsController::class, 'destroyBlock'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');
        Route::get('compose/protected-reach', [ProtectedCommentsController::class, 'reach'])->middleware($middleware)->middleware('throttle:30,1');
        Route::get('circles', [CirclesController::class, 'index'])->middleware($middleware);
        Route::post('circles', [CirclesController::class, 'store'])->middleware($middleware)->middleware('throttle:30,1');
        Route::get('circles/memberships', [CirclesController::class, 'memberships'])->middleware($middleware);
        Route::get('circles/eligibility', [CirclesController::class, 'eligibility'])->middleware($middleware)->middleware('throttle:60,1');
        Route::get('circles/{id}', [CirclesController::class, 'show'])->middleware($middleware)->whereNumber('id');
        Route::patch('circles/{id}', [CirclesController::class, 'update'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');
        Route::delete('circles/{id}', [CirclesController::class, 'destroy'])->middleware($middleware)->middleware('throttle:30,1')->whereNumber('id');
        Route::get('circles/{id}/members', [CirclesController::class, 'members'])->middleware($middleware)->whereNumber('id');
        Route::post('circles/{id}/members', [CirclesController::class, 'addMembers'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');
        Route::delete('circles/{id}/members/{accountId}', [CirclesController::class, 'removeMember'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber(['id', 'accountId']);
        Route::post('circles/{id}/leave', [CirclesController::class, 'leave'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');
        Route::post('circles/{id}/mute', [CirclesController::class, 'mute'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');
        Route::delete('circles/{id}/mute', [CirclesController::class, 'unmute'])->middleware($middleware)->middleware('throttle:60,1')->whereNumber('id');
        Route::get('timelines/circle/{id}', [CirclesController::class, 'timeline'])->middleware($middleware)->whereNumber('id');

        Route::middleware([...$middleware, QuotesApi::class])->group(function () {
            Route::get('timelines/home', [ApiV1Controller::class, 'timelineHome']);
            Route::get('timelines/public', [ApiV1Controller::class, 'timelinePublic']);
            Route::get('timelines/tag/{hashtag}', [ApiV1Controller::class, 'timelineHashtag']);
            Route::get('accounts/{id}/statuses', [ApiV1Controller::class, 'accountStatusesById']);
            Route::get('bookmarks', [ApiV1Controller::class, 'bookmarks']);
            Route::get('notifications', [ApiV1Controller::class, 'accountNotifications']);
            Route::get('statuses/{id}', [ApiV1Controller::class, 'statusById'])->whereNumber('id');
            Route::post('statuses', [StatusQuotesController::class, 'store']);
            Route::post('statuses/mixed', [MixedStatusesController::class, 'store']);
        });

        Route::prefix('admin')->middleware(array_merge($middleware, ['staff']))->group(function () {
            Route::get('session', [AdminSessionV1Dot2Controller::class, 'show']);
            Route::get('counts', [AdminSessionV1Dot2Controller::class, 'counts']);
            Route::get('overview', [AdminOverviewV1Dot2Controller::class, 'show']);
            Route::put('overview/registration', [AdminOverviewV1Dot2Controller::class, 'registration']);
            Route::get('search', [AdminSearchV1Dot2Controller::class, 'index'])->middleware('throttle:120,1');
            Route::get('roles', [AdminRolesV1Dot2Controller::class, 'index']);
            Route::post('roles', [AdminRolesV1Dot2Controller::class, 'store']);
            Route::put('roles/{id}', [AdminRolesV1Dot2Controller::class, 'update'])->whereNumber('id');
            Route::delete('roles/{id}', [AdminRolesV1Dot2Controller::class, 'destroy'])->whereNumber('id');
            Route::get('roles/{id}/members', [AdminRolesV1Dot2Controller::class, 'members'])->whereNumber('id');
            Route::post('roles/{id}/members', [AdminRolesV1Dot2Controller::class, 'addMember'])->whereNumber('id');
            Route::delete('roles/{id}/members/{userId}', [AdminRolesV1Dot2Controller::class, 'removeMember'])->whereNumber(['id', 'userId']);
            Route::put('member-roles/{slug}', [AdminRolesV1Dot2Controller::class, 'updateMemberRole'])->where('slug', '[a-z]+');
            Route::get('users', [AdminUsersV1Dot2Controller::class, 'index']);
            Route::get('networks', [AdminNetworksV1Dot2Controller::class, 'index']);
            Route::get('networks/countries', [AdminNetworksV1Dot2Controller::class, 'countries']);
            Route::get('networks/{asn}', [AdminNetworksV1Dot2Controller::class, 'show'])->whereNumber('asn');
            Route::get('users/remote', [AdminRemoteAccountsV1Dot2Controller::class, 'index']);
            Route::get('users/remote/{id}', [AdminRemoteAccountsV1Dot2Controller::class, 'show'])->whereNumber('id');
            Route::post('users/remote/{id}/action', [AdminRemoteAccountsV1Dot2Controller::class, 'action'])->whereNumber('id')->middleware('throttle:60,1');
            Route::put('users/remote/{id}/sensitive-profile', [AdminRemoteAccountsV1Dot2Controller::class, 'sensitiveProfile'])->whereNumber('id')->middleware('throttle:30,1');
            Route::delete('users/remote/{id}/sensitive-profile', [AdminRemoteAccountsV1Dot2Controller::class, 'clearSensitiveProfile'])->whereNumber('id')->middleware('throttle:30,1');
            Route::get('users/remote/{id}/content', [AdminAccountContentV1Dot2Controller::class, 'remote'])->whereNumber('id');
            Route::post('users/remote/{id}/content/bulk', [AdminAccountContentV1Dot2Controller::class, 'remoteBulk'])->whereNumber('id')->middleware('throttle:30,1');
            Route::get('users/remote/{id}/messages', [AdminAccountMessagesV1Dot2Controller::class, 'remote'])->whereNumber('id');
            Route::get('users/remote/{id}/messages/{conversationId}', [AdminAccountMessagesV1Dot2Controller::class, 'remoteShow'])->whereNumber(['id', 'conversationId']);
            Route::post('users/remote/{id}/messages/{conversationId}/unlock', [AdminAccountMessagesV1Dot2Controller::class, 'remoteUnlock'])->whereNumber(['id', 'conversationId'])->middleware('throttle:30,1');
            Route::delete('users/remote/{id}/messages/{conversationId}/{messageId}', [AdminAccountMessagesV1Dot2Controller::class, 'remoteRemove'])->whereNumber(['id', 'conversationId', 'messageId'])->middleware('throttle:60,1');
            Route::get('users/email-checks', [AdminEmailChecksV1Dot2Controller::class, 'index']);
            Route::post('users/email-checks/{profileId}/verify', [AdminEmailChecksV1Dot2Controller::class, 'verify'])->whereNumber('profileId');
            Route::post('users/email-checks/{profileId}/ignore', [AdminEmailChecksV1Dot2Controller::class, 'ignore'])->whereNumber('profileId');
            Route::delete('users/email-checks/ignored', [AdminEmailChecksV1Dot2Controller::class, 'restoreIgnored']);
            Route::get('users/feed-filters', [AdminFeedFiltersV1Dot2Controller::class, 'index']);
            Route::post('users/feed-filters', [AdminFeedFiltersV1Dot2Controller::class, 'store'])->middleware('throttle:60,1');
            Route::delete('users/feed-filters/{id}', [AdminFeedFiltersV1Dot2Controller::class, 'destroy'])->whereNumber('id');
            Route::get('users/export', [AdminUsersV1Dot2Controller::class, 'export'])->middleware('throttle:10,1');
            Route::post('users/bulk', [AdminUsersV1Dot2Controller::class, 'bulk']);
            Route::get('users/{id}', [AdminUsersV1Dot2Controller::class, 'show'])->whereNumber('id');
            Route::post('users/{id}/action', [AdminUsersV1Dot2Controller::class, 'action'])->whereNumber('id');
            Route::put('users/{id}/sensitive-profile', [AdminUsersV1Dot2Controller::class, 'sensitiveProfile'])->whereNumber('id')->middleware('throttle:30,1');
            Route::delete('users/{id}/sensitive-profile', [AdminUsersV1Dot2Controller::class, 'clearSensitiveProfile'])->whereNumber('id')->middleware('throttle:30,1');
            Route::get('users/{id}/content', [AdminAccountContentV1Dot2Controller::class, 'local'])->whereNumber('id');
            Route::post('users/{id}/content/bulk', [AdminAccountContentV1Dot2Controller::class, 'localBulk'])->whereNumber('id')->middleware('throttle:30,1');
            Route::get('users/{id}/messages', [AdminAccountMessagesV1Dot2Controller::class, 'local'])->whereNumber('id');
            Route::get('users/{id}/messages/{conversationId}', [AdminAccountMessagesV1Dot2Controller::class, 'localShow'])->whereNumber(['id', 'conversationId']);
            Route::post('users/{id}/messages/{conversationId}/unlock', [AdminAccountMessagesV1Dot2Controller::class, 'localUnlock'])->whereNumber(['id', 'conversationId'])->middleware('throttle:30,1');
            Route::delete('users/{id}/messages/{conversationId}/{messageId}', [AdminAccountMessagesV1Dot2Controller::class, 'localRemove'])->whereNumber(['id', 'conversationId', 'messageId'])->middleware('throttle:60,1');
            Route::put('users/{id}', [AdminUsersV1Dot2Controller::class, 'update'])->whereNumber('id')->middleware('throttle:30,1');
            Route::get('invites', [AdminInvitesV1Dot2Controller::class, 'index']);
            Route::post('invites', [AdminInvitesV1Dot2Controller::class, 'store'])->middleware('throttle:30,1');
            Route::post('invites/{id}/expire', [AdminInvitesV1Dot2Controller::class, 'expire'])->whereNumber('id');
            Route::get('ip-data', [AdminIpDataV1Dot2Controller::class, 'index']);
            Route::get('ip-data/lookup', [AdminIpDataV1Dot2Controller::class, 'lookup'])->middleware('throttle:60,1');
            Route::post('ip-data/upload', [AdminIpDataV1Dot2Controller::class, 'upload']);
            Route::post('ip-data/{id}/cancel', [AdminIpDataV1Dot2Controller::class, 'cancel'])->whereNumber('id');
            Route::post('users/{id}/message', [AdminUsersV1Dot2Controller::class, 'message'])->whereNumber('id')->middleware('throttle:20,1');
            Route::post('users/{id}/notes', [AdminUsersV1Dot2Controller::class, 'storeNote'])->whereNumber('id');
            Route::delete('users/{id}/notes/{noteId}', [AdminUsersV1Dot2Controller::class, 'destroyNote'])->whereNumber(['id', 'noteId']);
            Route::put('users/{id}/roles', [AdminUsersV1Dot2Controller::class, 'roles'])->whereNumber('id');
            Route::get('onboarding', [AdminOnboardingV1Dot2Controller::class, 'index']);
            Route::get('onboarding/templates', [AdminOnboardingV1Dot2Controller::class, 'templates']);
            Route::post('onboarding/templates', [AdminOnboardingV1Dot2Controller::class, 'storeTemplate']);
            Route::put('onboarding/templates/order', [AdminOnboardingV1Dot2Controller::class, 'orderTemplates']);
            Route::put('onboarding/templates/{id}', [AdminOnboardingV1Dot2Controller::class, 'updateTemplate'])->whereNumber('id');
            Route::delete('onboarding/templates/{id}', [AdminOnboardingV1Dot2Controller::class, 'destroyTemplate'])->whereNumber('id');
            Route::post('onboarding/close-expired', [AdminOnboardingV1Dot2Controller::class, 'closeExpired']);
            Route::get('onboarding/{id}', [AdminOnboardingV1Dot2Controller::class, 'show'])->whereNumber('id');
            Route::post('onboarding/{id}/approve', [AdminOnboardingV1Dot2Controller::class, 'approve'])->whereNumber('id');
            Route::post('onboarding/{id}/reject', [AdminOnboardingV1Dot2Controller::class, 'reject'])->whereNumber('id');
            Route::post('onboarding/{id}/message', [AdminOnboardingV1Dot2Controller::class, 'message'])->whereNumber('id')->middleware('throttle:20,1');
            Route::get('signups', [AdminSignupRulesV1Dot2Controller::class, 'index']);
            Route::post('signups', [AdminSignupRulesV1Dot2Controller::class, 'store']);
            Route::post('signups/test', [AdminSignupRulesV1Dot2Controller::class, 'test'])->middleware('throttle:60,1');
            Route::get('signups/export', [AdminSignupRulesV1Dot2Controller::class, 'export'])->middleware('throttle:10,1');
            Route::post('signups/import', [AdminSignupRulesV1Dot2Controller::class, 'import'])->middleware('throttle:20,1');
            Route::patch('signups/{id}', [AdminSignupRulesV1Dot2Controller::class, 'update'])->whereNumber('id');
            Route::delete('signups/{id}', [AdminSignupRulesV1Dot2Controller::class, 'destroy'])->whereNumber('id');
            Route::get('places', [AdminPlacesV1Dot2Controller::class, 'index']);
            Route::get('places/{id}', [AdminPlacesV1Dot2Controller::class, 'show'])->whereNumber('id');
            Route::patch('places/{id}', [AdminPlacesV1Dot2Controller::class, 'update'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('places/{id}/approve', [AdminPlacesV1Dot2Controller::class, 'approve'])->whereNumber('id')->middleware('throttle:120,1');
            Route::post('places/{id}/hide', [AdminPlacesV1Dot2Controller::class, 'hide'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('places/{id}/merge', [AdminPlacesV1Dot2Controller::class, 'merge'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('places/suggestions/{id}/accept', [AdminPlacesV1Dot2Controller::class, 'acceptSuggestion'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('places/suggestions/{id}/dismiss', [AdminPlacesV1Dot2Controller::class, 'dismissSuggestion'])->whereNumber('id')->middleware('throttle:60,1');
            Route::get('posts', [AdminPostsV1Dot2Controller::class, 'index']);
            Route::get('posts/{id}', [AdminPostsV1Dot2Controller::class, 'show'])->whereNumber('id');
            Route::post('posts/{id}/action', [AdminPostsV1Dot2Controller::class, 'action'])->whereNumber('id');
            Route::post('posts/{id}/block-media', [AdminBlockedMediaV1Dot2Controller::class, 'blockPost'])->whereNumber('id');
            Route::get('posts/blocked-media', [AdminBlockedMediaV1Dot2Controller::class, 'index']);
            Route::post('posts/blocked-media', [AdminBlockedMediaV1Dot2Controller::class, 'store']);
            Route::delete('posts/blocked-media/{id}', [AdminBlockedMediaV1Dot2Controller::class, 'destroy'])->whereNumber('id');
            Route::get('hashtags', [AdminHashtagsV1Dot2Controller::class, 'index']);
            Route::get('hashtags/categories', [AdminDiscoverCategoriesV1Dot2Controller::class, 'index']);
            Route::post('hashtags/categories', [AdminDiscoverCategoriesV1Dot2Controller::class, 'store']);
            Route::put('hashtags/categories/order', [AdminDiscoverCategoriesV1Dot2Controller::class, 'order']);
            Route::put('hashtags/categories/{id}', [AdminDiscoverCategoriesV1Dot2Controller::class, 'update'])->whereNumber('id');
            Route::delete('hashtags/categories/{id}', [AdminDiscoverCategoriesV1Dot2Controller::class, 'destroy'])->whereNumber('id');
            Route::patch('hashtags/{id}', [AdminHashtagsV1Dot2Controller::class, 'update'])->whereNumber('id');
            Route::get('discover', [AdminDiscoverV1Dot2Controller::class, 'index']);
            Route::get('discover/hidden', [AdminDiscoverV1Dot2Controller::class, 'hidden']);
            Route::get('discover/preview', [AdminDiscoverV1Dot2Controller::class, 'preview']);
            Route::post('discover/rank', [AdminDiscoverV1Dot2Controller::class, 'rank'])->middleware('throttle:10,1');
            Route::get('discover/settings', [AdminDiscoverV1Dot2Controller::class, 'settings']);
            Route::put('discover/settings', [AdminDiscoverV1Dot2Controller::class, 'updateSettings']);
            Route::get('discover/removals', [AdminDiscoverV1Dot2Controller::class, 'removals']);
            Route::post('discover/removals', [AdminDiscoverV1Dot2Controller::class, 'remove']);
            Route::delete('discover/removals/{id}', [AdminDiscoverV1Dot2Controller::class, 'restore'])->whereNumber('id');
            Route::get('emoji', [AdminEmojiV1Dot2Controller::class, 'index']);
            Route::post('emoji', [AdminEmojiV1Dot2Controller::class, 'store'])->middleware('throttle:60,1');
            Route::put('emoji/settings', [AdminEmojiV1Dot2Controller::class, 'settings']);
            Route::get('emoji/storage', [AdminEmojiV1Dot2Controller::class, 'storage']);
            Route::put('emoji/limits', [AdminEmojiV1Dot2Controller::class, 'limits']);
            Route::post('emoji/storage/run', [AdminEmojiV1Dot2Controller::class, 'runStorage'])->middleware('throttle:20,1');
            Route::delete('emoji/storage/run', [AdminEmojiV1Dot2Controller::class, 'dismissStorage']);
            Route::post('emoji/browse', [AdminEmojiV1Dot2Controller::class, 'browse'])->middleware('throttle:20,1');
            Route::post('emoji/import', [AdminEmojiV1Dot2Controller::class, 'import'])->middleware('throttle:10,1');
            Route::patch('emoji/{id}', [AdminEmojiV1Dot2Controller::class, 'update'])->whereNumber('id');
            Route::delete('emoji/{id}', [AdminEmojiV1Dot2Controller::class, 'destroy'])->whereNumber('id');
            Route::post('emoji/{id}/copy', [AdminEmojiV1Dot2Controller::class, 'copy'])->whereNumber('id');
            Route::get('stories', [AdminStoriesV1Dot2Controller::class, 'index']);
            Route::put('stories/settings', [AdminStoriesV1Dot2Controller::class, 'updateSettings']);
            Route::post('stories/{id}/remove', [AdminStoriesV1Dot2Controller::class, 'remove'])->whereNumber('id');
            Route::post('stories/{id}/restore', [AdminStoriesV1Dot2Controller::class, 'restore'])->whereNumber('id');
            Route::get('groups', [AdminGroupsV1Dot2Controller::class, 'index']);
            Route::put('groups/settings', [AdminGroupsV1Dot2Controller::class, 'updateSettings']);
            Route::post('groups/images/copy', [AdminGroupsV1Dot2Controller::class, 'copyImages']);
            Route::post('groups/images/clear', [AdminGroupsV1Dot2Controller::class, 'clearImages']);
            Route::post('groups/{id}/action', [AdminGroupsV1Dot2Controller::class, 'action'])->whereNumber('id');
            Route::get('starter-kits', [AdminStarterKitsV1Dot2Controller::class, 'index']);
            Route::put('starter-kits/settings', [AdminStarterKitsV1Dot2Controller::class, 'updateSettings']);
            Route::post('starter-kits/{id}/action', [AdminStarterKitsV1Dot2Controller::class, 'action'])->whereNumber('id');
            Route::put('starter-kits/picks', [AdminStarterKitsV1Dot2Controller::class, 'updatePicks']);
            Route::get('starter-kits/{id}/reports', [AdminStarterKitsV1Dot2Controller::class, 'reports'])->whereNumber('id');
            Route::post('starter-kits/{id}/reports/close', [AdminStarterKitsV1Dot2Controller::class, 'closeReports'])->whereNumber('id');
            Route::delete('starter-kits/blocked-servers/{domain}', [AdminStarterKitsV1Dot2Controller::class, 'unblockServer']);
            Route::get('servers', [AdminServersV1Dot2Controller::class, 'index']);
            Route::post('servers', [AdminServersV1Dot2Controller::class, 'store']);
            Route::get('servers/export', [AdminServersV1Dot2Controller::class, 'export']);
            Route::post('servers/import/preview', [AdminServersV1Dot2Controller::class, 'importPreview'])->middleware('throttle:20,1');
            Route::post('servers/import', [AdminServersV1Dot2Controller::class, 'import'])->middleware('throttle:10,1');
            Route::post('servers/retry-paused', [AdminServersV1Dot2Controller::class, 'retryPaused'])->middleware('throttle:10,1');
            Route::post('servers/allow', [AdminServersV1Dot2Controller::class, 'allow'])->middleware('throttle:20,1');
            Route::get('servers/island', [AdminIslandV1Dot2Controller::class, 'show']);
            Route::post('servers/island', [AdminIslandV1Dot2Controller::class, 'update'])->middleware('throttle:10,1');
            Route::get('servers/profiles', [AdminModeratedProfilesV1Dot2Controller::class, 'index']);
            Route::post('servers/profiles', [AdminModeratedProfilesV1Dot2Controller::class, 'store'])->middleware('throttle:30,1');
            Route::get('servers/profiles/export', [AdminModeratedProfilesV1Dot2Controller::class, 'export']);
            Route::patch('servers/profiles/{id}', [AdminModeratedProfilesV1Dot2Controller::class, 'update'])->whereNumber('id');
            Route::delete('servers/profiles/{id}', [AdminModeratedProfilesV1Dot2Controller::class, 'destroy'])->whereNumber('id');
            Route::get('servers/{domain}', [AdminServersV1Dot2Controller::class, 'show'])->where('domain', '[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+');
            Route::patch('servers/{domain}', [AdminServersV1Dot2Controller::class, 'update'])->where('domain', '[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+');
            Route::post('servers/{domain}/retry', [AdminServersV1Dot2Controller::class, 'retry'])->where('domain', '[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+');
            Route::post('servers/{domain}/refresh', [AdminServersV1Dot2Controller::class, 'refresh'])->where('domain', '[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+')->middleware('throttle:20,1');
            Route::get('queues', [AdminQueuesV1Dot2Controller::class, 'index']);
            Route::post('queues/failed/retry', [AdminQueuesV1Dot2Controller::class, 'retryAll'])->middleware('throttle:10,1');
            Route::delete('queues/failed', [AdminQueuesV1Dot2Controller::class, 'clear'])->middleware('throttle:10,1');
            Route::post('queues/failed/{uuid}/retry', [AdminQueuesV1Dot2Controller::class, 'retry'])->where('uuid', '[0-9a-fA-F-]{36}')->middleware('throttle:60,1');
            Route::get('diagnostics', [AdminDiagnosticsV1Dot2Controller::class, 'index']);
            Route::post('diagnostics/decrypt', [AdminDiagnosticsV1Dot2Controller::class, 'decrypt'])->middleware('throttle:20,1');
            Route::get('apps', [AdminAppsV1Dot2Controller::class, 'index']);
            Route::put('apps/settings', [AdminAppsV1Dot2Controller::class, 'settings']);
            Route::post('apps/{id}/{action}', [AdminAppsV1Dot2Controller::class, 'act'])->whereNumber('id')->where('action', 'approve|revoke|restore');
            Route::get('pages', [AdminPagesV1Dot2Controller::class, 'index']);
            Route::put('pages/{key}', [AdminPagesV1Dot2Controller::class, 'update'])->where('key', 'terms|privacy|community-guidelines|legal-notice');
            Route::delete('pages/{key}', [AdminPagesV1Dot2Controller::class, 'destroy'])->where('key', 'terms|privacy|community-guidelines|legal-notice');
            Route::get('newsroom', [AdminNewsroomV1Dot2Controller::class, 'index']);
            Route::post('newsroom', [AdminNewsroomV1Dot2Controller::class, 'store'])->middleware('throttle:30,1');
            Route::put('newsroom/style', [AdminNewsroomV1Dot2Controller::class, 'style'])->middleware('throttle:30,1');
            Route::get('newsroom/{id}', [AdminNewsroomV1Dot2Controller::class, 'show'])->whereNumber('id');
            Route::put('newsroom/{id}', [AdminNewsroomV1Dot2Controller::class, 'update'])->whereNumber('id');
            Route::post('newsroom/{id}/action', [AdminNewsroomV1Dot2Controller::class, 'action'])->whereNumber('id');
            Route::delete('newsroom/{id}', [AdminNewsroomV1Dot2Controller::class, 'destroy'])->whereNumber('id');
            Route::get('settings', [AdminSettingsV1Dot2Controller::class, 'index']);
            Route::put('settings', [AdminSettingsV1Dot2Controller::class, 'update'])->middleware('throttle:30,1');
            Route::post('settings/test-email', [AdminSettingsV1Dot2Controller::class, 'testEmail'])->middleware('throttle:5,1');
            Route::post('settings/banner', [AdminSettingsV1Dot2Controller::class, 'banner'])->middleware('throttle:20,1');
            Route::delete('settings/banner', [AdminSettingsV1Dot2Controller::class, 'removeBanner'])->middleware('throttle:20,1');
            Route::get('settings/branding/preview', [AdminBrandingV1Dot2Controller::class, 'preview'])->middleware('throttle:120,1');
            Route::post('settings/branding/images/{slot}', [AdminBrandingV1Dot2Controller::class, 'upload'])->middleware('throttle:60,1')->whereIn('slot', array_keys(BrandImageService::SLOTS));
            Route::delete('settings/branding/images/{slot}', [AdminBrandingV1Dot2Controller::class, 'remove'])->middleware('throttle:60,1')->whereIn('slot', array_keys(BrandImageService::SLOTS));
            Route::post('settings/branding/cloud/check', [AdminBrandingV1Dot2Controller::class, 'checkCloud'])->middleware('throttle:20,1');
            Route::post('settings/branding/cloud/{slot}', [AdminBrandingV1Dot2Controller::class, 'copyToCloud'])->middleware('throttle:60,1')->whereIn('slot', array_keys(BrandImageService::SLOTS));
            Route::put('settings/branding/cloud', [AdminBrandingV1Dot2Controller::class, 'cloud'])->middleware('throttle:20,1');
            Route::get('settings/translation', [AdminTranslationModelsV1Dot2Controller::class, 'show']);
            Route::delete('settings/translation', [AdminTranslationModelsV1Dot2Controller::class, 'destroy'])->middleware('throttle:10,1');
            Route::get('landing/creators', [AdminLandingV1Dot2Controller::class, 'creators']);
            Route::get('landing/qualifying', [AdminLandingV1Dot2Controller::class, 'qualifying']);
            Route::post('landing/preview', [AdminLandingV1Dot2Controller::class, 'preview'])->middleware('throttle:120,1');
            Route::get('delivery', [AdminDeliveryV1Dot2Controller::class, 'index']);
            Route::put('delivery/settings', [AdminDeliveryV1Dot2Controller::class, 'updateSettings']);
            Route::post('delivery/retry', [AdminDeliveryV1Dot2Controller::class, 'retryAll'])->middleware('throttle:10,1');
            Route::post('delivery/{domain}/retry', [AdminDeliveryV1Dot2Controller::class, 'retry'])->where('domain', '[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+');
            Route::get('directory', [AdminDirectoryV1Dot2Controller::class, 'index']);
            Route::put('directory', [AdminDirectoryV1Dot2Controller::class, 'update']);
            Route::get('directory/posts', [AdminDirectoryV1Dot2Controller::class, 'posts']);
            Route::post('directory/testimonials', [AdminDirectoryV1Dot2Controller::class, 'storeTestimonial']);
            Route::patch('directory/testimonials/{profileId}', [AdminDirectoryV1Dot2Controller::class, 'updateTestimonial'])->whereNumber('profileId');
            Route::delete('directory/testimonials/{profileId}', [AdminDirectoryV1Dot2Controller::class, 'destroyTestimonial'])->whereNumber('profileId');
            Route::post('directory/submit', [AdminDirectoryV1Dot2Controller::class, 'submit'])->middleware('throttle:6,1');
            Route::post('directory/remove', [AdminDirectoryV1Dot2Controller::class, 'remove'])->middleware('throttle:6,1');
            Route::get('reports', [AdminReportsV1Dot2Controller::class, 'index']);
            Route::get('reports/cleanup', [AdminReportsV1Dot2Controller::class, 'cleanupPreview']);
            Route::post('reports/cleanup', [AdminReportsV1Dot2Controller::class, 'cleanup']);
            Route::get('reports/remote/{id}', [AdminReportsV1Dot2Controller::class, 'showRemote'])->whereNumber('id');
            Route::post('reports/remote/{id}/action', [AdminReportsV1Dot2Controller::class, 'remoteAction'])->whereNumber('id');
            Route::get('reports/{id}', [AdminReportsV1Dot2Controller::class, 'show'])->whereNumber('id');
            Route::post('reports/{id}/action', [AdminReportsV1Dot2Controller::class, 'action'])->whereNumber('id');
            Route::post('reports/{id}/close-reporter', [AdminReportsV1Dot2Controller::class, 'closeReporter'])->whereNumber('id');
            Route::get('autospam', [AdminAutospamV1Dot2Controller::class, 'index']);
            Route::get('autospam/stats', [AdminAutospamV1Dot2Controller::class, 'stats']);
            Route::get('autospam/words', [AdminAutospamV1Dot2Controller::class, 'words']);
            Route::post('autospam/words', [AdminAutospamV1Dot2Controller::class, 'storeWord']);
            Route::put('autospam/words/{id}', [AdminAutospamV1Dot2Controller::class, 'updateWord'])->whereNumber('id');
            Route::delete('autospam/words/{id}', [AdminAutospamV1Dot2Controller::class, 'destroyWord'])->whereNumber('id');
            Route::put('autospam/settings', [AdminAutospamV1Dot2Controller::class, 'updateSettings']);
            Route::post('autospam/train', [AdminAutospamV1Dot2Controller::class, 'train']);
            Route::post('autospam/{id}/action', [AdminAutospamV1Dot2Controller::class, 'action'])->whereNumber('id');
            Route::get('appeals', [AdminAppealsV1Dot2Controller::class, 'index']);
            Route::post('appeals/{id}/action', [AdminAppealsV1Dot2Controller::class, 'action'])->whereNumber('id');
            Route::post('appeals/account/{id}/action', [AdminAppealsV1Dot2Controller::class, 'accountAction'])->whereNumber('id');
            Route::get('messages', [AdminMessagesV1Dot2Controller::class, 'index']);
            Route::get('messages/{id}', [AdminMessagesV1Dot2Controller::class, 'show'])->whereNumber('id');
            Route::post('messages/{id}/reply', [AdminMessagesV1Dot2Controller::class, 'reply'])->whereNumber('id')->middleware('throttle:30,1');
            Route::post('messages/{id}/resolve', [AdminMessagesV1Dot2Controller::class, 'resolve'])->whereNumber('id');
        });

        Route::prefix('groups')->group(function () {
            Route::get('config', [GroupsV1Dot2Controller::class, 'config']);
            Route::get('discover', [GroupsV1Dot2Controller::class, 'discover']);
            Route::get('discover/topics', [GroupDiscoverV1Dot2Controller::class, 'topics']);
            Route::get('discover/growing', [GroupDiscoverV1Dot2Controller::class, 'growing']);
            Route::get('search', [GroupsV1Dot2Controller::class, 'search'])->middleware('throttle:30,1');
            Route::get('lookup', [GroupsV1Dot2Controller::class, 'lookup'])->middleware('throttle:60,1');
            Route::get('{id}', [GroupsV1Dot2Controller::class, 'show'])->whereNumber('id');
            Route::get('{id}/topics', [GroupsV1Dot2Controller::class, 'topics'])->whereNumber('id');
            Route::get('{id}/topics/{tag}', [GroupPostsV1Dot2Controller::class, 'topic'])->whereNumber('id')->where('tag', '[^/]+');
            Route::get('{id}/members', [GroupMembersV1Dot2Controller::class, 'index'])->whereNumber('id');
            Route::get('{id}/staff', [GroupMembersV1Dot2Controller::class, 'staff'])->whereNumber('id');
            Route::get('{id}/media', [GroupPostsV1Dot2Controller::class, 'media'])->whereNumber('id');
            Route::get('{id}/posts', [GroupPostsV1Dot2Controller::class, 'index'])->whereNumber('id');
            Route::get('{id}/pinned', [GroupPostsV1Dot2Controller::class, 'pinned'])->whereNumber('id');
            Route::get('{id}/search', [GroupPostsV1Dot2Controller::class, 'search'])->whereNumber('id')->middleware('throttle:60,1');
            Route::get('{id}/posts/{postId}', [GroupPostsV1Dot2Controller::class, 'show'])->whereNumber(['id', 'postId']);
            Route::get('{id}/posts/{postId}/comments', [GroupCommentsV1Dot2Controller::class, 'index'])->whereNumber(['id', 'postId']);
            Route::get('{id}/posts/{postId}/history', [GroupPostsV1Dot2Controller::class, 'history'])->whereNumber(['id', 'postId']);
            Route::get('{id}/comments/{commentId}', [GroupCommentsV1Dot2Controller::class, 'show'])->whereNumber(['id', 'commentId']);
            Route::get('{id}/comments/{commentId}/history', [GroupCommentsV1Dot2Controller::class, 'history'])->whereNumber(['id', 'commentId']);
        });

        Route::prefix('groups')->middleware($middleware)->group(function () {
            Route::get('self', [GroupsV1Dot2Controller::class, 'mine']);
            Route::get('self/activity', [GroupsV1Dot2Controller::class, 'activity']);
            Route::post('self/seen', [GroupsV1Dot2Controller::class, 'seen'])->middleware('throttle:30,1');
            Route::get('feed', [GroupsV1Dot2Controller::class, 'feed']);
            Route::get('feed/layout', [GroupsV1Dot2Controller::class, 'feedLayout']);
            Route::put('feed/layout', [GroupsV1Dot2Controller::class, 'updateFeedLayout']);
            Route::get('counts', [GroupNotificationsV1Dot2Controller::class, 'counts']);
            Route::get('notifications', [GroupNotificationsV1Dot2Controller::class, 'index']);
            Route::post('notifications/read', [GroupNotificationsV1Dot2Controller::class, 'read']);
            Route::get('notifications/summary', [GroupNotificationsV1Dot2Controller::class, 'summary']);
            Route::get('notifications/settings', [GroupNotificationsV1Dot2Controller::class, 'settings']);
            Route::put('notifications/settings', [GroupNotificationsV1Dot2Controller::class, 'updateSettings']);
            Route::get('notifications/mutes', [GroupNotificationsV1Dot2Controller::class, 'mutes']);
            Route::get('invites', [GroupInvitesV1Dot2Controller::class, 'index']);
            Route::post('{id}/not-interested', [GroupDiscoverV1Dot2Controller::class, 'hide'])->whereNumber('id')->middleware('throttle:60,1');
            Route::delete('{id}/not-interested', [GroupDiscoverV1Dot2Controller::class, 'unhide'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('invites/{inviteId}/accept', [GroupInvitesV1Dot2Controller::class, 'accept'])->whereNumber('inviteId');
            Route::post('invites/{inviteId}/decline', [GroupInvitesV1Dot2Controller::class, 'decline'])->whereNumber('inviteId');
            Route::post('/', [GroupsV1Dot2Controller::class, 'store']);
            Route::delete('{id}', [GroupAdminV1Dot2Controller::class, 'destroy'])->whereNumber('id');
            Route::get('{id}/admin', [GroupAdminV1Dot2Controller::class, 'summary'])->whereNumber('id');
            Route::post('{id}/settings', [GroupAdminV1Dot2Controller::class, 'update'])->whereNumber('id');
            Route::post('{id}/members/{profileId}/role', [GroupAdminV1Dot2Controller::class, 'updateRole'])->whereNumber(['id', 'profileId']);
            Route::delete('{id}/members/{profileId}', [GroupAdminV1Dot2Controller::class, 'remove'])->whereNumber(['id', 'profileId']);
            Route::get('{id}/blocks', [GroupAdminV1Dot2Controller::class, 'blocks'])->whereNumber('id');
            Route::post('{id}/blocks', [GroupAdminV1Dot2Controller::class, 'block'])->whereNumber('id');
            Route::delete('{id}/blocks/{blockId}', [GroupAdminV1Dot2Controller::class, 'unblock'])->whereNumber(['id', 'blockId']);
            Route::get('{id}/limits', [GroupAdminV1Dot2Controller::class, 'limits'])->whereNumber('id');
            Route::post('{id}/limits/{profileId}', [GroupAdminV1Dot2Controller::class, 'updateLimits'])->whereNumber(['id', 'profileId']);
            Route::get('{id}/activity', [GroupAdminV1Dot2Controller::class, 'activity'])->whereNumber('id');
            Route::get('{id}/reports', [GroupReportsV1Dot2Controller::class, 'index'])->whereNumber('id');
            Route::post('{id}/reports', [GroupReportsV1Dot2Controller::class, 'store'])->whereNumber('id');
            Route::post('{id}/reports/{reportId}', [GroupReportsV1Dot2Controller::class, 'action'])->whereNumber(['id', 'reportId']);
            Route::get('{id}/invites/candidates', [GroupInvitesV1Dot2Controller::class, 'candidates'])->whereNumber('id');
            Route::post('{id}/invites', [GroupInvitesV1Dot2Controller::class, 'store'])->whereNumber('id');
            Route::post('{id}/join', [GroupsV1Dot2Controller::class, 'join'])->whereNumber('id');
            Route::delete('{id}/join', [GroupsV1Dot2Controller::class, 'cancelRequest'])->whereNumber('id');
            Route::post('{id}/leave', [GroupsV1Dot2Controller::class, 'leave'])->whereNumber('id');
            Route::get('{id}/notifications', [GroupNotificationsV1Dot2Controller::class, 'group'])->whereNumber('id');
            Route::put('{id}/notifications', [GroupNotificationsV1Dot2Controller::class, 'updateGroup'])->whereNumber('id');
            Route::get('{id}/requests', [GroupMembersV1Dot2Controller::class, 'requests'])->whereNumber('id');
            Route::get('{id}/similar', [GroupPostsV1Dot2Controller::class, 'similar'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('{id}/preview', [GroupPostsV1Dot2Controller::class, 'preview'])->whereNumber('id')->middleware('throttle:60,1');
            Route::post('{id}/requests/{profileId}', [GroupMembersV1Dot2Controller::class, 'handleRequest'])->whereNumber(['id', 'profileId']);
            Route::post('{id}/posts', [GroupPostsV1Dot2Controller::class, 'store'])->whereNumber('id');
            Route::post('{id}/posts/{postId}', [GroupPostsV1Dot2Controller::class, 'update'])->whereNumber(['id', 'postId']);
            Route::delete('{id}/posts/{postId}', [GroupPostsV1Dot2Controller::class, 'destroy'])->whereNumber(['id', 'postId']);
            Route::post('{id}/posts/{postId}/like', [GroupPostsV1Dot2Controller::class, 'like'])->whereNumber(['id', 'postId']);
            Route::delete('{id}/posts/{postId}/like', [GroupPostsV1Dot2Controller::class, 'unlike'])->whereNumber(['id', 'postId']);
            Route::post('{id}/posts/{postId}/poll/votes', [GroupPollsV1Dot2Controller::class, 'vote'])->whereNumber(['id', 'postId'])->middleware('throttle:60,1');
            Route::get('{id}/posts/{postId}/poll/voters', [GroupPollsV1Dot2Controller::class, 'voters'])->whereNumber(['id', 'postId']);
            Route::post('{id}/posts/{postId}/poll/end', [GroupPollsV1Dot2Controller::class, 'end'])->whereNumber(['id', 'postId']);
            Route::post('{id}/posts/{postId}/mute', [GroupNotificationsV1Dot2Controller::class, 'mute'])->whereNumber(['id', 'postId']);
            Route::delete('{id}/posts/{postId}/mute', [GroupNotificationsV1Dot2Controller::class, 'unmute'])->whereNumber(['id', 'postId']);
            Route::post('{id}/posts/{postId}/pin', [GroupPostsV1Dot2Controller::class, 'pin'])->whereNumber(['id', 'postId']);
            Route::delete('{id}/posts/{postId}/pin', [GroupPostsV1Dot2Controller::class, 'unpin'])->whereNumber(['id', 'postId']);
            Route::post('{id}/posts/{postId}/lock', [GroupPostsV1Dot2Controller::class, 'lock'])->whereNumber(['id', 'postId']);
            Route::delete('{id}/posts/{postId}/lock', [GroupPostsV1Dot2Controller::class, 'unlock'])->whereNumber(['id', 'postId']);
            Route::post('{id}/posts/{postId}/comments', [GroupCommentsV1Dot2Controller::class, 'store'])->whereNumber(['id', 'postId']);
            Route::get('{id}/posts/{postId}/likes', [GroupPostsV1Dot2Controller::class, 'likes'])->whereNumber(['id', 'postId']);
            Route::get('{id}/mentions', [GroupCommentsV1Dot2Controller::class, 'mentions'])->whereNumber('id');
            Route::post('{id}/comments/{commentId}', [GroupCommentsV1Dot2Controller::class, 'update'])->whereNumber(['id', 'commentId']);
            Route::delete('{id}/comments/{commentId}', [GroupCommentsV1Dot2Controller::class, 'destroy'])->whereNumber(['id', 'commentId']);
            Route::get('{id}/comments/{commentId}/likes', [GroupCommentsV1Dot2Controller::class, 'likes'])->whereNumber(['id', 'commentId']);
            Route::post('{id}/comments/{commentId}/like', [GroupCommentsV1Dot2Controller::class, 'like'])->whereNumber(['id', 'commentId']);
            Route::delete('{id}/comments/{commentId}/like', [GroupCommentsV1Dot2Controller::class, 'unlike'])->whereNumber(['id', 'commentId']);
        });

        Route::prefix('portfolio')->group(function () {
            Route::get('{username}', [PortfolioApiController::class, 'show'])->where('username', '[A-Za-z0-9_.-]+');
            Route::get('{username}/link', [PortfolioApiController::class, 'link'])->where('username', '[A-Za-z0-9_.-]+');
            Route::get('{username}/posts', [PortfolioApiController::class, 'posts'])->where('username', '[A-Za-z0-9_.-]+');
            Route::get('{username}/posts/{id}', [PortfolioApiController::class, 'post'])->where('username', '[A-Za-z0-9_.-]+')->whereNumber('id');
        });

        Route::get('site/pages/{page}', [SitePagesController::class, 'show'])->where('page', 'terms|privacy|community-guidelines|legal-notice');

        Route::get('newsroom', [NewsroomPublicController::class, 'index']);
        Route::get('newsroom/{year}/{month}/{slug}', [NewsroomPublicController::class, 'show'])->whereNumber(['year', 'month']);

        Route::prefix('public')->group(function () {
            Route::get('activity-intents/lookup', [ActivityIntentsController::class, 'lookup'])->middleware('throttle:20,1');
            Route::get('landing', [PublicContentController::class, 'landing']);
            Route::get('accounts/{id}/statuses', [PublicContentController::class, 'accountStatuses'])->whereNumber('id')->middleware(QuotesApi::class);
            Route::get('statuses/{id}', [PublicContentController::class, 'status'])->whereNumber('id')->middleware(QuotesApi::class);
            Route::get('statuses/{id}/context', [PublicContentController::class, 'context'])->whereNumber('id');
            Route::get('tags/{name}', [PublicContentController::class, 'tag']);
            Route::get('tags/{name}/statuses', [PublicContentController::class, 'tagStatuses'])->middleware(QuotesApi::class);
        });

        Route::prefix('settings')->middleware($middleware)->group(function () {
            Route::get('account', [SettingsAccountController::class, 'show']);
            Route::put('account', [SettingsAccountController::class, 'update']);
            Route::post('account/deactivate', [SettingsAccountController::class, 'deactivate'])->middleware('throttle:5,60');
            Route::post('account/delete', [SettingsAccountController::class, 'destroy'])->middleware('throttle:5,60');

            Route::get('links', [SettingsLinksController::class, 'show']);
            Route::put('links', [SettingsLinksController::class, 'update'])->middleware('throttle:30,10');

            Route::get('email', [SettingsEmailController::class, 'show']);
            Route::put('email', [SettingsEmailController::class, 'update'])->middleware('throttle:3,10');
            Route::post('email/resend', [SettingsEmailController::class, 'resend'])->middleware('throttle:3,10');

            Route::post('password', [SettingsPasswordController::class, 'update'])->middleware('throttle:5,10');

            Route::get('privacy', [SettingsPrivacyController::class, 'show']);
            Route::put('privacy', [SettingsPrivacyController::class, 'update']);
            Route::post('privacy/private', [SettingsPrivacyController::class, 'makePrivateAccount'])->middleware('throttle:10,60');
            Route::get('privacy/counts', [SettingsPrivacyController::class, 'counts']);
            Route::get('privacy/featured', [SettingsPrivacyController::class, 'featured']);
            Route::delete('privacy/featured/{id}', [SettingsPrivacyController::class, 'removeFeatured'])->whereNumber('id');
            Route::get('privacy/quotes', [SettingsPrivacyController::class, 'quotes']);
            Route::delete('privacy/quotes/{id}', [SettingsPrivacyController::class, 'revokeQuote'])->whereNumber('id');

            Route::get('security', [SettingsSecurityController::class, 'show']);
            Route::get('security/activity', [SettingsSecurityController::class, 'activity']);
            Route::post('security/two-factor/setup', [SettingsSecurityController::class, 'twoFactorSetup'])->middleware('throttle:10,10');
            Route::post('security/two-factor/confirm', [SettingsSecurityController::class, 'twoFactorConfirm'])->middleware('throttle:10,10');
            Route::post('security/two-factor/recovery-codes', [SettingsSecurityController::class, 'recoveryCodes'])->middleware('throttle:10,10');
            Route::delete('security/two-factor', [SettingsSecurityController::class, 'twoFactorDisable'])->middleware('throttle:10,10');

            Route::get('notifications', [SettingsNotificationsController::class, 'show']);
            Route::put('notifications', [SettingsNotificationsController::class, 'update']);

            Route::get('media', [SettingsMediaController::class, 'show']);
            Route::put('media', [SettingsMediaController::class, 'update']);

            Route::get('portfolio', [SettingsPortfolioController::class, 'show']);
            Route::put('portfolio', [SettingsPortfolioController::class, 'update']);
            Route::get('portfolio/items', [SettingsPortfolioController::class, 'items']);
            Route::put('portfolio/items', [SettingsPortfolioController::class, 'updateItems'])->middleware('throttle:60,10');
            Route::get('portfolio/preview', [SettingsPortfolioController::class, 'preview']);

            Route::get('accessibility', [SettingsAccessibilityController::class, 'show']);
            Route::put('accessibility', [SettingsAccessibilityController::class, 'update']);

            Route::get('aliases', [SettingsAliasesController::class, 'index']);
            Route::post('aliases', [SettingsAliasesController::class, 'store'])->middleware('throttle:10,60');
            Route::delete('aliases/{id}', [SettingsAliasesController::class, 'destroy'])->whereNumber('id');

            Route::get('migration', [SettingsMigrationController::class, 'show']);
            Route::post('migration', [SettingsMigrationController::class, 'store'])->middleware('throttle:5,60');

            Route::get('parental-controls', [SettingsParentalControlsController::class, 'index']);
            Route::post('parental-controls', [SettingsParentalControlsController::class, 'store'])->middleware('throttle:10,60');
            Route::get('parental-controls/{id}', [SettingsParentalControlsController::class, 'show'])->whereNumber('id');
            Route::put('parental-controls/{id}', [SettingsParentalControlsController::class, 'update'])->whereNumber('id')->middleware('throttle:30,10');
            Route::delete('parental-controls/{id}/invite', [SettingsParentalControlsController::class, 'cancelInvite'])->whereNumber('id');
            Route::post('parental-controls/{id}/stop', [SettingsParentalControlsController::class, 'stopManaging'])->whereNumber('id')->middleware('throttle:10,60');

            Route::post('export/{type}', [SettingsExportController::class, 'download'])
                ->whereIn('type', SettingsExportController::TYPES)
                ->middleware('throttle:20,60');
        });

        Route::get('statuses/{id}/collections', [CollectionsController::class, 'statusCollections'])->middleware($middleware)->whereNumber('id');
        Route::post('statuses/{id}/collections', [CollectionsController::class, 'updateStatusCollections'])->middleware($middleware)->whereNumber('id');
        Route::get('statuses/{id}/collected_by', [CollectionsController::class, 'collectedBy'])->middleware($middleware)->whereNumber('id');
        Route::delete('statuses/{id}/collected_by', [CollectionsController::class, 'removeFromAllCollections'])->middleware($middleware)->whereNumber('id');
        Route::delete('statuses/{id}/collected_by/{collectionId}', [CollectionsController::class, 'removeFromCollection'])->middleware($middleware)->whereNumber(['id', 'collectionId']);
    });

    Route::prefix('v2.1')->group(function () use ($middleware) {
        Route::get('config', [ApiV2Dot1Controller::class, 'getConfig']);

        Route::get('account/timeline/settings', [ApiV2Dot1Controller::class, 'accountTimelineSettings'])->middleware($middleware);
        Route::post('account/timeline/settings', [ApiV2Dot1Controller::class, 'updateAccountTimelineSettings'])->middleware($middleware);
        Route::post('account/remove/permanent', [ApiV2Dot1Controller::class, 'accountPermanentDelete'])->middleware($middleware);
        Route::get('search', [SearchV2Dot1Controller::class, 'index'])->middleware($middleware);
    });

    Route::prefix('admin')->group(function () use ($middleware) {
        Route::post('moderate/post/{id}', [ApiV1Dot1Controller::class, 'moderatePost'])->middleware($middleware);
        Route::get('supported', [AdminApiController::class, 'supported'])->middleware($middleware);
        Route::get('stats', [AdminApiController::class, 'getStats'])->middleware($middleware);

        Route::get('autospam/list', [AdminApiController::class, 'autospam'])->middleware($middleware);
        Route::post('autospam/handle', [AdminApiController::class, 'autospamHandle'])->middleware($middleware);
        Route::get('mod-reports/list', [AdminApiController::class, 'modReports'])->middleware($middleware);
        Route::post('mod-reports/handle', [AdminApiController::class, 'modReportHandle'])->middleware($middleware);
        Route::get('config', [AdminApiController::class, 'getConfiguration'])->middleware($middleware);
        Route::post('config/update', [AdminApiController::class, 'updateConfiguration'])->middleware($middleware);
        Route::get('users/list', [AdminApiController::class, 'getUsers'])->middleware($middleware);
        Route::get('users/get', [AdminApiController::class, 'getUser'])->middleware($middleware);
        Route::post('users/action', [AdminApiController::class, 'userAdminAction'])->middleware($middleware);
        Route::get('instances/list', [AdminApiController::class, 'instances'])->middleware($middleware);
        Route::get('instances/get', [AdminApiController::class, 'getInstance'])->middleware($middleware);
        Route::post('instances/moderate', [AdminApiController::class, 'moderateInstance'])->middleware($middleware);
        Route::post('instances/refresh-stats', [AdminApiController::class, 'refreshInstanceStats'])->middleware($middleware);
        Route::post('instances/delivery-reset', [AdminApiController::class, 'resetInstanceDelivery'])->middleware($middleware);
        Route::get('instance/stats', [AdminApiController::class, 'getAllStats'])->middleware($middleware);
        Route::get('posts/list', [AdminApiController::class, 'getPosts'])->middleware($middleware);
        Route::get('posts/get', [AdminApiController::class, 'getPost'])->middleware($middleware);
        Route::get('profiles/list', [AdminApiController::class, 'getProfiles'])->middleware($middleware);
        Route::get('profiles/get', [AdminApiController::class, 'getProfile'])->middleware($middleware);
        Route::post('profiles/moderate', [AdminApiController::class, 'moderateProfile'])->middleware($middleware);
    });

    Route::prefix('landing/v1')->group(function () {
        Route::get('directory', [LandingController::class, 'getDirectoryApi']);
    });

    Route::prefix('pixelfed')->group(function () use ($middleware) {
        Route::prefix('v1')->group(function () use ($middleware) {
            Route::post('report', [ApiV1Dot1Controller::class, 'report'])->middleware($middleware);

            Route::prefix('accounts')->group(function () use ($middleware) {
                Route::get('timelines/home', [ApiV1Controller::class, 'timelineHome'])->middleware($middleware);
                Route::delete('avatar', [ApiV1Dot1Controller::class, 'deleteAvatar'])->middleware($middleware);
                Route::get('{id}/posts', [ApiV1Dot1Controller::class, 'accountPosts'])->middleware($middleware);
                Route::post('change-password', [ApiV1Dot1Controller::class, 'accountChangePassword'])->middleware($middleware);
                Route::get('login-activity', [ApiV1Dot1Controller::class, 'accountLoginActivity'])->middleware($middleware);
                Route::get('two-factor', [ApiV1Dot1Controller::class, 'accountTwoFactor'])->middleware($middleware);
                Route::get('emails-from-pixelfed', [ApiV1Dot1Controller::class, 'accountEmailsFromPixelfed'])->middleware($middleware);
                Route::get('apps-and-applications', [ApiV1Dot1Controller::class, 'accountApps'])->middleware($middleware);
            });

            Route::prefix('archive')->group(function () use ($middleware) {
                Route::post('add/{id}', [ApiV1Dot1Controller::class, 'archive'])->middleware($middleware);
                Route::post('remove/{id}', [ApiV1Dot1Controller::class, 'unarchive'])->middleware($middleware);
                Route::get('list', [ApiV1Dot1Controller::class, 'archivedPosts'])->middleware($middleware);
            });

            Route::prefix('collections')->group(function () use ($middleware) {
                Route::get('accounts/{id}', [CollectionController::class, 'getUserCollections'])->middleware($middleware);
                Route::get('items/{id}', [CollectionController::class, 'getItems'])->middleware($middleware);
                Route::get('view/{id}', [CollectionController::class, 'getCollection'])->middleware($middleware);
                Route::post('add', [CollectionController::class, 'storeId'])->middleware($middleware);
                Route::post('update/{id}', [CollectionController::class, 'store'])->middleware($middleware);
                Route::delete('delete/{id}', [CollectionController::class, 'delete'])->middleware($middleware);
                Route::post('remove', [CollectionController::class, 'deleteId'])->middleware($middleware);
                Route::get('self', [CollectionController::class, 'getSelfCollections'])->middleware($middleware);
            });

            Route::prefix('compose')->group(function () use ($middleware) {
                Route::get('search/location', [ComposeController::class, 'searchLocation'])->middleware($middleware);
                Route::get('settings', [ComposeController::class, 'composeSettings'])->middleware($middleware);
            });

            Route::prefix('direct')->group(function () use ($middleware) {
                Route::get('thread', [DirectMessageController::class, 'thread'])->middleware($middleware);
                Route::post('thread/send', [DirectMessageController::class, 'create'])->middleware($middleware);
                Route::delete('thread/message', [DirectMessageController::class, 'delete'])->middleware($middleware);
                Route::post('thread/mute', [DirectMessageController::class, 'mute'])->middleware($middleware);
                Route::post('thread/unmute', [DirectMessageController::class, 'unmute'])->middleware($middleware);
                Route::post('thread/media', [DirectMessageController::class, 'mediaUpload'])->middleware($middleware);
                Route::post('thread/read', [DirectMessageController::class, 'read'])->middleware($middleware);
                Route::post('lookup', [DirectMessageController::class, 'composeLookup'])->middleware($middleware);
            });

            Route::prefix('discover')->group(function () use ($middleware) {
                Route::get('accounts/popular', [ApiV1Controller::class, 'discoverAccountsPopular'])->middleware($middleware);
                Route::get('posts/trending', [DiscoverController::class, 'trendingApi'])->middleware($middleware);
                Route::get('posts/hashtags', [DiscoverController::class, 'trendingHashtags'])->middleware($middleware);
            });

            Route::prefix('directory')->group(function () {
                Route::get('listing', [PixelfedDirectoryController::class, 'get']);
            });

            Route::prefix('places')->group(function () use ($middleware) {
                Route::get('posts/{id}/{slug}', [ApiV1Dot1Controller::class, 'placesById'])->middleware($middleware);
            });

            Route::get('web/settings', [ApiV1Dot1Controller::class, 'getWebSettings'])->middleware($middleware);
            Route::post('web/settings', [ApiV1Dot1Controller::class, 'setWebSettings'])->middleware($middleware);
            Route::get('app/settings', [UserAppSettingsController::class, 'get'])->middleware($middleware);
            Route::post('app/settings', [UserAppSettingsController::class, 'store'])->middleware($middleware);

            Route::prefix('stories')->group(function () use ($middleware) {
                Route::get('carousel', [StoryApiV1Controller::class, 'carousel'])->middleware($middleware);
                Route::get('self-carousel', [StoryApiV1Controller::class, 'selfCarousel'])->middleware($middleware);
                Route::post('add', [StoryApiV1Controller::class, 'add'])->middleware($middleware);
                Route::post('publish', [StoryApiV1Controller::class, 'publish'])->middleware($middleware);
                Route::post('seen', [StoryApiV1Controller::class, 'viewed'])->middleware($middleware);
                Route::post('self-expire/{id}', [StoryApiV1Controller::class, 'delete'])->middleware($middleware);
                Route::post('comment', [StoryApiV1Controller::class, 'comment'])->middleware($middleware);
                Route::get('viewers', [StoryApiV1Controller::class, 'viewers'])->middleware($middleware);
            });
        });
    });
});
