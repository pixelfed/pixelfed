import type { AxiosRequestConfig } from 'axios'
import { deleteJson, getJson, postJson, putJson } from '@/lib/http'
import type {
  Group,
  GroupActivity,
  GroupAdminSummary,
  GroupBlock,
  GroupComment,
  GroupCommentEditInput,
  GroupCommentInput,
  GroupCommentSort,
  GroupDiscoverTopic,
  GroupDraftPreview,
  GroupEditKind,
  GroupFeedLayout,
  GroupInput,
  GroupInvite,
  GroupInviteCandidate,
  GroupLikeState,
  GroupLimitEntry,
  GroupLimits,
  GroupMember,
  GroupNotification,
  GroupNotificationKind,
  GroupNotificationMute,
  GroupNotificationSettings,
  GroupNotificationSettingsInput,
  GroupNotificationSummary,
  GroupNotifyGroupType,
  GroupNotifyLevel,
  GroupNotifyState,
  GroupPoll,
  GroupPollVoter,
  GroupPost,
  GroupPostEditInput,
  GroupPostInput,
  GroupRanking,
  GroupReport,
  GroupReportReason,
  GroupRevision,
  GroupRole,
  GroupScope,
  GroupSearchResult,
  GroupSettingsInput,
  GroupStaffMember,
  GroupsConfig,
  GroupTopic,
  YourGroup,
} from '@/types/groups'
import type { Account, CursorPage } from '@/types/pixelfed'
import type { GroupSearchParams } from '@/utils/groupSearch'

const BASE = '/api/v1.2/groups'

export type GroupSort = 'popular' | 'new' | 'active'

function uploading(files: number, onProgress?: (fraction: number) => void): AxiosRequestConfig | undefined {
  if (files === 0) {
    return undefined
  }
  return {
    timeout: 0,
    onUploadProgress: (event) => {
      if (onProgress && event.total) {
        onProgress(event.loaded / event.total)
      }
    },
  }
}

function query(params: Record<string, string | number | null | undefined>): string {
  const search = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) {
    if (value !== null && value !== undefined && value !== '') {
      search.set(key, String(value))
    }
  }
  const text = search.toString()
  return text ? `?${text}` : ''
}

export function fetchGroupsConfig(): Promise<GroupsConfig> {
  return getJson<GroupsConfig>(`${BASE}/config`, { skipAuthRedirect: true })
}

export function fetchMyGroups(cursor: string | null): Promise<CursorPage<Group>> {
  return getJson<CursorPage<Group>>(`${BASE}/self${query({ cursor })}`)
}

export function fetchYourGroups(cursor: string | null, q: string | null = null): Promise<CursorPage<YourGroup>> {
  return getJson<CursorPage<YourGroup>>(`${BASE}/self/activity${query({ cursor, q })}`)
}

export function markGroupsSeen(): Promise<{ updated: number }> {
  return postJson(`${BASE}/self/seen`)
}

export function fetchDiscoverGroups(
  category: string | null,
  sort: GroupSort,
  cursor: string | null,
  options: { recent?: boolean; limit?: number; hideJoined?: boolean } = {},
): Promise<CursorPage<Group>> {
  return getJson<CursorPage<Group>>(
    `${BASE}/discover${query({
      category,
      sort,
      cursor,
      recent: options.recent ? '1' : null,
      limit: options.limit,
      exclude_joined: options.hideJoined ? '1' : null,
    })}`,
    { skipAuthRedirect: true },
  )
}

export function fetchDiscoverTopics(): Promise<CursorPage<GroupDiscoverTopic>> {
  return getJson<CursorPage<GroupDiscoverTopic>>(`${BASE}/discover/topics`, { skipAuthRedirect: true })
}

export function fetchGrowingGroups(
  scope: GroupScope,
  by: GroupRanking,
  cursor: string | null,
  limit: number,
  hideJoined = false,
): Promise<CursorPage<Group>> {
  return getJson<CursorPage<Group>>(
    `${BASE}/discover/growing${query({ scope, by, cursor, limit, include_joined: hideJoined ? null : '1' })}`,
    { skipAuthRedirect: true },
  )
}

export function hideDiscoverGroup(id: string): Promise<{ id: string; hidden: boolean }> {
  return postJson<{ id: string; hidden: boolean }>(`${BASE}/${id}/not-interested`)
}

export function unhideDiscoverGroup(id: string): Promise<{ id: string; hidden: boolean }> {
  return deleteJson<{ id: string; hidden: boolean }>(`${BASE}/${id}/not-interested`)
}

export function searchGroups(q: string, remoteOnly = false): Promise<GroupSearchResult> {
  return getJson<GroupSearchResult>(`${BASE}/search${query({ q, remote: remoteOnly ? '1' : null })}`, {
    skipAuthRedirect: true,
  })
}

export function fetchGroupsFeed(cursor: string | null, group: string | null = null): Promise<CursorPage<GroupPost>> {
  return getJson<CursorPage<GroupPost>>(`${BASE}/feed${query({ cursor, group_id: group })}`)
}

export function fetchGroupsFeedLayout(): Promise<{ layout: GroupFeedLayout }> {
  return getJson<{ layout: GroupFeedLayout }>(`${BASE}/feed/layout`)
}

export function updateGroupsFeedLayout(layout: GroupFeedLayout): Promise<{ layout: GroupFeedLayout }> {
  return putJson<{ layout: GroupFeedLayout }>(`${BASE}/feed/layout`, { layout })
}

export function createGroup(input: GroupInput): Promise<Group> {
  const body = new FormData()
  body.set('name', input.name)
  if (input.handle) {
    body.set('handle', input.handle)
  }
  body.set('description', input.description)
  body.set('membership', input.membership)
  body.set('discoverable', input.discoverable ? '1' : '0')
  body.set('sensitive', input.sensitive ? '1' : '0')
  if (input.category) {
    body.set('category', input.category)
  }
  if (input.avatar) {
    body.set('avatar', input.avatar)
  }
  if (input.header) {
    body.set('header', input.header)
  }
  return postJson<Group>(BASE, body)
}

export function fetchGroup(id: string): Promise<Group> {
  return getJson<Group>(`${BASE}/${id}`, { skipAuthRedirect: true })
}

export function lookupGroup(acct: string, resolve = false): Promise<Group> {
  return getJson<Group>(`${BASE}/lookup${query({ acct, resolve: resolve ? '1' : null })}`, { skipAuthRedirect: true })
}

export function joinGroup(id: string): Promise<Group> {
  return postJson<Group>(`${BASE}/${id}/join`)
}

export function cancelGroupRequest(id: string): Promise<Group> {
  return deleteJson<Group>(`${BASE}/${id}/join`)
}

export function leaveGroup(id: string): Promise<Group> {
  return postJson<Group>(`${BASE}/${id}/leave`)
}

export function fetchGroupTopics(id: string): Promise<GroupTopic[]> {
  return getJson<GroupTopic[]>(`${BASE}/${id}/topics`, { skipAuthRedirect: true })
}

export function fetchGroupPosts(id: string, cursor: string | null): Promise<CursorPage<GroupPost>> {
  return getJson<CursorPage<GroupPost>>(`${BASE}/${id}/posts${query({ cursor })}`, { skipAuthRedirect: true })
}

export function fetchGroupMedia(id: string, cursor: string | null): Promise<CursorPage<GroupPost>> {
  return getJson<CursorPage<GroupPost>>(`${BASE}/${id}/media${query({ cursor })}`, { skipAuthRedirect: true })
}

export function fetchGroupTopicPosts(id: string, tag: string, cursor: string | null): Promise<CursorPage<GroupPost>> {
  return getJson<CursorPage<GroupPost>>(`${BASE}/${id}/topics/${encodeURIComponent(tag)}${query({ cursor })}`, {
    skipAuthRedirect: true,
  })
}

export type GroupSearchPage = CursorPage<GroupPost> & { meta: { total: number } }

export function searchGroupPosts(
  id: string,
  params: GroupSearchParams,
  cursor: string | null,
): Promise<GroupSearchPage> {
  return getJson<GroupSearchPage>(
    `${BASE}/${id}/search${query({
      q: params.q.trim(),
      sort: params.sort === 'best' ? null : params.sort,
      range: params.range === 'any' ? null : params.range,
      photos: params.photos ? 1 : null,
      cursor,
    })}`,
    { skipAuthRedirect: true },
  )
}

export function previewGroupDraft(id: string, text: string): Promise<GroupDraftPreview> {
  return postJson<GroupDraftPreview>(`${BASE}/${id}/preview`, { text })
}

export function fetchSimilarGroupPosts(id: string, q: string): Promise<GroupPost[]> {
  return getJson<GroupPost[]>(`${BASE}/${id}/similar${query({ q })}`, { skipAuthRedirect: true })
}

export type MemberFilter = 'all' | 'staff' | 'admin' | 'moderator'

export function fetchGroupStaff(id: string): Promise<GroupStaffMember[]> {
  return getJson<{ data: GroupStaffMember[] }>(`${BASE}/${id}/staff`, { skipAuthRedirect: true }).then(
    (response) => response.data,
  )
}

export function fetchGroupMembers(
  id: string,
  role: MemberFilter,
  cursor: string | null,
  q: string | null = null,
): Promise<CursorPage<GroupMember>> {
  return getJson<CursorPage<GroupMember>>(`${BASE}/${id}/members${query({ role, q, cursor })}`, {
    skipAuthRedirect: true,
  })
}

export function fetchGroupRequests(id: string, cursor: string | null): Promise<CursorPage<GroupMember>> {
  return getJson<CursorPage<GroupMember>>(`${BASE}/${id}/requests${query({ cursor })}`)
}

export function handleGroupRequest(
  id: string,
  profileId: string,
  action: 'approve' | 'reject',
): Promise<{ profile_id: string; status: string }> {
  return postJson(`${BASE}/${id}/requests/${profileId}`, { action })
}

export function createGroupPost(id: string, input: GroupPostInput): Promise<GroupPost> {
  const body = new FormData()
  body.set('content', input.content)
  if (input.title) {
    body.set('title', input.title)
  }
  input.media.forEach((file, index) => {
    body.append('media[]', file)
    body.append('alt[]', input.alt[index] ?? '')
  })
  if (input.gif) {
    body.set('klipy', JSON.stringify(input.gif))
    body.append('alt[]', input.alt[0] ?? '')
  }
  if (input.language) {
    body.set('language', input.language)
  }
  if (input.poll) {
    input.poll.options.forEach((option) => body.append('poll[options][]', option))
    body.set('poll[multiple]', input.poll.multiple ? '1' : '0')
    body.set('poll[expires_in]', String(input.poll.expiresIn))
    body.set('poll[voters]', input.poll.voters)
  }
  if (input.camera !== undefined) {
    body.set('camera', input.camera ? '1' : '0')
  }
  return postJson<GroupPost>(`${BASE}/${id}/posts`, body, uploading(input.media.length, input.onProgress))
}

export function voteGroupPoll(id: string, postId: string, choices: number[]): Promise<GroupPoll> {
  return postJson<GroupPoll>(`${BASE}/${id}/posts/${postId}/poll/votes`, { choices })
}

export function endGroupPoll(id: string, postId: string): Promise<GroupPoll> {
  return postJson<GroupPoll>(`${BASE}/${id}/posts/${postId}/poll/end`)
}

export interface GroupPollVotersPage {
  data: GroupPollVoter[]
  meta: { next_cursor: string | null; hidden: number }
}

export function fetchGroupPollVoters(
  id: string,
  postId: string,
  choice: number,
  cursor: string | null,
): Promise<GroupPollVotersPage> {
  return getJson<GroupPollVotersPage>(
    `${BASE}/${id}/posts/${postId}/poll/voters${query({ choice: String(choice), cursor })}`,
  )
}

export function fetchGroupPost(id: string, postId: string): Promise<GroupPost> {
  return getJson<GroupPost>(`${BASE}/${id}/posts/${postId}`, { skipAuthRedirect: true })
}

export function updateGroupPost(id: string, postId: string, input: GroupPostEditInput): Promise<GroupPost> {
  const body = new FormData()
  body.set('content', input.content)
  body.set('title', input.title)
  body.set('media_order', input.order.join(','))
  input.files.forEach((file) => body.append('media[]', file))
  for (const [token, text] of Object.entries(input.alt)) {
    body.set(`alt[${token}]`, text)
  }
  if (input.camera !== undefined) {
    body.set('camera', input.camera ? '1' : '0')
  }
  return postJson<GroupPost>(`${BASE}/${id}/posts/${postId}`, body, uploading(input.files.length, input.onProgress))
}

export function updateGroupComment(id: string, commentId: string, input: GroupCommentEditInput): Promise<GroupComment> {
  return postJson<GroupComment>(`${BASE}/${id}/comments/${commentId}`, {
    content: input.content,
    sensitive: input.sensitive,
    spoiler_text: input.spoilerText,
    ...(input.alt !== undefined ? { alt: input.alt } : {}),
  })
}

export function fetchGroupHistory(id: string, kind: GroupEditKind, itemId: string): Promise<GroupRevision[]> {
  return getJson<GroupRevision[]>(`${BASE}/${id}/${kind === 'post' ? 'posts' : 'comments'}/${itemId}/history`, {
    skipAuthRedirect: true,
  })
}

export function deleteGroupPost(id: string, postId: string): Promise<{ id: string; deleted: boolean }> {
  return deleteJson(`${BASE}/${id}/posts/${postId}`)
}

export function likeGroupPost(id: string, postId: string, liked: boolean): Promise<GroupLikeState> {
  const url = `${BASE}/${id}/posts/${postId}/like`
  return liked ? postJson<GroupLikeState>(url) : deleteJson<GroupLikeState>(url)
}

export function fetchGroupComment(id: string, commentId: string): Promise<GroupComment> {
  return getJson<GroupComment>(`${BASE}/${id}/comments/${commentId}`, { skipAuthRedirect: true })
}

export function fetchGroupComments(
  id: string,
  postId: string,
  parent: string | null,
  cursor: string | null,
  sort: GroupCommentSort = 'oldest',
  limit: number | null = null,
): Promise<CursorPage<GroupComment>> {
  return getJson<CursorPage<GroupComment>>(
    `${BASE}/${id}/posts/${postId}/comments${query({ parent, cursor, sort: parent ? null : sort, limit })}`,
    { skipAuthRedirect: true },
  )
}

export function createGroupComment(id: string, postId: string, input: GroupCommentInput): Promise<GroupComment> {
  const body = new FormData()
  if (input.content) {
    body.set('content', input.content)
  }
  if (input.inReplyTo) {
    body.set('in_reply_to_id', input.inReplyTo)
  }
  if (input.sensitive) {
    body.set('sensitive', '1')
  }
  if (input.spoilerText) {
    body.set('spoiler_text', input.spoilerText)
  }
  if (input.media || input.gif) {
    if (input.media) {
      body.set('media', input.media)
    } else if (input.gif) {
      body.set('klipy', JSON.stringify(input.gif))
    }
    if (input.alt) {
      body.set('alt', input.alt)
    }
  }
  if (input.language) {
    body.set('language', input.language)
  }
  return postJson<GroupComment>(`${BASE}/${id}/posts/${postId}/comments`, body)
}

export function fetchGroupPostLikes(id: string, postId: string, cursor: string | null): Promise<CursorPage<Account>> {
  return getJson<CursorPage<Account>>(`${BASE}/${id}/posts/${postId}/likes${query({ cursor })}`)
}

export function fetchGroupCommentLikes(
  id: string,
  commentId: string,
  cursor: string | null,
): Promise<CursorPage<Account>> {
  return getJson<CursorPage<Account>>(`${BASE}/${id}/comments/${commentId}/likes${query({ cursor })}`)
}

export function fetchGroupMentions(id: string, term: string, postId: string | null): Promise<Account[]> {
  return getJson<Account[]>(`${BASE}/${id}/mentions${query({ q: term, post: postId })}`, { skipAuthRedirect: true })
}

export function deleteGroupComment(id: string, commentId: string): Promise<{ id: string; deleted: boolean }> {
  return deleteJson(`${BASE}/${id}/comments/${commentId}`)
}

export function likeGroupComment(id: string, commentId: string, liked: boolean): Promise<GroupLikeState> {
  const url = `${BASE}/${id}/comments/${commentId}/like`
  return liked ? postJson<GroupLikeState>(url) : deleteJson<GroupLikeState>(url)
}

export interface GroupNotificationFilter {
  kind: GroupNotificationKind | null
  group: string | null
}

export function fetchGroupNotifications(
  cursor: string | null,
  filter: GroupNotificationFilter = { kind: null, group: null },
): Promise<CursorPage<GroupNotification>> {
  return getJson<CursorPage<GroupNotification>>(
    `${BASE}/notifications${query({ cursor, kind: filter.kind, group_id: filter.group })}`,
  )
}

export function fetchGroupNotificationSummary(): Promise<GroupNotificationSummary> {
  return getJson<GroupNotificationSummary>(`${BASE}/notifications/summary`)
}

export function fetchGroupNotificationSettings(): Promise<GroupNotificationSettings> {
  return getJson<GroupNotificationSettings>(`${BASE}/notifications/settings`)
}

export function updateGroupNotificationSettings(
  input: GroupNotificationSettingsInput,
): Promise<GroupNotificationSettings> {
  return putJson<GroupNotificationSettings>(`${BASE}/notifications/settings`, input)
}

export function fetchGroupNotificationMutes(cursor: string | null): Promise<CursorPage<GroupNotificationMute>> {
  return getJson<CursorPage<GroupNotificationMute>>(`${BASE}/notifications/mutes${query({ cursor })}`)
}

export function fetchGroupNotify(id: string): Promise<GroupNotifyState> {
  return getJson<GroupNotifyState>(`${BASE}/${id}/notifications`)
}

export function updateGroupNotify(
  id: string,
  level: GroupNotifyLevel,
  types?: Partial<Record<GroupNotifyGroupType, boolean>>,
): Promise<GroupNotifyState> {
  return putJson<GroupNotifyState>(`${BASE}/${id}/notifications`, types ? { level, types } : { level })
}

export function muteGroupPost(
  id: string,
  postId: string,
  muted: boolean,
): Promise<{ post_id: string; muted: boolean }> {
  const url = `${BASE}/${id}/posts/${postId}/mute`
  return muted ? postJson(url) : deleteJson(url)
}

export function markGroupNotificationsRead(): Promise<{ updated: number }> {
  return postJson(`${BASE}/notifications/read`)
}

export function fetchGroupInvites(cursor: string | null): Promise<CursorPage<GroupInvite>> {
  return getJson<CursorPage<GroupInvite>>(`${BASE}/invites${query({ cursor })}`)
}

export function acceptGroupInvite(inviteId: string): Promise<Group> {
  return postJson<Group>(`${BASE}/invites/${inviteId}/accept`)
}

export function declineGroupInvite(inviteId: string): Promise<{ id: string; declined: boolean }> {
  return postJson(`${BASE}/invites/${inviteId}/decline`)
}

export function fetchInviteCandidates(id: string, q: string): Promise<GroupInviteCandidate[]> {
  return getJson<GroupInviteCandidate[]>(`${BASE}/${id}/invites/candidates${query({ q })}`)
}

export function sendGroupInvites(id: string, profileIds: string[]): Promise<{ sent: number; skipped: number }> {
  return postJson(`${BASE}/${id}/invites`, { profile_ids: profileIds })
}

export function fetchGroupAdminSummary(id: string): Promise<GroupAdminSummary> {
  return getJson<GroupAdminSummary>(`${BASE}/${id}/admin`)
}

export function updateGroupSettings(id: string, input: GroupSettingsInput): Promise<Group> {
  const body = new FormData()
  for (const [key, value] of Object.entries(input)) {
    if (value === undefined || value === null) {
      continue
    }
    if (value instanceof File) {
      body.set(key, value)
    } else if (typeof value === 'boolean') {
      body.set(key, value ? '1' : '0')
    } else {
      body.set(key, String(value))
    }
  }
  return postJson<Group>(`${BASE}/${id}/settings`, body)
}

export function deleteGroup(id: string, name: string): Promise<{ id: string; deleted: boolean }> {
  return deleteJson(`${BASE}/${id}`, { data: { name } })
}

export function updateMemberRole(
  id: string,
  profileId: string,
  role: Exclude<GroupRole, 'founder'>,
): Promise<GroupMember> {
  return postJson<GroupMember>(`${BASE}/${id}/members/${profileId}/role`, { role })
}

export function removeGroupMember(id: string, profileId: string): Promise<{ profile_id: string; removed: boolean }> {
  return deleteJson(`${BASE}/${id}/members/${profileId}`)
}

export function fetchGroupBlocks(id: string, cursor: string | null): Promise<CursorPage<GroupBlock>> {
  return getJson<CursorPage<GroupBlock>>(`${BASE}/${id}/blocks${query({ cursor })}`)
}

export function fetchGroupPinned(id: string): Promise<GroupPost[]> {
  return getJson<GroupPost[]>(`${BASE}/${id}/pinned`, { skipAuthRedirect: true })
}

export function setGroupPostPinned(id: string, postId: string, pinned: boolean): Promise<GroupPost> {
  const url = `${BASE}/${id}/posts/${postId}/pin`
  return pinned ? postJson<GroupPost>(url) : deleteJson<GroupPost>(url)
}

export function setGroupPostLocked(id: string, postId: string, locked: boolean): Promise<GroupPost> {
  const url = `${BASE}/${id}/posts/${postId}/lock`
  return locked ? postJson<GroupPost>(url) : deleteJson<GroupPost>(url)
}

export function blockGroupAccount(
  id: string,
  target: { profile_id?: string; username?: string; remove_content?: boolean },
): Promise<GroupBlock> {
  return postJson<GroupBlock>(`${BASE}/${id}/blocks`, target)
}

export function unblockGroupAccount(id: string, blockId: string): Promise<{ id: string; deleted: boolean }> {
  return deleteJson(`${BASE}/${id}/blocks/${blockId}`)
}

export function fetchGroupLimits(id: string): Promise<GroupLimitEntry[]> {
  return getJson<GroupLimitEntry[]>(`${BASE}/${id}/limits`)
}

export function updateGroupLimits(id: string, profileId: string, limits: GroupLimits): Promise<GroupLimitEntry> {
  return postJson<GroupLimitEntry>(`${BASE}/${id}/limits/${profileId}`, limits)
}

export function fetchGroupActivity(id: string, cursor: string | null): Promise<CursorPage<GroupActivity>> {
  return getJson<CursorPage<GroupActivity>>(`${BASE}/${id}/activity${query({ cursor })}`)
}

export function fetchGroupReports(
  id: string,
  scope: 'open' | 'closed',
  cursor: string | null,
): Promise<CursorPage<GroupReport>> {
  return getJson<CursorPage<GroupReport>>(`${BASE}/${id}/reports${query({ scope, cursor })}`)
}

export function createGroupReport(
  id: string,
  itemType: 'post' | 'comment',
  itemId: string,
  type: GroupReportReason,
  comment = '',
): Promise<{ id: string; reported: boolean; forwarded_to: string | null }> {
  const note = comment.trim()
  return postJson(`${BASE}/${id}/reports`, {
    item_type: itemType,
    item_id: itemId,
    type,
    ...(note ? { comment: note } : {}),
  })
}

export function actOnGroupReport(
  id: string,
  reportId: string,
  action: 'dismiss' | 'delete' | 'sensitive',
): Promise<{ id: string; action: string; open: boolean }> {
  return postJson(`${BASE}/${id}/reports/${reportId}`, { action })
}
