import { getJson, postJson } from '@/lib/http'
import type { Account } from '@/types/pixelfed'
import type {
  StoryCarouselResponse,
  StoryNode,
  StoryPoll,
  StoryPollVotersPage,
  StoryReplyResult,
  StoryShareCard,
  StoryViewersPage,
} from '@/types/stories'

export function fetchStoryCarousel(): Promise<StoryCarouselResponse> {
  return getJson<StoryCarouselResponse>('/api/v1.2/stories/carousel')
}

export function markStorySeen(id: string): Promise<unknown> {
  return postJson('/api/v1.1/stories/seen', { id })
}

export function replyToStory(id: string, text: string, mediaId?: string): Promise<StoryReplyResult> {
  return postJson<StoryReplyResult>(`/api/v1.2/stories/${encodeURIComponent(id)}/reply`, {
    text,
    ...(mediaId ? { media_id: mediaId } : {}),
  })
}

export function publishStory(body: FormData): Promise<unknown> {
  return postJson('/api/v1.2/stories/publish', body)
}

export function deleteStory(id: string): Promise<unknown> {
  return postJson(`/api/v1.1/stories/self-expire/${encodeURIComponent(id)}`)
}

export function fetchStoryViewers(id: string, cursor: string | null): Promise<StoryViewersPage> {
  const params = new URLSearchParams({ sid: id })
  if (cursor) {
    params.set('cursor', cursor)
  }
  return getJson<StoryViewersPage>(`/api/v1.2/stories/viewers?${params}`)
}

export function searchStoryMentions(query: string): Promise<Account[]> {
  return getJson<Account[]>(`/api/v1.2/stories/mention-autocomplete?${new URLSearchParams({ q: query })}`)
}

export function fetchStoryShare(statusId: string): Promise<StoryShareCard> {
  return getJson<StoryShareCard>(`/api/v1.2/stories/share/${encodeURIComponent(statusId)}`)
}

export function fetchGroupStoryShare(postId: string): Promise<StoryShareCard> {
  return getJson<StoryShareCard>(`/api/v1.2/stories/share/groups/${encodeURIComponent(postId)}`)
}

export function fetchSharedStory(shareId: string): Promise<StoryNode> {
  return getJson<StoryNode>(`/api/v1.2/stories/shared/${encodeURIComponent(shareId)}`)
}

export function voteStoryPoll(id: string, choice: number): Promise<StoryPoll> {
  return postJson<StoryPoll>(`/api/v1.2/stories/${encodeURIComponent(id)}/poll/vote`, { choice })
}

export function fetchStoryPollVoters(id: string, cursor: string | null): Promise<StoryPollVotersPage> {
  const params = new URLSearchParams()
  if (cursor) {
    params.set('cursor', cursor)
  }
  const query = params.toString()
  return getJson<StoryPollVotersPage>(
    `/api/v1.2/stories/${encodeURIComponent(id)}/poll/voters${query ? `?${query}` : ''}`,
  )
}
