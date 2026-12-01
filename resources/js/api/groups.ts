import { deleteJson, getJson, postJson } from '@/lib/http'
import type {
  Group,
  GroupComment,
  GroupInput,
  GroupLikeState,
  GroupMember,
  GroupPost,
  GroupPostInput,
  GroupsConfig,
  GroupTopic,
} from '@/types/groups'
import type { CursorPage } from '@/types/pixelfed'

const BASE = '/api/v1.2/groups'

export type GroupSort = 'popular' | 'new'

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
  return getJson<GroupsConfig>(`${BASE}/config`)
}

export function fetchMyGroups(cursor: string | null): Promise<CursorPage<Group>> {
  return getJson<CursorPage<Group>>(`${BASE}/self${query({ cursor })}`)
}

export function fetchDiscoverGroups(
  category: string | null,
  sort: GroupSort,
  cursor: string | null,
): Promise<CursorPage<Group>> {
  return getJson<CursorPage<Group>>(`${BASE}/discover${query({ category, sort, cursor })}`)
}

export function fetchGroupsFeed(cursor: string | null): Promise<CursorPage<GroupPost>> {
  return getJson<CursorPage<GroupPost>>(`${BASE}/feed${query({ cursor })}`)
}

export function createGroup(input: GroupInput): Promise<Group> {
  const body = new FormData()
  body.set('name', input.name)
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
  return getJson<Group>(`${BASE}/${id}`)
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
  return getJson<GroupTopic[]>(`${BASE}/${id}/topics`)
}

export function fetchGroupPosts(id: string, cursor: string | null): Promise<CursorPage<GroupPost>> {
  return getJson<CursorPage<GroupPost>>(`${BASE}/${id}/posts${query({ cursor })}`)
}

export function fetchGroupMedia(id: string, cursor: string | null): Promise<CursorPage<GroupPost>> {
  return getJson<CursorPage<GroupPost>>(`${BASE}/${id}/media${query({ cursor })}`)
}

export function fetchGroupTopicPosts(id: string, tag: string, cursor: string | null): Promise<CursorPage<GroupPost>> {
  return getJson<CursorPage<GroupPost>>(`${BASE}/${id}/topics/${encodeURIComponent(tag)}${query({ cursor })}`)
}

export function fetchGroupMembers(
  id: string,
  role: 'all' | 'staff',
  cursor: string | null,
): Promise<CursorPage<GroupMember>> {
  return getJson<CursorPage<GroupMember>>(`${BASE}/${id}/members${query({ role, cursor })}`)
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
  input.media.forEach((file, index) => {
    body.append('media[]', file)
    body.append('alt[]', input.alt[index] ?? '')
  })
  return postJson<GroupPost>(`${BASE}/${id}/posts`, body)
}

export function fetchGroupPost(id: string, postId: string): Promise<GroupPost> {
  return getJson<GroupPost>(`${BASE}/${id}/posts/${postId}`)
}

export function deleteGroupPost(id: string, postId: string): Promise<{ id: string; deleted: boolean }> {
  return deleteJson(`${BASE}/${id}/posts/${postId}`)
}

export function likeGroupPost(id: string, postId: string, liked: boolean): Promise<GroupLikeState> {
  const url = `${BASE}/${id}/posts/${postId}/like`
  return liked ? postJson<GroupLikeState>(url) : deleteJson<GroupLikeState>(url)
}

export function fetchGroupComments(
  id: string,
  postId: string,
  parent: string | null,
  cursor: string | null,
): Promise<CursorPage<GroupComment>> {
  return getJson<CursorPage<GroupComment>>(`${BASE}/${id}/posts/${postId}/comments${query({ parent, cursor })}`)
}

export function createGroupComment(
  id: string,
  postId: string,
  content: string,
  inReplyTo: string | null,
): Promise<GroupComment> {
  return postJson<GroupComment>(`${BASE}/${id}/posts/${postId}/comments`, {
    content,
    in_reply_to_id: inReplyTo,
  })
}

export function deleteGroupComment(id: string, commentId: string): Promise<{ id: string; deleted: boolean }> {
  return deleteJson(`${BASE}/${id}/comments/${commentId}`)
}

export function likeGroupComment(id: string, commentId: string, liked: boolean): Promise<GroupLikeState> {
  const url = `${BASE}/${id}/comments/${commentId}/like`
  return liked ? postJson<GroupLikeState>(url) : deleteJson<GroupLikeState>(url)
}
