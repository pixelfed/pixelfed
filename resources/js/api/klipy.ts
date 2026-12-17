import { getJson, postJson } from '@/lib/http'
import type { MediaAttachment } from '@/types/pixelfed'

export type KlipyType = 'gifs' | 'stickers' | 'memes' | 'clips'

export interface KlipySource {
  url: string
  mime: string
  width: number
  height: number
}

export interface KlipyItem {
  type: KlipyType
  id: string
  slug: string
  title: string
  width: number
  height: number
  preview: { url: string; width: number; height: number }
  poster: string | null
  sources: KlipySource[]
  signature: string
}

export interface KlipyPage {
  items: KlipyItem[]
  page: number
  has_next: boolean
}

export function fetchKlipy(type: KlipyType, query: string, page: number, signal?: AbortSignal): Promise<KlipyPage> {
  const term = query.trim()
  const path = term
    ? `/api/v1.2/klipy/${type}/search?q=${encodeURIComponent(term)}&page=${page}`
    : `/api/v1.2/klipy/${type}/trending?page=${page}`
  return getJson<KlipyPage>(path, { signal })
}

export function attachKlipy(item: KlipyItem, description?: string): Promise<MediaAttachment> {
  return postJson<MediaAttachment>('/api/v1.2/klipy/media', { item, description: description || undefined })
}
