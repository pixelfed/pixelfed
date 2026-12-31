import { EMPTY_LANDING, type Landing } from '@/api/instance'
import { deleteJson, getJson, patchJson, postJson, putJson } from '@/lib/http'
import type { LandingDraft } from '@/lib/landingLayouts'
import type {
  AccountContentAction,
  AccountContentBulkResult,
  AccountContentPage,
  AccountContentParams,
  AccountConversationPage,
  AccountMessagesPage,
  AccountMessageUnlockInput,
  AccountScope,
  AdminApp,
  AdminAppAction,
  AdminAppFilter,
  AdminAppSettings,
  AdminAppsPage,
  AdminCounts,
  AdminDiagnostics,
  AdminDiscoverHidden,
  AdminDiscoverOverview,
  AdminDiscoverPreview,
  AdminDiscoverRemoval,
  AdminDiscoverRemovalKind,
  AdminDiscoverRemovalsPage,
  AdminDiscoverSettings,
  AdminEmoji,
  AdminGroup,
  AdminHashtag,
  AdminInvite,
  AdminInvitesPage,
  AdminNetworkDetail,
  AdminOverview,
  AdminPlaceChanges,
  AdminPlaceDetail,
  AdminPlaceSuggestionsPage,
  AdminPlaceTab,
  AdminPlacesPage,
  AdminPostDetail,
  AdminQueuesPage,
  AdminSearchResults,
  AdminSession,
  AdminSettings,
  BrandColorPreview,
  BrandSlot,
  BrandUpdate,
  AdminSitePage,
  AdminStarterKit,
  AdminStory,
  AdminUserDetail,
  AdminUserNote,
  AllowServersResult,
  Appeal,
  AppealStatus,
  AppealsPage,
  ApplicationDetail,
  ApplicationStatus,
  ApplicationsPage,
  AutospamAction,
  AutospamKind,
  AutospamPage,
  AutospamSettings,
  AutospamStats,
  AutospamStatus,
  AutospamWord,
  AutospamWordInput,
  BlockedMedia,
  BlockedMediaInput,
  BlockedMediaPage,
  RemoteAccountAction,
  RemoteAccountDetail,
  RemoteAccountFilter,
  RemoteAccountsPage,
  BlocklistEntry,
  BlocklistImportResult,
  BlocklistPreview,
  ContactMessage,
  DeliveryPage,
  DeliverySettings,
  DirectoryListing,
  DirectoryPage,
  DirectoryPost,
  DiscoverCategory,
  DiscoverCategoryInput,
  EmailChecksPage,
  EmojiFilter,
  EmojiLimits,
  EmojiPage,
  EmojiStorage,
  EmojiStorageAction,
  FeedFilter,
  GroupAction,
  GroupFilter,
  GroupImageStats,
  GroupScope,
  GroupSettings,
  GroupSettingsInput,
  GroupsPage,
  HashtagFilter,
  HashtagFlags,
  HashtagSort,
  HashtagsPage,
  InviteInput,
  IpDataPage,
  IpDataset,
  IpLookup,
  IslandState,
  LandingCreatorRow,
  MemberCapability,
  MemberRole,
  MemberRoleSlug,
  MessageStatus,
  MessagesPage,
  ModeratedFilter,
  ModeratedProfile,
  ModeratedProfileRules,
  ModeratedProfilesPage,
  NetworkCountry,
  NetworkRange,
  NetworksPage,
  NewsroomAction,
  NewsroomInput,
  NewsroomPage,
  NewsroomPost,
  OnboardingStats,
  OnboardingTemplate,
  OnboardingTemplateInput,
  PostAction,
  PostFilter,
  PostsPage,
  RegistrationMode,
  RemoteEmojiList,
  RemoteGroupFilter,
  ReportAction,
  ReportActionResult,
  ReportDetail,
  ReportFilters,
  ReportSource,
  ReportsPage,
  ServerDetail,
  ServerFilter,
  ServerRestrictions,
  ServerUpdate,
  ServersPage,
  SettingsUpdate,
  SignupImportInput,
  SignupImportResult,
  SignupRule,
  SignupRuleCreated,
  SignupRuleFilters,
  SignupRuleInput,
  SignupRulesPage,
  SignupTestResult,
  SitePageKey,
  StaffMember,
  StaffRole,
  StaffRoleInput,
  StaffRoles,
  StarterKitAction,
  StarterKitFilter,
  StarterKitPick,
  StarterKitReports,
  StarterKitSettings,
  StarterKitSettingsInput,
  StarterKitsPage,
  StoriesPage,
  StoryFilter,
  StorySettings,
  SuspendInput,
  UserAction,
  UserBulkAction,
  UserBulkResult,
  UserDetailsInput,
  UserListParams,
  UserSort,
  UsersPage,
} from '@/types/admin'
import type { AnnouncementStyle, SensitiveLabel } from '@/types/pixelfed'

const BASE = '/api/v1.2/admin'

export function fetchAdminSession(): Promise<AdminSession> {
  return getJson<AdminSession>(`${BASE}/session`)
}

export function fetchAdminCounts(): Promise<AdminCounts> {
  return getJson<AdminCounts>(`${BASE}/counts`)
}

export function fetchAdminOverview(): Promise<AdminOverview> {
  return getJson<AdminOverview>(`${BASE}/overview`)
}

export function updateRegistrationMode(status: RegistrationMode): Promise<{ registration: RegistrationMode }> {
  return putJson<{ registration: RegistrationMode }>(`${BASE}/overview/registration`, { status })
}

export function searchAdmin(q: string): Promise<AdminSearchResults> {
  return getJson<AdminSearchResults>(`${BASE}/search`, { params: { q } })
}

export function fetchStaffRoles(): Promise<StaffRoles> {
  return getJson<StaffRoles>(`${BASE}/roles`)
}

export function createStaffRole(input: StaffRoleInput): Promise<StaffRole> {
  return postJson<StaffRole>(`${BASE}/roles`, input)
}

export function updateStaffRole(id: string, input: StaffRoleInput): Promise<StaffRole> {
  return putJson<StaffRole>(`${BASE}/roles/${id}`, input)
}

export function deleteStaffRole(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/roles/${id}`)
}

export function fetchStaffRoleMembers(id: string): Promise<StaffMember[]> {
  return getJson<StaffMember[]>(`${BASE}/roles/${id}/members`)
}

export function addStaffRoleMember(id: string, username: string): Promise<StaffMember> {
  return postJson<StaffMember>(`${BASE}/roles/${id}/members`, { username })
}

export function removeStaffRoleMember(id: string, userId: string): Promise<{ removed: boolean }> {
  return deleteJson<{ removed: boolean }>(`${BASE}/roles/${id}/members/${userId}`)
}

export function fetchReports(filters: ReportFilters, page: number): Promise<ReportsPage> {
  return getJson<ReportsPage>(`${BASE}/reports`, {
    params: {
      status: filters.status,
      source: filters.source,
      ...(filters.reason && filters.source === 'local' ? { reason: filters.reason } : {}),
      page,
    },
  })
}

export function fetchReport(source: ReportSource, id: string): Promise<ReportDetail> {
  return getJson<ReportDetail>(source === 'remote' ? `${BASE}/reports/remote/${id}` : `${BASE}/reports/${id}`)
}

export function actOnReport(source: ReportSource, id: string, action: ReportAction): Promise<ReportActionResult> {
  return postJson<ReportActionResult>(
    source === 'remote' ? `${BASE}/reports/remote/${id}/action` : `${BASE}/reports/${id}/action`,
    { action },
  )
}

export function closeReportsByReporter(id: string): Promise<{ closed: number; reporter: string | null }> {
  return postJson<{ closed: number; reporter: string | null }>(`${BASE}/reports/${id}/close-reporter`)
}

export function fetchReportCleanup(): Promise<{ count: number }> {
  return getJson<{ count: number }>(`${BASE}/reports/cleanup`)
}

export function runReportCleanup(): Promise<{ closed: number }> {
  return postJson<{ closed: number }>(`${BASE}/reports/cleanup`)
}

export function fetchAutospam(status: AutospamStatus, kind: AutospamKind, page: number): Promise<AutospamPage> {
  return getJson<AutospamPage>(`${BASE}/autospam`, { params: { status, kind, page } })
}

export function fetchAutospamStats(): Promise<AutospamStats> {
  return getJson<AutospamStats>(`${BASE}/autospam/stats`)
}

export function actOnAutospam(id: string, action: AutospamAction): Promise<{ ok: boolean; closed: number }> {
  return postJson<{ ok: boolean; closed: number }>(`${BASE}/autospam/${id}/action`, { action })
}

export function trainAutospam(): Promise<{ ok: boolean; examples: number }> {
  return postJson<{ ok: boolean; examples: number }>(`${BASE}/autospam/train`)
}

export function updateAutospamSettings(
  input: Partial<Pick<AutospamSettings, 'enabled' | 'filter'>>,
): Promise<AutospamSettings> {
  return putJson<AutospamSettings>(`${BASE}/autospam/settings`, input)
}

export function fetchAppeals(status: AppealStatus, page: number): Promise<AppealsPage> {
  return getJson<AppealsPage>(`${BASE}/appeals`, { params: { status, page } })
}

export function actOnAppeal(
  id: Appeal['id'],
  action: 'approve' | 'dismiss',
  kind: Appeal['kind'] = 'post',
): Promise<{ ok: boolean; outcome: Appeal['outcome'] }> {
  const path = kind === 'account' ? `appeals/account/${id.replace(/^a/, '')}/action` : `appeals/${id}/action`
  return postJson<{ ok: boolean; outcome: Appeal['outcome'] }>(`${BASE}/${path}`, { action })
}

export function fetchMessages(status: MessageStatus, page: number): Promise<MessagesPage> {
  return getJson<MessagesPage>(`${BASE}/messages`, { params: { status, page } })
}

export function fetchMessage(id: string): Promise<ContactMessage> {
  return getJson<ContactMessage>(`${BASE}/messages/${id}`)
}

export function replyToMessage(id: string, message: string): Promise<ContactMessage> {
  return postJson<ContactMessage>(`${BASE}/messages/${id}/reply`, { message })
}

export function resolveMessage(id: string, resolved: boolean): Promise<ContactMessage> {
  return postJson<ContactMessage>(`${BASE}/messages/${id}/resolve`, { resolved })
}

export function updateMemberRole(slug: MemberRoleSlug, permissions: MemberCapability[]): Promise<MemberRole> {
  return putJson<MemberRole>(`${BASE}/member-roles/${slug}`, { permissions })
}

function userListQuery(params: Omit<UserListParams, 'page'>): Record<string, string> {
  return {
    filter: params.filter,
    ...(params.q ? { q: params.q } : {}),
    ...(params.network ? { network: params.network } : {}),
    ...(params.country ? { country: params.country } : {}),
  }
}

export function fetchUsers(params: UserListParams): Promise<UsersPage> {
  return getJson<UsersPage>(`${BASE}/users`, {
    params: {
      ...userListQuery(params),
      ...(params.sort && params.sort !== 'newest' ? { sort: params.sort } : {}),
      ...(params.perPage && params.perPage !== 25 ? { per_page: params.perPage } : {}),
      page: params.page,
    },
  })
}

export function usersExportUrl(params: Omit<UserListParams, 'page' | 'perPage'>): string {
  return `${BASE}/users/export?${new URLSearchParams(userListQuery(params)).toString()}`
}

export function fetchNetworks(params: {
  range: NetworkRange
  q: string
  page: number
  limit?: number
}): Promise<NetworksPage> {
  return getJson<NetworksPage>(`${BASE}/networks`, {
    params: {
      range: params.range,
      page: params.page,
      ...(params.q ? { q: params.q } : {}),
      ...(params.limit ? { limit: params.limit } : {}),
    },
  })
}

export function fetchNetworkCountries(q: string): Promise<{ data: NetworkCountry[] }> {
  return getJson<{ data: NetworkCountry[] }>(`${BASE}/networks/countries`, { params: q ? { q } : {} })
}

export function fetchNetwork(asn: string): Promise<AdminNetworkDetail> {
  return getJson<AdminNetworkDetail>(`${BASE}/networks/${encodeURIComponent(asn)}`)
}

export function bulkUsers(ids: string[], action: UserBulkAction): Promise<UserBulkResult> {
  return postJson(`${BASE}/users/bulk`, { ids, action })
}

export function fetchUser(id: string): Promise<AdminUserDetail> {
  return getJson<AdminUserDetail>(`${BASE}/users/${id}`)
}

export function actOnUser(
  id: string,
  action: UserAction,
  reason?: string,
  suspend?: SuspendInput,
): Promise<AdminUserDetail> {
  return postJson<AdminUserDetail>(`${BASE}/users/${id}/action`, {
    action,
    ...(reason ? { reason } : {}),
    ...suspend,
  })
}

export function setUserSensitiveProfile(
  id: string,
  input: { labels: SensitiveLabel[]; note: string | null },
): Promise<AdminUserDetail> {
  return putJson<AdminUserDetail>(`${BASE}/users/${id}/sensitive-profile`, input)
}

export function clearUserSensitiveProfile(id: string): Promise<AdminUserDetail> {
  return deleteJson<AdminUserDetail>(`${BASE}/users/${id}/sensitive-profile`)
}

export function messageUser(id: string, message: string): Promise<{ sent: boolean }> {
  return postJson<{ sent: boolean }>(`${BASE}/users/${id}/message`, { message })
}

export function addUserNote(id: string, note: string): Promise<AdminUserNote[]> {
  return postJson<AdminUserNote[]>(`${BASE}/users/${id}/notes`, { note })
}

export function removeUserNote(id: string, noteId: string): Promise<AdminUserNote[]> {
  return deleteJson<AdminUserNote[]>(`${BASE}/users/${id}/notes/${noteId}`)
}

export function updateUserRoles(
  id: string,
  input: { staff_roles?: string[]; is_admin?: boolean },
): Promise<AdminUserDetail> {
  return putJson<AdminUserDetail>(`${BASE}/users/${id}/roles`, input)
}

export function fetchApplications(status: ApplicationStatus, page: number): Promise<ApplicationsPage> {
  return getJson<ApplicationsPage>(`${BASE}/onboarding`, { params: { status, page } })
}

export function fetchApplication(id: string): Promise<ApplicationDetail> {
  return getJson<ApplicationDetail>(`${BASE}/onboarding/${id}`)
}

export function approveApplication(id: string): Promise<ApplicationDetail> {
  return postJson<ApplicationDetail>(`${BASE}/onboarding/${id}/approve`)
}

export function rejectApplication(id: string, notify: boolean): Promise<ApplicationDetail> {
  return postJson<ApplicationDetail>(`${BASE}/onboarding/${id}/reject`, { notify })
}

export function closeExpiredApplications(): Promise<{ closed: number; stats: OnboardingStats }> {
  return postJson<{ closed: number; stats: OnboardingStats }>(`${BASE}/onboarding/close-expired`)
}

export function askApplicant(id: string, message: string): Promise<ApplicationDetail> {
  return postJson<ApplicationDetail>(`${BASE}/onboarding/${id}/message`, { message })
}

export function fetchOnboardingTemplates(): Promise<OnboardingTemplate[]> {
  return getJson<OnboardingTemplate[]>(`${BASE}/onboarding/templates`)
}

export function fetchSignupRules(filters: SignupRuleFilters, page: number): Promise<SignupRulesPage> {
  return getJson<SignupRulesPage>(`${BASE}/signups`, {
    params: { type: filters.type, status: filters.status, page, ...(filters.q ? { q: filters.q } : {}) },
  })
}

export function createSignupRules(input: SignupRuleInput): Promise<SignupRuleCreated> {
  return postJson<SignupRuleCreated>(`${BASE}/signups`, input)
}

export function updateSignupRule(
  id: string,
  input: { is_active?: boolean; block_logins?: boolean; note?: string | null },
): Promise<SignupRule> {
  return patchJson<SignupRule>(`${BASE}/signups/${id}`, input)
}

export function deleteSignupRule(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/signups/${id}`)
}

export function testSignup(input: { ip: string; email: string; username: string }): Promise<SignupTestResult> {
  return postJson<SignupTestResult>(`${BASE}/signups/test`, input)
}

export function signupExportUrl(format: 'json' | 'csv'): string {
  return `${BASE}/signups/export?format=${format}`
}

export function importSignupRules(input: SignupImportInput): Promise<SignupImportResult> {
  return postJson<SignupImportResult>(`${BASE}/signups/import`, input)
}

export function fetchPosts(filter: PostFilter, q: string, maxId: string | null): Promise<PostsPage> {
  return getJson<PostsPage>(`${BASE}/posts`, {
    params: { filter, ...(q ? { q } : {}), ...(maxId ? { max_id: maxId } : {}) },
  })
}

export function fetchPost(id: string): Promise<AdminPostDetail> {
  return getJson<AdminPostDetail>(`${BASE}/posts/${id}`)
}

export function actOnPost(id: string, action: PostAction): Promise<AdminPostDetail | { deleted: true; id: string }> {
  return postJson(`${BASE}/posts/${id}/action`, { action })
}

export function fetchAdminPlaces(
  tab: AdminPlaceTab,
  q: string,
  page: number,
): Promise<AdminPlacesPage | AdminPlaceSuggestionsPage> {
  return getJson<AdminPlacesPage | AdminPlaceSuggestionsPage>(`${BASE}/places`, {
    params: { tab, ...(q ? { q } : {}), ...(page > 1 ? { page } : {}) },
  })
}

export function fetchAdminPlace(id: string): Promise<AdminPlaceDetail> {
  return getJson<AdminPlaceDetail>(`${BASE}/places/${id}`)
}

export function updateAdminPlace(id: string, changes: AdminPlaceChanges): Promise<AdminPlaceDetail> {
  return patchJson<AdminPlaceDetail>(`${BASE}/places/${id}`, changes)
}

export function approveAdminPlace(id: string): Promise<AdminPlaceDetail> {
  return postJson<AdminPlaceDetail>(`${BASE}/places/${id}/approve`)
}

export function hideAdminPlace(id: string): Promise<{ hidden: boolean; id: string; posts: number }> {
  return postJson<{ hidden: boolean; id: string; posts: number }>(`${BASE}/places/${id}/hide`)
}

export function mergeAdminPlace(
  id: string,
  into: string,
): Promise<{ merged: boolean; id: string; into: AdminPlaceDetail; posts: number }> {
  return postJson<{ merged: boolean; id: string; into: AdminPlaceDetail; posts: number }>(
    `${BASE}/places/${id}/merge`,
    { into: Number(into) },
  )
}

export function acceptPlaceSuggestion(id: string): Promise<{ accepted: boolean; place: AdminPlaceDetail }> {
  return postJson<{ accepted: boolean; place: AdminPlaceDetail }>(`${BASE}/places/suggestions/${id}/accept`)
}

export function dismissPlaceSuggestion(id: string): Promise<{ dismissed: boolean; id: string }> {
  return postJson<{ dismissed: boolean; id: string }>(`${BASE}/places/suggestions/${id}/dismiss`)
}

export function fetchHashtags(
  filter: HashtagFilter,
  sort: HashtagSort,
  q: string,
  page: number,
): Promise<HashtagsPage> {
  return getJson<HashtagsPage>(`${BASE}/hashtags`, { params: { filter, sort, page, ...(q ? { q } : {}) } })
}

export function updateHashtag(id: string, flags: HashtagFlags): Promise<AdminHashtag> {
  return patchJson<AdminHashtag>(`${BASE}/hashtags/${id}`, flags)
}

export function fetchEmoji(filter: EmojiFilter, category: string | null, q: string, page: number): Promise<EmojiPage> {
  return getJson<EmojiPage>(`${BASE}/emoji`, {
    params: { filter, page, ...(category ? { category } : {}), ...(q ? { q } : {}) },
  })
}

export function uploadEmoji(input: {
  shortcode: string
  category: string
  file: File
  shrink: boolean
}): Promise<AdminEmoji> {
  const form = new FormData()
  form.append('shortcode', input.shortcode)
  form.append('category', input.category)
  form.append('shrink', input.shrink ? '1' : '0')
  form.append('file', input.file)
  return postJson<AdminEmoji>(`${BASE}/emoji`, form)
}

export function updateEmoji(
  id: string,
  input: { shortcode?: string; category?: string | null; enabled?: boolean },
): Promise<AdminEmoji> {
  return patchJson<AdminEmoji>(`${BASE}/emoji/${id}`, input)
}

export function deleteEmoji(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/emoji/${id}`)
}

export function copyEmoji(id: string, shortcode?: string, shrink?: boolean): Promise<AdminEmoji> {
  return postJson<AdminEmoji>(`${BASE}/emoji/${id}/copy`, {
    ...(shortcode ? { shortcode } : {}),
    ...(shrink === undefined ? {} : { shrink }),
  })
}

export function browseRemoteEmoji(domain: string): Promise<RemoteEmojiList> {
  return postJson<RemoteEmojiList>(`${BASE}/emoji/browse`, { domain })
}

export function importRemoteEmoji(input: {
  domain: string
  shortcodes: string[]
  category: string
  keep_categories: boolean
  shrink: boolean
}): Promise<{ added: number; skipped: { shortcode: string; reason: string }[] }> {
  return postJson(`${BASE}/emoji/import`, input)
}

export function updateEmojiSettings(enabled: boolean): Promise<{ enabled: boolean }> {
  return putJson<{ enabled: boolean }>(`${BASE}/emoji/settings`, { enabled })
}

export function fetchEmojiStorage(): Promise<EmojiStorage> {
  return getJson<EmojiStorage>(`${BASE}/emoji/storage`)
}

export function updateEmojiLimits(
  input: Pick<EmojiLimits, 'limit' | 'shrink' | 'shrink_remote' | 'shrink_size' | 'webp_local'>,
): Promise<EmojiLimits> {
  return putJson<EmojiLimits>(`${BASE}/emoji/limits`, input)
}

export function runEmojiStorage(input: {
  action: EmojiStorageAction
  to?: 'cloud' | 'local'
  scope?: 'local' | 'all' | 'remote'
  domains?: string[]
}): Promise<EmojiStorage> {
  return postJson<EmojiStorage>(`${BASE}/emoji/storage/run`, input)
}

export function dismissEmojiStorage(): Promise<EmojiStorage> {
  return deleteJson<EmojiStorage>(`${BASE}/emoji/storage/run`)
}

export function fetchStories(filter: StoryFilter, page: number): Promise<StoriesPage> {
  return getJson<StoriesPage>(`${BASE}/stories`, { params: { filter, page } })
}

export function removeStory(id: string): Promise<{ id: string; undo_seconds: number }> {
  return postJson(`${BASE}/stories/${id}/remove`)
}

export function restoreStory(id: string): Promise<AdminStory> {
  return postJson<AdminStory>(`${BASE}/stories/${id}/restore`)
}

export function updateStorySettings(input: Omit<StorySettings, 'video_limits'>): Promise<StorySettings> {
  return putJson<StorySettings>(`${BASE}/stories/settings`, input)
}

export function fetchGroups(
  scope: GroupScope,
  filter: GroupFilter | RemoteGroupFilter,
  q: string,
  page: number,
): Promise<GroupsPage> {
  return getJson<GroupsPage>(`${BASE}/groups`, { params: { scope, filter, page, ...(q ? { q } : {}) } })
}

export function actOnGroup(id: string, action: GroupAction): Promise<AdminGroup> {
  return postJson<AdminGroup>(`${BASE}/groups/${id}/action`, { action })
}

export function updateGroupSettings(input: GroupSettingsInput): Promise<GroupSettings> {
  return putJson<GroupSettings>(`${BASE}/groups/settings`, input)
}

export function fetchStarterKits(filter: StarterKitFilter, q: string, page: number): Promise<StarterKitsPage> {
  return getJson<StarterKitsPage>(`${BASE}/starter-kits`, { params: { filter, page, ...(q ? { q } : {}) } })
}

export function actOnStarterKit(
  id: string,
  action: StarterKitAction,
): Promise<AdminStarterKit | { id: string; removed: true }> {
  return postJson<AdminStarterKit | { id: string; removed: true }>(`${BASE}/starter-kits/${id}/action`, { action })
}

export function fetchStarterKitReports(id: string): Promise<StarterKitReports> {
  return getJson<StarterKitReports>(`${BASE}/starter-kits/${id}/reports`)
}

export function closeStarterKitReports(id: string): Promise<AdminStarterKit> {
  return postJson<AdminStarterKit>(`${BASE}/starter-kits/${id}/reports/close`, {})
}

export function updateStarterKitPicks(ids: string[]): Promise<{ picks: StarterKitPick[] }> {
  return putJson<{ picks: StarterKitPick[] }>(`${BASE}/starter-kits/picks`, { ids })
}

export function updateStarterKitSettings(input: StarterKitSettingsInput): Promise<StarterKitSettings> {
  return putJson<StarterKitSettings>(`${BASE}/starter-kits/settings`, input)
}

export function unblockStarterKitServer(domain: string): Promise<StarterKitSettings> {
  return deleteJson<StarterKitSettings>(`${BASE}/starter-kits/blocked-servers/${encodeURIComponent(domain)}`)
}

export function copyGroupImages(): Promise<GroupImageStats> {
  return postJson<GroupImageStats>(`${BASE}/groups/images/copy`, {})
}

export function clearGroupImages(): Promise<GroupImageStats> {
  return postJson<GroupImageStats>(`${BASE}/groups/images/clear`, {})
}

export function fetchServers(filter: ServerFilter, q: string, page: number): Promise<ServersPage> {
  return getJson<ServersPage>(`${BASE}/servers`, { params: { filter, page, ...(q ? { q } : {}) } })
}

export function fetchServer(domain: string): Promise<ServerDetail> {
  return getJson<ServerDetail>(`${BASE}/servers/${encodeURIComponent(domain)}`)
}

export function restrictServer(
  input: ServerRestrictions & { domain: string; notes?: string | null },
): Promise<ServerDetail> {
  return postJson<ServerDetail>(`${BASE}/servers`, input)
}

export function updateServer(domain: string, input: ServerUpdate): Promise<ServerDetail> {
  return patchJson<ServerDetail>(`${BASE}/servers/${encodeURIComponent(domain)}`, input)
}

export function retryServer(domain: string): Promise<ServerDetail> {
  return postJson<ServerDetail>(`${BASE}/servers/${encodeURIComponent(domain)}/retry`)
}

export function refreshServer(domain: string): Promise<ServerDetail> {
  return postJson<ServerDetail>(`${BASE}/servers/${encodeURIComponent(domain)}/refresh`)
}

export function fetchIsland(): Promise<IslandState> {
  return getJson<IslandState>(`${BASE}/servers/island`)
}

export function setIsland(enabled: boolean, seed: boolean): Promise<IslandState> {
  return postJson<IslandState>(`${BASE}/servers/island`, { enabled, seed })
}

export function allowServers(domains: string, subdomains: boolean): Promise<AllowServersResult> {
  return postJson<AllowServersResult>(`${BASE}/servers/allow`, { domains, subdomains })
}

export function retryPausedServers(): Promise<{ retried: number }> {
  return postJson<{ retried: number }>(`${BASE}/servers/retry-paused`)
}

export function exportServers(): Promise<Record<string, unknown>> {
  return getJson<Record<string, unknown>>(`${BASE}/servers/export`)
}

export function previewBlocklist(input: { file: File } | { text: string }): Promise<BlocklistPreview> {
  if ('file' in input) {
    const form = new FormData()
    form.append('file', input.file)
    return postJson<BlocklistPreview>(`${BASE}/servers/import/preview`, form)
  }
  return postJson<BlocklistPreview>(`${BASE}/servers/import/preview`, { text: input.text })
}

export function importBlocklist(entries: Omit<BlocklistEntry, 'status'>[]): Promise<BlocklistImportResult> {
  return postJson<BlocklistImportResult>(`${BASE}/servers/import`, { entries })
}

export function fetchModeratedProfiles(
  filter: ModeratedFilter,
  q: string,
  domain: string,
  page: number,
): Promise<ModeratedProfilesPage> {
  return getJson<ModeratedProfilesPage>(`${BASE}/servers/profiles`, {
    params: { filter, page, ...(q ? { q } : {}), ...(domain ? { domain } : {}) },
  })
}

export function createModeratedProfile(input: ModeratedProfileRules & { account: string }): Promise<ModeratedProfile> {
  return postJson<ModeratedProfile>(`${BASE}/servers/profiles`, input)
}

export function updateModeratedProfile(id: string, input: Partial<ModeratedProfileRules>): Promise<ModeratedProfile> {
  return patchJson<ModeratedProfile>(`${BASE}/servers/profiles/${id}`, input)
}

export function deleteModeratedProfile(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/servers/profiles/${id}`)
}

export function exportModeratedProfiles(): Promise<Record<string, unknown>> {
  return getJson<Record<string, unknown>>(`${BASE}/servers/profiles/export`)
}

export function fetchDelivery(page: number): Promise<DeliveryPage> {
  return getJson<DeliveryPage>(`${BASE}/delivery`, { params: { page } })
}

export function updateDeliverySettings(input: {
  threshold: number
  max_backoff: number
  fail_after_days: number
}): Promise<DeliverySettings> {
  return putJson<DeliverySettings>(`${BASE}/delivery/settings`, input)
}

export function retryDelivery(domain: string): Promise<{ domain: string; retried: boolean }> {
  return postJson<{ domain: string; retried: boolean }>(`${BASE}/delivery/${encodeURIComponent(domain)}/retry`)
}

export function retryAllDelivery(): Promise<{ retried: number }> {
  return postJson<{ retried: number }>(`${BASE}/delivery/retry`)
}

export function fetchDirectory(): Promise<DirectoryPage> {
  return getJson<DirectoryPage>(`${BASE}/directory`)
}

export function updateDirectory(input: DirectoryListing): Promise<DirectoryPage> {
  return putJson<DirectoryPage>(`${BASE}/directory`, input)
}

export function fetchDirectoryPosts(q: string): Promise<{ data: DirectoryPost[] }> {
  return getJson<{ data: DirectoryPost[] }>(`${BASE}/directory/posts`, { params: q ? { q } : {} })
}

export function createTestimonial(input: { username: string; body: string }): Promise<DirectoryPage> {
  return postJson<DirectoryPage>(`${BASE}/directory/testimonials`, input)
}

export function updateTestimonial(profileId: string, body: string): Promise<DirectoryPage> {
  return patchJson<DirectoryPage>(`${BASE}/directory/testimonials/${profileId}`, { body })
}

export function deleteTestimonial(profileId: string): Promise<DirectoryPage> {
  return deleteJson<DirectoryPage>(`${BASE}/directory/testimonials/${profileId}`)
}

export function submitDirectory(): Promise<DirectoryPage> {
  return postJson<DirectoryPage>(`${BASE}/directory/submit`)
}

export function removeFromDirectory(): Promise<DirectoryPage> {
  return postJson<DirectoryPage>(`${BASE}/directory/remove`)
}

export function fetchSettings(): Promise<AdminSettings> {
  return getJson<AdminSettings>(`${BASE}/settings`)
}

export function updateSettings(input: SettingsUpdate): Promise<AdminSettings> {
  return putJson<AdminSettings>(`${BASE}/settings`, input)
}

export function previewBrandColor(color: string): Promise<BrandColorPreview> {
  return getJson<BrandColorPreview>(`${BASE}/settings/branding/preview`, { params: { color } })
}

export function uploadBrandImage(slot: BrandSlot, file: File, key?: string): Promise<BrandUpdate> {
  const form = new FormData()
  form.append('image', file)
  if (key) {
    form.append('key', key)
  }
  return postJson<BrandUpdate>(`${BASE}/settings/branding/images/${slot}`, form)
}

export function removeBrandImage(slot: BrandSlot): Promise<BrandUpdate> {
  return deleteJson<BrandUpdate>(`${BASE}/settings/branding/images/${slot}`)
}

export function checkBrandCloud(): Promise<{ ok: boolean }> {
  return postJson<{ ok: boolean }>(`${BASE}/settings/branding/cloud/check`)
}

export function copyBrandImage(slot: BrandSlot): Promise<{ ok: boolean }> {
  return postJson<{ ok: boolean }>(`${BASE}/settings/branding/cloud/${slot}`)
}

export function setBrandCloud(enabled: boolean): Promise<BrandUpdate> {
  return putJson<BrandUpdate>(`${BASE}/settings/branding/cloud`, { enabled })
}

export function searchLandingCreators(q: string): Promise<LandingCreatorRow[]> {
  return getJson<LandingCreatorRow[]>(`${BASE}/landing/creators`, { params: { q } })
}

export function fetchLandingQualifying(minLikes: number): Promise<{ count: number }> {
  return getJson<{ count: number }>(`${BASE}/landing/qualifying`, { params: { min_likes: minLikes } })
}

export async function previewLanding(draft: LandingDraft): Promise<Landing> {
  return { ...EMPTY_LANDING, ...(await postJson<Partial<Landing>>(`${BASE}/landing/preview`, draft)) }
}

export function sendTestEmail(): Promise<{ sent_to: string }> {
  return postJson<{ sent_to: string }>(`${BASE}/settings/test-email`)
}

export function fetchSitePages(): Promise<{ data: AdminSitePage[] }> {
  return getJson<{ data: AdminSitePage[] }>(`${BASE}/pages`)
}

export function saveSitePage(
  key: SitePageKey,
  input: { title: string | null; content: string; active: boolean },
): Promise<AdminSitePage> {
  return putJson<AdminSitePage>(`${BASE}/pages/${key}`, input)
}

export function resetSitePage(key: SitePageKey): Promise<AdminSitePage> {
  return deleteJson<AdminSitePage>(`${BASE}/pages/${key}`)
}

export function fetchNewsroom(page: number): Promise<NewsroomPage> {
  return getJson<NewsroomPage>(`${BASE}/newsroom`, { params: { page } })
}

export function fetchNewsroomPost(id: string): Promise<NewsroomPost> {
  return getJson<NewsroomPost>(`${BASE}/newsroom/${id}`)
}

export function createNewsroomPost(input: NewsroomInput): Promise<NewsroomPost> {
  return postJson<NewsroomPost>(`${BASE}/newsroom`, input)
}

export function updateNewsroomPost(id: string, input: NewsroomInput): Promise<NewsroomPost> {
  return putJson<NewsroomPost>(`${BASE}/newsroom/${id}`, input)
}

export function actOnNewsroomPost(id: string, action: NewsroomAction): Promise<NewsroomPost> {
  return postJson<NewsroomPost>(`${BASE}/newsroom/${id}/action`, { action })
}

export function updateNewsroomStyle(style: AnnouncementStyle): Promise<{ banner_style: AnnouncementStyle }> {
  return putJson<{ banner_style: AnnouncementStyle }>(`${BASE}/newsroom/style`, { style })
}

export function deleteNewsroomPost(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/newsroom/${id}`)
}

export function fetchApps(filter: AdminAppFilter, q: string, page: number): Promise<AdminAppsPage> {
  return getJson<AdminAppsPage>(`${BASE}/apps`, {
    params: { filter: filter === 'all' ? undefined : filter, q: q || undefined, page },
  })
}

export function actOnApp(id: string, action: AdminAppAction): Promise<AdminApp> {
  return postJson<AdminApp>(`${BASE}/apps/${id}/${action}`)
}

export function saveAppSettings(settings: AdminAppSettings): Promise<AdminAppSettings> {
  return putJson<AdminAppSettings>(`${BASE}/apps/settings`, settings)
}

export function fetchQueues(page: number, queue: string | null): Promise<AdminQueuesPage> {
  return getJson<AdminQueuesPage>(`${BASE}/queues`, { params: { page, queue: queue || undefined } })
}

export function retryFailedJob(uuid: string): Promise<{ retried: number }> {
  return postJson<{ retried: number }>(`${BASE}/queues/failed/${uuid}/retry`)
}

export function retryAllFailedJobs(queue: string | null): Promise<{ retried: number; queued: boolean }> {
  return postJson<{ retried: number; queued: boolean }>(`${BASE}/queues/failed/retry`, { queue })
}

export function clearFailedJobs(queue: string | null): Promise<{ deleted: number }> {
  return deleteJson<{ deleted: number }>(`${BASE}/queues/failed`, { data: { queue } })
}

export function fetchDiagnostics(fresh = false): Promise<AdminDiagnostics> {
  return getJson<AdminDiagnostics>(`${BASE}/diagnostics`, { params: { fresh: fresh ? 1 : undefined } })
}

export function decryptErrorCode(payload: string): Promise<{ message: string }> {
  return postJson<{ message: string }>(`${BASE}/diagnostics/decrypt`, { payload })
}

export function updateUserDetails(id: string, input: UserDetailsInput): Promise<AdminUserDetail> {
  return putJson<AdminUserDetail>(`${BASE}/users/${id}`, input)
}

export function fetchEmailChecks(): Promise<EmailChecksPage> {
  return getJson<EmailChecksPage>(`${BASE}/users/email-checks`)
}

export function verifyEmailCheck(profileId: string): Promise<{ verified: boolean }> {
  return postJson<{ verified: boolean }>(`${BASE}/users/email-checks/${profileId}/verify`)
}

export function ignoreEmailCheck(profileId: string): Promise<{ ignored: boolean }> {
  return postJson<{ ignored: boolean }>(`${BASE}/users/email-checks/${profileId}/ignore`)
}

export function restoreIgnoredEmailChecks(): Promise<{ restored: boolean }> {
  return deleteJson<{ restored: boolean }>(`${BASE}/users/email-checks/ignored`)
}

export function fetchFeedFilters(): Promise<{ data: FeedFilter[] }> {
  return getJson<{ data: FeedFilter[] }>(`${BASE}/users/feed-filters`)
}

export function createFeedFilter(account: string, note: string | null): Promise<FeedFilter> {
  return postJson<FeedFilter>(`${BASE}/users/feed-filters`, { account, note })
}

export function deleteFeedFilter(id: string): Promise<{ removed: boolean }> {
  return deleteJson<{ removed: boolean }>(`${BASE}/users/feed-filters/${id}`)
}

export function fetchInvites(page: number, show: 'active' | 'all'): Promise<AdminInvitesPage> {
  return getJson<AdminInvitesPage>(`${BASE}/invites`, { params: { page, show } })
}

export function createInvite(input: InviteInput): Promise<AdminInvite> {
  return postJson<AdminInvite>(`${BASE}/invites`, input)
}

export function expireInvite(id: string): Promise<AdminInvite> {
  return postJson<AdminInvite>(`${BASE}/invites/${id}/expire`)
}

export function fetchIpData(): Promise<IpDataPage> {
  return getJson<IpDataPage>(`${BASE}/ip-data`)
}

export function lookupIp(ip: string): Promise<IpLookup> {
  return getJson<IpLookup>(`${BASE}/ip-data/lookup`, { params: { ip } })
}

export function uploadIpChunk(
  form: FormData,
): Promise<{ received: number; expected_offset: number | null; dataset: IpDataset | null }> {
  return postJson<{ received: number; expected_offset: number | null; dataset: IpDataset | null }>(
    `${BASE}/ip-data/upload`,
    form,
  )
}

export function cancelIpImport(id: string): Promise<IpDataPage> {
  return postJson<IpDataPage>(`${BASE}/ip-data/${id}/cancel`)
}

export function fetchAllOnboardingTemplates(): Promise<OnboardingTemplate[]> {
  return getJson<OnboardingTemplate[]>(`${BASE}/onboarding/templates`, { params: { all: 1 } })
}

export function createOnboardingTemplate(input: OnboardingTemplateInput): Promise<OnboardingTemplate> {
  return postJson<OnboardingTemplate>(`${BASE}/onboarding/templates`, input)
}

export function updateOnboardingTemplate(id: string, input: OnboardingTemplateInput): Promise<OnboardingTemplate> {
  return putJson<OnboardingTemplate>(`${BASE}/onboarding/templates/${id}`, input)
}

export function deleteOnboardingTemplate(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/onboarding/templates/${id}`)
}

export function orderOnboardingTemplates(ids: string[]): Promise<OnboardingTemplate[]> {
  return putJson<OnboardingTemplate[]>(`${BASE}/onboarding/templates/order`, { ids })
}

export function fetchAutospamWords(): Promise<{ data: AutospamWord[] }> {
  return getJson<{ data: AutospamWord[] }>(`${BASE}/autospam/words`)
}

export function createAutospamWord(input: AutospamWordInput): Promise<AutospamWord> {
  return postJson<AutospamWord>(`${BASE}/autospam/words`, input)
}

export function updateAutospamWord(id: string, input: AutospamWordInput): Promise<AutospamWord> {
  return putJson<AutospamWord>(`${BASE}/autospam/words/${id}`, input)
}

export function deleteAutospamWord(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/autospam/words/${id}`)
}

export function fetchDiscoverCategories(): Promise<{ data: DiscoverCategory[] }> {
  return getJson<{ data: DiscoverCategory[] }>(`${BASE}/hashtags/categories`)
}

export function createDiscoverCategory(input: DiscoverCategoryInput): Promise<DiscoverCategory> {
  return postJson<DiscoverCategory>(`${BASE}/hashtags/categories`, input)
}

export function updateDiscoverCategory(id: string, input: DiscoverCategoryInput): Promise<DiscoverCategory> {
  return putJson<DiscoverCategory>(`${BASE}/hashtags/categories/${id}`, input)
}

export function deleteDiscoverCategory(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/hashtags/categories/${id}`)
}

export function orderDiscoverCategories(ids: string[]): Promise<{ data: DiscoverCategory[] }> {
  return putJson<{ data: DiscoverCategory[] }>(`${BASE}/hashtags/categories/order`, { ids })
}

export function fetchAdminDiscover(): Promise<AdminDiscoverOverview> {
  return getJson<AdminDiscoverOverview>(`${BASE}/discover`)
}

export function fetchAdminDiscoverHidden(limit: number): Promise<{ data: AdminDiscoverHidden[] }> {
  return getJson<{ data: AdminDiscoverHidden[] }>(`${BASE}/discover/hidden`, { params: { limit } })
}

export function fetchAdminDiscoverPreview(feed: string, cursor: string | null): Promise<AdminDiscoverPreview> {
  return getJson<AdminDiscoverPreview>(`${BASE}/discover/preview`, { params: { feed, ...(cursor ? { cursor } : {}) } })
}

export function rankAdminDiscover(): Promise<{ queued: boolean }> {
  return postJson<{ queued: boolean }>(`${BASE}/discover/rank`, {})
}

export function updateAdminDiscoverSettings(patch: Partial<AdminDiscoverSettings>): Promise<AdminDiscoverSettings> {
  return putJson<AdminDiscoverSettings>(`${BASE}/discover/settings`, patch)
}

export function fetchAdminDiscoverRemovals(
  kind: AdminDiscoverRemovalKind,
  page: number,
): Promise<AdminDiscoverRemovalsPage> {
  return getJson<AdminDiscoverRemovalsPage>(`${BASE}/discover/removals`, { params: { kind, page } })
}

export function createAdminDiscoverRemoval(input: {
  kind: AdminDiscoverRemovalKind
  id: string
  note?: string
}): Promise<AdminDiscoverRemoval> {
  return postJson<AdminDiscoverRemoval>(`${BASE}/discover/removals`, input)
}

export function deleteAdminDiscoverRemoval(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/discover/removals/${id}`)
}

export function fetchBlockedMedia(page: number): Promise<BlockedMediaPage> {
  return getJson<BlockedMediaPage>(`${BASE}/posts/blocked-media`, { params: { page } })
}

export function blockMediaHash(input: BlockedMediaInput): Promise<BlockedMedia> {
  return postJson<BlockedMedia>(`${BASE}/posts/blocked-media`, input)
}

export function unblockMedia(id: string): Promise<{ removed: boolean }> {
  return deleteJson<{ removed: boolean }>(`${BASE}/posts/blocked-media/${id}`)
}

export function blockPostMedia(
  id: string,
  note: string | null,
): Promise<{ blocked: number; media_hashes: { total: number; blocked: number } }> {
  return postJson<{ blocked: number; media_hashes: { total: number; blocked: number } }>(
    `${BASE}/posts/${id}/block-media`,
    { note },
  )
}

export function fetchRemoteAccounts(
  filter: RemoteAccountFilter,
  q: string,
  page: number,
  sort: UserSort = 'newest',
): Promise<RemoteAccountsPage> {
  return getJson<RemoteAccountsPage>(`${BASE}/users/remote`, {
    params: { filter, q: q || undefined, sort: sort === 'newest' ? undefined : sort, page },
  })
}

function accountContentPath(scope: AccountScope, id: string): string {
  return scope === 'remote' ? `${BASE}/users/remote/${id}/content` : `${BASE}/users/${id}/content`
}

export function fetchAccountContent(
  scope: AccountScope,
  id: string,
  params: AccountContentParams,
  cursor: string | null,
): Promise<AccountContentPage> {
  return getJson<AccountContentPage>(accountContentPath(scope, id), {
    params: {
      ...(params.type !== 'all' ? { type: params.type } : {}),
      ...(params.filters.length ? { filters: params.filters.join(',') } : {}),
      ...(params.q ? { q: params.q } : {}),
      ...(params.since ? { since: params.since } : {}),
      ...(cursor ? { cursor } : {}),
    },
  })
}

export function bulkAccountContent(
  scope: AccountScope,
  id: string,
  action: AccountContentAction,
  items: string[],
): Promise<AccountContentBulkResult> {
  return postJson<AccountContentBulkResult>(`${accountContentPath(scope, id)}/bulk`, { action, items })
}

function accountMessagesPath(scope: AccountScope, id: string): string {
  return scope === 'remote' ? `${BASE}/users/remote/${id}/messages` : `${BASE}/users/${id}/messages`
}

export function fetchAccountMessages(scope: AccountScope, id: string, page: number): Promise<AccountMessagesPage> {
  return getJson<AccountMessagesPage>(accountMessagesPath(scope, id), { params: { page } })
}

export function fetchAccountConversation(
  scope: AccountScope,
  id: string,
  conversationId: string,
  before: string | null,
): Promise<AccountConversationPage> {
  return getJson<AccountConversationPage>(`${accountMessagesPath(scope, id)}/${conversationId}`, {
    params: before ? { before } : {},
  })
}

export function unlockAccountConversation(
  scope: AccountScope,
  id: string,
  conversationId: string,
  input: AccountMessageUnlockInput,
): Promise<{ unlocked_until: string }> {
  return postJson<{ unlocked_until: string }>(`${accountMessagesPath(scope, id)}/${conversationId}/unlock`, input)
}

export function removeAccountMessage(
  scope: AccountScope,
  id: string,
  conversationId: string,
  messageId: string,
): Promise<{ removed: boolean; id: string }> {
  return deleteJson<{ removed: boolean; id: string }>(
    `${accountMessagesPath(scope, id)}/${conversationId}/${messageId}`,
  )
}

export function fetchRemoteAccount(id: string): Promise<RemoteAccountDetail> {
  return getJson<RemoteAccountDetail>(`${BASE}/users/remote/${id}`)
}

export function setRemoteSensitiveProfile(
  id: string,
  input: { labels: SensitiveLabel[]; note: string | null },
): Promise<RemoteAccountDetail> {
  return putJson<RemoteAccountDetail>(`${BASE}/users/remote/${id}/sensitive-profile`, input)
}

export function clearRemoteSensitiveProfile(id: string): Promise<RemoteAccountDetail> {
  return deleteJson<RemoteAccountDetail>(`${BASE}/users/remote/${id}/sensitive-profile`)
}

export function actOnRemoteAccount(
  id: string,
  action: RemoteAccountAction,
  reason: string | null,
): Promise<RemoteAccountDetail | { removed: true; id: string }> {
  return postJson<RemoteAccountDetail | { removed: true; id: string }>(`${BASE}/users/remote/${id}/action`, {
    action,
    reason,
  })
}
