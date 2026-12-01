import { deleteJson, getJson, patchJson, postJson, putJson } from '@/lib/http'
import type {
  AdminCounts,
  AdminEmoji,
  AdminGroup,
  AdminHashtag,
  AdminOverview,
  AdminPostDetail,
  AdminStory,
  AdminSearchResults,
  AdminSession,
  AdminUserDetail,
  AdminUserNote,
  Appeal,
  ApplicationDetail,
  ApplicationsPage,
  ApplicationStatus,
  AppealsPage,
  AppealStatus,
  AutospamAction,
  AutospamKind,
  AutospamPage,
  AutospamSettings,
  AutospamStats,
  AutospamStatus,
  ContactMessage,
  EmojiFilter,
  EmojiPage,
  GroupAction,
  GroupFilter,
  GroupSettings,
  GroupsPage,
  HashtagFilter,
  HashtagFlags,
  HashtagSort,
  HashtagsPage,
  MessagesPage,
  MemberCapability,
  MemberRole,
  MemberRoleSlug,
  MessageStatus,
  OnboardingTemplate,
  PostAction,
  PostFilter,
  PostsPage,
  RegistrationMode,
  RemoteEmojiList,
  ReportAction,
  ReportActionResult,
  ReportDetail,
  ReportFilters,
  ReportSource,
  ReportsPage,
  SignupImportInput,
  SignupImportResult,
  SignupRule,
  SignupRuleCreated,
  SignupRuleFilters,
  SignupRuleInput,
  SignupRulesPage,
  SignupTestResult,
  StoriesPage,
  StoryFilter,
  StorySettings,
  StaffMember,
  StaffRole,
  StaffRoleInput,
  StaffRoles,
  UserAction,
  UserBulkAction,
  UserFilter,
  UsersPage,
} from '@/types/admin'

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
): Promise<{ ok: boolean; outcome: Appeal['outcome'] }> {
  return postJson<{ ok: boolean; outcome: Appeal['outcome'] }>(`${BASE}/appeals/${id}/action`, { action })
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

export function fetchUsers(filter: UserFilter, q: string, page: number): Promise<UsersPage> {
  return getJson<UsersPage>(`${BASE}/users`, { params: { filter, page, ...(q ? { q } : {}) } })
}

export function usersExportUrl(filter: UserFilter, q: string): string {
  const params = new URLSearchParams({ filter, ...(q ? { q } : {}) })
  return `${BASE}/users/export?${params.toString()}`
}

export function bulkUsers(
  ids: string[],
  action: UserBulkAction,
): Promise<{ done: number; skipped: { id: string; username: string; reason: string }[] }> {
  return postJson(`${BASE}/users/bulk`, { ids, action })
}

export function fetchUser(id: string): Promise<AdminUserDetail> {
  return getJson<AdminUserDetail>(`${BASE}/users/${id}`)
}

export function actOnUser(id: string, action: UserAction, reason?: string): Promise<AdminUserDetail> {
  return postJson<AdminUserDetail>(`${BASE}/users/${id}/action`, { action, ...(reason ? { reason } : {}) })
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

export function uploadEmoji(input: { shortcode: string; category: string; file: File }): Promise<AdminEmoji> {
  const form = new FormData()
  form.append('shortcode', input.shortcode)
  form.append('category', input.category)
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

export function copyEmoji(id: string, shortcode?: string): Promise<AdminEmoji> {
  return postJson<AdminEmoji>(`${BASE}/emoji/${id}/copy`, shortcode ? { shortcode } : {})
}

export function browseRemoteEmoji(domain: string): Promise<RemoteEmojiList> {
  return postJson<RemoteEmojiList>(`${BASE}/emoji/browse`, { domain })
}

export function importRemoteEmoji(input: {
  domain: string
  shortcodes: string[]
  category: string
  keep_categories: boolean
}): Promise<{ added: number; skipped: { shortcode: string; reason: string }[] }> {
  return postJson(`${BASE}/emoji/import`, input)
}

export function updateEmojiSettings(enabled: boolean): Promise<{ enabled: boolean }> {
  return putJson<{ enabled: boolean }>(`${BASE}/emoji/settings`, { enabled })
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

export function fetchGroups(filter: GroupFilter, q: string, page: number): Promise<GroupsPage> {
  return getJson<GroupsPage>(`${BASE}/groups`, { params: { filter, page, ...(q ? { q } : {}) } })
}

export function actOnGroup(id: string, action: GroupAction): Promise<AdminGroup> {
  return postJson<AdminGroup>(`${BASE}/groups/${id}/action`, { action })
}

export function updateGroupSettings(input: Omit<GroupSettings, 'established_days'>): Promise<GroupSettings> {
  return putJson<GroupSettings>(`${BASE}/groups/settings`, input)
}
