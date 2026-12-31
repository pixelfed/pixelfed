import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import { sessionQuery } from '@/api/session'
import { adminSessionQuery } from '@/composables/useAdmin'
import AppShell from '@/layouts/AppShell.vue'
import { redirectToLogin } from '@/lib/auth'
import { appConfig, pageTitle } from '@/lib/config'
import { queryClient } from '@/lib/queryClient'

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    component: AppShell,
    children: [
      {
        path: '',
        name: 'home',
        components: {
          default: () => import('@/pages/HomePage.vue'),
          aside: () => import('@/components/HomeAside.vue'),
        },
        meta: { guestLanding: true },
      },
      {
        path: '@:username',
        name: 'profile',
        component: () => import('@/pages/profile/show.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'p/:username/:id',
        name: 'post',
        component: () => import('@/pages/post/show.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'search',
        name: 'search',
        component: () => import('@/pages/search/index.vue'),
        meta: { requiresAuth: true, wide: true, title: 'Search' },
      },
      {
        path: 'discover',
        name: 'discover',
        component: () => import('@/pages/discover/index.vue'),
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'tags/:name',
        name: 'tag',
        component: () => import('@/pages/tags/show.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'c/:id',
        name: 'collection',
        component: () => import('@/pages/collections/show.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'kits',
        name: 'starterKits',
        component: () => import('@/pages/kits/index.vue'),
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'kits/:id(\\d+)',
        name: 'starterKit',
        component: () => import('@/pages/kits/show.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'i/kits/open',
        name: 'openStarterKit',
        component: () => import('@/pages/kits/open.vue'),
        meta: { requiresAuth: true, title: 'Starter kit' },
      },
      {
        path: 'groups',
        name: 'groups',
        component: () => import('@/pages/groups/index.vue'),
        props: { tab: 'start' },
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'groups/discover',
        name: 'groupsDiscover',
        component: () => import('@/pages/groups/index.vue'),
        props: { tab: 'discover' },
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'groups/yours',
        name: 'groupsYours',
        component: () => import('@/pages/groups/index.vue'),
        props: { tab: 'yours' },
        meta: { requiresAuth: true, wide: true, title: '' },
      },
      {
        path: 'groups/feed',
        name: 'groupsFeed',
        component: () => import('@/pages/groups/index.vue'),
        props: { tab: 'feed' },
        meta: { requiresAuth: true, wide: true, title: '' },
      },
      {
        path: 'groups/invites',
        name: 'groupsInvites',
        redirect: { name: 'groupsNotifications' },
      },
      {
        path: 'groups/notifications',
        name: 'groupsNotifications',
        component: () => import('@/pages/groups/index.vue'),
        props: { tab: 'notifications' },
        meta: { requiresAuth: true, wide: true, title: '' },
      },
      {
        path: 'groups/preferences',
        name: 'groupsPreferences',
        component: () => import('@/pages/groups/preferences.vue'),
        meta: { requiresAuth: true, title: '' },
      },
      {
        path: 'groups/:legacy(home|joins|search)',
        redirect: { name: 'groups' },
      },
      {
        path: 'groups/create',
        name: 'groupsCreate',
        component: () => import('@/pages/groups/create.vue'),
        meta: { requiresAuth: true, wide: true, title: '' },
      },
      {
        path: 'groups/topics/:slug([a-z0-9-]+)',
        name: 'groupsTopic',
        component: () => import('@/pages/groups/browse.vue'),
        props: (route) => ({ mode: 'topic', slug: route.params.slug }),
        meta: { guestStandalone: true, title: '' },
      },
      {
        path: 'groups/growing',
        name: 'groupsGrowing',
        component: () => import('@/pages/groups/browse.vue'),
        props: { mode: 'growing' },
        meta: { guestStandalone: true, title: '' },
      },
      {
        path: 'groups/recent',
        name: 'groupsRecent',
        component: () => import('@/pages/groups/browse.vue'),
        props: { mode: 'recent' },
        meta: { guestStandalone: true, title: '' },
      },
      {
        path: 'groups/lookup',
        name: 'groupLookup',
        component: () => import('@/pages/groups/lookup.vue'),
        meta: { title: '' },
      },
      {
        path: 'groups/:id(\\d+)',
        name: 'group',
        component: () => import('@/pages/groups/show.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'groups/:id(\\d+)/:tab(media|topics|members|about)',
        name: 'groupTab',
        component: () => import('@/pages/groups/show.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'groups/:id(\\d+)/topics/:tag',
        name: 'groupTopic',
        component: () => import('@/pages/groups/show.vue'),
        props: (route) => ({ id: route.params.id, tab: 'topics', tag: route.params.tag }),
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'groups/:id(\\d+)/search',
        name: 'groupSearch',
        component: () => import('@/pages/groups/search.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'groups/:id(\\d+)/settings/:section(general|membership|members|reports|blocked|limits|activity|delete)?',
        name: 'groupSettings',
        component: () => import('@/pages/groups/settings.vue'),
        props: (route) => ({ id: route.params.id, section: route.params.section || 'general' }),
        meta: { requiresAuth: true, wide: true, title: '' },
      },
      {
        path: 'groups/:id(\\d+)/p/:postId(\\d+)',
        name: 'groupPost',
        component: () => import('@/pages/groups/post.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'groups/:id(\\d+)/:legacy(user|un|username)/:pid',
        redirect: (to) => ({ name: 'groupTab', params: { id: to.params.id, tab: 'members' } }),
      },
      {
        path: 'bookmarks',
        name: 'bookmarks',
        component: () => import('@/pages/bookmarks/index.vue'),
        meta: { requiresAuth: true, wide: true, title: '' },
      },
      {
        path: 'i/archive',
        name: 'archive',
        component: () => import('@/pages/archive/index.vue'),
        meta: { requiresAuth: true, wide: true, title: 'Archive' },
      },
      {
        path: 'i/circles',
        name: 'circles',
        component: () => import('@/pages/circles/index.vue'),
        meta: { requiresAuth: true, wide: true, title: 'Circles' },
      },
      {
        path: 'notifications',
        name: 'notifications',
        component: () => import('@/pages/notifications/index.vue'),
        meta: { requiresAuth: true, wide: true, title: 'Notifications' },
      },
      {
        path: 'settings',
        meta: { requiresAuth: true, wide: true },
        children: [
          {
            path: '',
            name: 'settings',
            component: () => import('@/pages/settings/index.vue'),
            meta: { title: 'Settings' },
          },
          {
            path: 'account',
            name: 'settingsAccount',
            component: () => import('@/pages/settings/account.vue'),
            meta: { title: 'Account' },
          },
          {
            path: 'account/language',
            name: 'settingsLanguage',
            component: () => import('@/pages/settings/language.vue'),
            meta: { title: 'Language' },
          },
          {
            path: 'profile',
            name: 'settingsProfile',
            component: () => import('@/pages/settings/group.vue'),
            props: { group: 'Profile' },
            meta: { title: 'Profile' },
          },
          {
            path: 'profile/edit',
            name: 'settingsEditProfile',
            component: () => import('@/pages/settings/profile-edit.vue'),
            meta: { title: 'Edit profile' },
          },
          {
            path: 'profile/edit/links',
            name: 'settingsLinks',
            component: () => import('@/pages/settings/links.vue'),
            meta: { title: 'Links' },
          },
          {
            path: 'privacy-and-safety',
            name: 'settingsPrivacySafety',
            component: () => import('@/pages/settings/group.vue'),
            props: { group: 'Privacy and safety' },
            meta: { title: 'Privacy and safety' },
          },
          {
            path: 'blocked-and-muted',
            name: 'settingsBlockedMuted',
            component: () => import('@/pages/settings/blocked-and-muted.vue'),
            meta: { title: 'Blocked and muted' },
          },
          {
            path: 'feeds-and-media',
            name: 'settingsFeedsMedia',
            component: () => import('@/pages/settings/group.vue'),
            props: { group: 'Feeds and media' },
            meta: { title: 'Feeds and media' },
          },
          {
            path: 'apps-and-data',
            name: 'settingsAppsData',
            component: () => import('@/pages/settings/group.vue'),
            props: { group: 'Apps and data' },
            meta: { title: 'Apps and data' },
          },
          {
            path: 'email',
            name: 'settingsEmail',
            component: () => import('@/pages/settings/email.vue'),
            meta: { title: 'Email' },
          },
          {
            path: 'password',
            name: 'settingsPassword',
            component: () => import('@/pages/settings/password.vue'),
            meta: { title: 'Password' },
          },
          {
            path: 'privacy',
            name: 'settingsPrivacy',
            component: () => import('@/pages/settings/privacy.vue'),
            meta: { title: 'Privacy' },
          },
          {
            path: 'privacy/muted',
            name: 'settingsMuted',
            component: () => import('@/pages/settings/privacy/muted.vue'),
            meta: { title: 'Muted accounts' },
          },
          {
            path: 'privacy/blocked',
            name: 'settingsBlocked',
            component: () => import('@/pages/settings/privacy/blocked.vue'),
            meta: { title: 'Blocked accounts' },
          },
          {
            path: 'privacy/domains',
            name: 'settingsDomainBlocks',
            component: () => import('@/pages/settings/privacy/domains.vue'),
            meta: { title: 'Blocked servers' },
          },
          {
            path: 'privacy/featured',
            name: 'settingsFeatured',
            component: () => import('@/pages/settings/privacy/featured.vue'),
            meta: { title: 'Featured collections' },
          },
          {
            path: 'privacy/quotes',
            name: 'settingsQuotes',
            component: () => import('@/pages/settings/privacy/quotes.vue'),
            meta: { title: 'Quotes of your posts' },
          },
          {
            path: 'privacy/comment-blocks',
            name: 'settingsCommentBlocks',
            component: () => import('@/pages/settings/privacy/comment-blocks.vue'),
            meta: { title: 'Blocked from commenting' },
          },
          {
            path: 'security',
            name: 'settingsSecurity',
            component: () => import('@/pages/settings/security.vue'),
            meta: { title: 'Security' },
          },
          {
            path: 'security/sessions',
            name: 'settingsSessions',
            component: () => import('@/pages/settings/security/sessions.vue'),
            meta: { title: "Where you're signed in" },
          },
          {
            path: 'security/activity',
            name: 'settingsActivity',
            component: () => import('@/pages/settings/security/activity.vue'),
            meta: { title: 'Account activity' },
          },
          {
            path: 'security/two-factor',
            name: 'settingsTwoFactor',
            component: () => import('@/pages/settings/security/two-factor.vue'),
            meta: { title: 'Two-factor authentication' },
          },
          {
            path: 'notifications',
            name: 'settingsNotifications',
            component: () => import('@/pages/settings/notifications.vue'),
            meta: { title: 'Notifications' },
          },
          {
            path: 'notifications/groups',
            name: 'settingsGroupNotifications',
            component: () => import('@/pages/settings/groupNotifications.vue'),
            meta: { title: 'Group notifications' },
          },
          {
            path: 'media',
            name: 'settingsMedia',
            component: () => import('@/pages/settings/media.vue'),
            meta: { title: 'Media' },
          },
          {
            path: 'profile-layout',
            name: 'settingsProfileLayout',
            component: () => import('@/pages/settings/profile-layout.vue'),
            meta: { title: 'Profile layout', full: true },
          },
          {
            path: 'portfolio',
            name: 'settingsPortfolio',
            component: () => import('@/pages/settings/portfolio.vue'),
            meta: { title: 'Portfolio', full: true },
          },
          {
            path: 'filters',
            name: 'settingsFilters',
            component: () => import('@/pages/settings/filters.vue'),
            meta: { title: 'Filters' },
          },
          {
            path: 'timeline',
            name: 'settingsTimelines',
            component: () => import('@/pages/settings/timelines.vue'),
            meta: { title: 'Timelines' },
          },
          {
            path: 'discover',
            name: 'settingsDiscover',
            component: () => import('@/pages/settings/discover.vue'),
            meta: { title: 'Discover' },
          },
          {
            path: 'relationships',
            name: 'settingsRelationships',
            component: () => import('@/pages/settings/relationships.vue'),
            meta: { title: 'Relationships' },
          },
          {
            path: 'accessibility',
            name: 'settingsAccessibility',
            component: () => import('@/pages/settings/accessibility.vue'),
            meta: { title: 'Accessibility' },
          },
          {
            path: 'accessibility/alt-text',
            name: 'settingsAltText',
            component: () => import('@/pages/settings/alt-text.vue'),
            meta: { title: 'Alt text' },
          },
          {
            path: 'translation',
            name: 'settingsTranslation',
            component: () => import('@/pages/settings/translation.vue'),
            meta: { title: 'Translation' },
          },
          {
            path: 'applications',
            name: 'settingsApplications',
            component: () => import('@/pages/settings/applications.vue'),
            meta: { title: 'Applications' },
          },
          {
            path: 'import',
            name: 'settingsImport',
            component: () => import('@/pages/settings/import.vue'),
            meta: { title: 'Import' },
          },
          {
            path: 'data-export',
            name: 'settingsExport',
            component: () => import('@/pages/settings/export.vue'),
            meta: { title: 'Export' },
          },
          {
            path: 'aliases',
            name: 'settingsAliases',
            component: () => import('@/pages/settings/aliases.vue'),
            meta: { title: 'Account aliases' },
          },
          {
            path: 'migration',
            name: 'settingsMigration',
            component: () => import('@/pages/settings/migration.vue'),
            meta: { title: 'Move account' },
          },
          {
            path: 'parental-controls',
            name: 'settingsParental',
            component: () => import('@/pages/settings/parental/index.vue'),
            meta: { title: 'Parental controls' },
          },
          {
            path: 'parental-controls/add',
            name: 'settingsParentalAdd',
            component: () => import('@/pages/settings/parental/add.vue'),
            meta: { title: 'Add a child' },
          },
          {
            path: 'parental-controls/manage/:id(\\d+)',
            name: 'settingsParentalManage',
            component: () => import('@/pages/settings/parental/manage.vue'),
            meta: { title: 'Child account' },
          },
          {
            path: 'developers',
            name: 'settingsDevelopers',
            component: () => import('@/pages/settings/developers.vue'),
            meta: { title: 'Developers' },
          },
        ],
      },
      {
        path: 'site/about',
        name: 'about',
        component: () => import('@/pages/site/about.vue'),
        meta: { wide: true, guestStandalone: true, title: 'About' },
      },
      {
        path: 'site/terms',
        name: 'terms',
        component: () => import('@/pages/site/legal.vue'),
        props: { page: 'terms' },
        meta: { wide: true, guestStandalone: true, title: 'Terms of use' },
      },
      {
        path: 'site/privacy',
        name: 'privacy',
        component: () => import('@/pages/site/legal.vue'),
        props: { page: 'privacy' },
        meta: { wide: true, guestStandalone: true, title: 'Privacy policy' },
      },
      {
        path: 'site/kb/community-guidelines',
        name: 'communityGuidelines',
        component: () => import('@/pages/site/legal.vue'),
        props: { page: 'community-guidelines' },
        meta: { wide: true, guestStandalone: true, title: 'Community guidelines' },
      },
      {
        path: 'site/legal-notice',
        name: 'legalNotice',
        component: () => import('@/pages/site/legal.vue'),
        props: { page: 'legal-notice' },
        meta: { wide: true, guestStandalone: true, title: 'Legal notice' },
      },
      {
        path: 'site/newsroom',
        name: 'newsroom',
        component: () => import('@/pages/site/newsroom/index.vue'),
        meta: { wide: true, guestStandalone: true, title: 'Newsroom' },
      },
      {
        path: 'site/newsroom/:year(\\d{4})/:month(\\d{1,2})/:slug',
        name: 'newsroomPost',
        component: () => import('@/pages/site/newsroom/post.vue'),
        props: true,
        meta: { wide: true, guestStandalone: true, title: '' },
      },
      {
        path: 'compose',
        name: 'compose',
        component: () => import('@/pages/compose/index.vue'),
        meta: { requiresAuth: true, wide: true, title: 'New post' },
      },
      {
        path: 'stories/:username',
        name: 'stories',
        component: () => import('@/pages/stories/show.vue'),
        props: true,
        meta: { requiresAuth: true, title: 'Stories' },
      },
      {
        path: 'i/rs/:id(\\d+)',
        name: 'remoteStories',
        component: () => import('@/pages/stories/show.vue'),
        props: true,
        meta: { requiresAuth: true, title: 'Stories' },
      },
      {
        path: 'i/stories/new',
        name: 'storyNew',
        component: () => import('@/pages/stories/new.vue'),
        meta: { requiresAuth: true, title: 'New story' },
      },
      {
        path: 'discover/places/:id(\\d+)/:slug',
        name: 'place',
        component: () => import('@/pages/places/show.vue'),
        props: true,
        meta: { requiresAuth: true, wide: true, title: '' },
      },
      {
        path: 'messages/:id?',
        name: 'messages',
        component: () => import('@/pages/messages/index.vue'),
        props: true,
        meta: { requiresAuth: true, full: true, title: 'Messages' },
      },
    ],
  },
  {
    path: '/i/admin/settings/landing-preview',
    name: 'adminLandingPreview',
    component: () => import('@/pages/admin/landing-preview.vue'),
    meta: { requiresAuth: true, admin: true, adminArea: 'settings', title: 'Landing page preview' },
  },
  {
    path: '/i/admin',
    component: () => import('@/layouts/AdminLayout.vue'),
    meta: { requiresAuth: true, admin: true },
    children: [
      { path: '', redirect: { name: 'adminOverview' } },
      {
        path: 'dashboard',
        name: 'adminOverview',
        component: () => import('@/pages/admin/overview.vue'),
        meta: { title: 'Overview' },
      },
      {
        path: 'reports',
        name: 'adminReports',
        component: () => import('@/pages/admin/reports.vue'),
        meta: { title: 'Reports', adminArea: 'reports' },
      },
      {
        path: 'autospam',
        name: 'adminAutospam',
        component: () => import('@/pages/admin/autospam.vue'),
        meta: { title: 'Autospam', adminArea: 'autospam' },
      },
      {
        path: 'appeals',
        name: 'adminAppeals',
        component: () => import('@/pages/admin/appeals.vue'),
        meta: { title: 'Appeals', adminArea: 'appeals' },
      },
      {
        path: 'messages',
        name: 'adminMessages',
        component: () => import('@/pages/admin/messages.vue'),
        meta: { title: 'Messages', adminArea: 'messages' },
      },
      {
        path: 'users',
        name: 'adminUsers',
        component: () => import('@/pages/admin/users.vue'),
        meta: { title: 'Users', adminArea: 'users.view' },
      },
      {
        path: 'users/remote/:id(\\d+)/content',
        name: 'adminRemoteAccountContent',
        component: () => import('@/pages/admin/account-content.vue'),
        meta: { title: 'Account content', adminArea: 'users.view', adminNav: 'users' },
      },
      {
        path: 'users/remote/:id(\\d+)',
        name: 'adminRemoteAccount',
        component: () => import('@/pages/admin/remote-account.vue'),
        meta: { title: 'Remote account', adminArea: 'users.view', adminNav: 'users' },
      },
      {
        path: 'users/:id(\\d+)/content',
        name: 'adminUserContent',
        component: () => import('@/pages/admin/account-content.vue'),
        meta: { title: 'Account content', adminArea: 'users.view', adminNav: 'users' },
      },
      {
        path: 'users/:id(\\d+)',
        name: 'adminUser',
        component: () => import('@/pages/admin/user.vue'),
        meta: { title: 'User', adminArea: 'users.view', adminNav: 'users' },
      },
      {
        path: 'networks',
        name: 'adminNetworks',
        component: () => import('@/pages/admin/networks.vue'),
        meta: { title: 'Networks', adminArea: 'users.view' },
      },
      {
        path: 'networks/:asn(\\d+)',
        name: 'adminNetwork',
        component: () => import('@/pages/admin/network.vue'),
        meta: { title: 'Network', adminArea: 'users.view', adminNav: 'networks' },
      },
      {
        path: 'roles',
        name: 'adminRoles',
        component: () => import('@/pages/admin/roles.vue'),
        meta: { title: 'Roles', adminArea: 'roles' },
      },
      {
        path: 'onboarding',
        name: 'adminOnboarding',
        component: () => import('@/pages/admin/onboarding.vue'),
        meta: { title: 'Onboarding', adminArea: 'onboarding' },
      },
      {
        path: 'invites',
        name: 'adminInvites',
        component: () => import('@/pages/admin/invites.vue'),
        meta: { title: 'Invites', adminArea: 'settings', adminNav: 'invites' },
      },
      {
        path: 'signups',
        name: 'adminSignups',
        component: () => import('@/pages/admin/signups.vue'),
        meta: { title: 'Signup protection', adminArea: 'signups' },
      },
      {
        path: 'ip-data',
        name: 'adminIpData',
        component: () => import('@/pages/admin/ip-data.vue'),
        meta: { title: 'IP data', adminArea: 'ip_data', adminNav: 'networks' },
      },
      {
        path: 'posts',
        name: 'adminPosts',
        component: () => import('@/pages/admin/posts.vue'),
        meta: { title: 'Posts', adminArea: 'posts' },
      },
      {
        path: 'stories',
        name: 'adminStories',
        component: () => import('@/pages/admin/stories.vue'),
        meta: { title: 'Stories', adminArea: 'stories' },
      },
      {
        path: 'groups',
        name: 'adminGroups',
        component: () => import('@/pages/admin/groups.vue'),
        meta: { title: 'Groups', adminArea: 'groups' },
      },
      {
        path: 'starter-kits',
        name: 'adminKits',
        component: () => import('@/pages/admin/kits.vue'),
        meta: { title: 'Starter kits', adminArea: 'kits' },
      },
      {
        path: 'servers',
        name: 'adminServers',
        component: () => import('@/pages/admin/servers.vue'),
        meta: { title: 'Servers', adminArea: 'servers' },
      },
      {
        path: 'servers/:domain',
        name: 'adminServer',
        component: () => import('@/pages/admin/server.vue'),
        meta: { title: 'Server', adminArea: 'servers', adminNav: 'servers' },
      },
      {
        path: 'settings/:section(general|landing|branding|appearance|registration|media|federation|moderation|email|storage|advanced)?',
        name: 'adminSettings',
        component: () => import('@/pages/admin/settings.vue'),
        meta: { title: 'Settings', adminArea: 'settings' },
        beforeEnter: (to) =>
          !to.params.section && typeof to.query.section === 'string'
            ? { path: `/i/admin/settings/${to.query.section}`, replace: true }
            : true,
      },
      {
        path: 'queues',
        name: 'adminQueues',
        component: () => import('@/pages/admin/queues.vue'),
        meta: { title: 'Queues', adminArea: 'queues' },
      },
      {
        path: 'diagnostics',
        name: 'adminDiagnostics',
        component: () => import('@/pages/admin/diagnostics.vue'),
        meta: { title: 'Diagnostics', adminArea: 'diagnostics' },
      },
      {
        path: 'apps',
        name: 'adminApps',
        component: () => import('@/pages/admin/apps.vue'),
        meta: { title: 'Apps', adminArea: 'apps' },
      },
      {
        path: 'pages',
        name: 'adminPages',
        component: () => import('@/pages/admin/pages.vue'),
        meta: { title: 'Pages', adminArea: 'pages' },
      },
      {
        path: 'newsroom',
        name: 'adminNewsroom',
        component: () => import('@/pages/admin/newsroom.vue'),
        meta: { title: 'Newsroom', adminArea: 'newsroom' },
      },
      {
        path: 'delivery',
        name: 'adminDelivery',
        component: () => import('@/pages/admin/delivery.vue'),
        meta: { title: 'Delivery', adminArea: 'delivery' },
      },
      {
        path: 'directory',
        name: 'adminDirectory',
        component: () => import('@/pages/admin/directory.vue'),
        meta: { title: 'Directory', adminArea: 'directory' },
      },
      {
        path: 'hashtags',
        name: 'adminHashtags',
        component: () => import('@/pages/admin/hashtags.vue'),
        meta: { title: 'Hashtags', adminArea: 'hashtags' },
      },
      {
        path: 'places',
        name: 'adminPlaces',
        component: () => import('@/pages/admin/places.vue'),
        meta: { title: 'Places', adminArea: 'places' },
      },
      {
        path: 'discover',
        name: 'adminDiscover',
        component: () => import('@/pages/admin/discover.vue'),
        meta: { title: 'Discover', adminArea: 'discover' },
      },
      {
        path: 'discover/removed',
        name: 'adminDiscoverRemoved',
        component: () => import('@/pages/admin/discover-removed.vue'),
        meta: { title: 'Removed from Discover', adminArea: 'discover', adminNav: 'discover' },
      },
      {
        path: 'emoji',
        name: 'adminEmoji',
        component: () => import('@/pages/admin/emoji.vue'),
        meta: { title: 'Custom emoji', adminArea: 'emoji' },
      },
    ],
  },
  {
    path: '/auth/mastodon/start',
    name: 'mastodonStart',
    component: () => import('@/pages/auth/mastodon-start.vue'),
    meta: { guestOnly: true, title: 'Sign in with Mastodon' },
  },
  {
    path: '/auth/mastodon/getting-started',
    name: 'mastodonOnboarding',
    component: () => import('@/pages/auth/mastodon-onboarding.vue'),
    meta: { guestOnly: true, title: 'Sign in with Mastodon' },
  },
  {
    path: '/i/welcome',
    name: 'welcome',
    component: () => import('@/pages/welcome.vue'),
    meta: { requiresAuth: true, title: 'Find people to follow' },
  },
  {
    path: '/i/every-color/:year(\\d{4})?',
    name: 'everyColor',
    component: () => import('@/pages/every-color/index.vue'),
    meta: { requiresAuth: true, title: '' },
  },
  {
    path: '/i/intent/follow',
    name: 'followIntent',
    component: () => import('@/pages/intent/follow.vue'),
    meta: { title: 'Follow' },
  },
  {
    path: '/i/intents/:type(follow|like|announce|create)',
    name: 'activityIntent',
    component: () => import('@/pages/intent/activity.vue'),
    props: true,
    meta: { requiresAuth: true, title: 'Confirm' },
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('@/pages/site/404.vue'),
  },
]

export const router = createRouter({
  history: createWebHistory(appConfig.base),
  routes,
  scrollBehavior(to, from, savedPosition) {
    if (savedPosition) {
      return savedPosition
    }
    if (to.path === from.path && (to.query.comment || from.query.comment)) {
      return false
    }
    return { top: 0 }
  },
})

let welcomePending = appConfig.welcome

router.beforeEach(async (to) => {
  const user = await queryClient.ensureQueryData({ ...sessionQuery, revalidateIfStale: true }).catch(() => null)

  if (to.meta.requiresAuth && !user) {
    redirectToLogin(to.fullPath)
    return false
  }

  if (welcomePending && (to.name === 'home' || to.name === 'welcome')) {
    welcomePending = false
    if (user && to.name === 'home') {
      return { name: 'welcome' }
    }
  }

  if (to.meta.guestOnly && user) {
    return { name: 'home' }
  }

  if (to.meta.admin) {
    const admin = await queryClient.ensureQueryData(adminSessionQuery).catch(() => null)
    if (!admin) {
      return { name: 'home' }
    }
    if (to.meta.adminArea && !admin.areas.includes(to.meta.adminArea)) {
      return { name: 'adminOverview' }
    }
  }

  return true
})

router.afterEach((to) => {
  if (to.meta.admin || to.meta.title === '') {
    return
  }
  document.title = pageTitle(to.meta.title)
})
