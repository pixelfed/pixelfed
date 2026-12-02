import { getJson, postJson } from '@/lib/http'
import type { Account } from '@/types/pixelfed'
import type { StoryCarouselResponse, StoryViewersPage } from '@/types/stories'

export function fetchStoryCarousel(): Promise<StoryCarouselResponse> {
  return getJson<StoryCarouselResponse>('/api/v1.2/stories/carousel')
}

export function markStorySeen(id: string): Promise<unknown> {
  return postJson('/api/v1.1/stories/seen', { id })
}

export function replyToStory(id: string, caption: string): Promise<unknown> {
  return postJson('/api/v1.1/stories/comment', { sid: id, caption })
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
