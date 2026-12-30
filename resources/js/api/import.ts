import { getJson, http, postJson } from '@/lib/http'
import type { Status } from '@/types/pixelfed'

export interface ImportConfig {
  enabled: boolean
  limits: { max_posts: number; max_attempts: number }
  allow_video_posts: boolean
  allow_image_webp: boolean
  permissions: {
    admins_only: boolean
    admin_follows_only: boolean
    min_account_age: number
    min_follower_count: number
  }
  allowed: boolean
}

export interface ImportCounts {
  processing_count: number
  finished_count: number
}

export interface InstagramMedia {
  uri: string
  title?: string
  creation_timestamp?: number
  media_metadata?: unknown
}

export interface InstagramPost {
  title?: string
  creation_timestamp?: number
  uri?: string
  media: InstagramMedia[]
}

export interface ImportedPosts {
  data: Status[]
  meta?: { next_cursor?: string | null }
}

export function fetchImportConfig(): Promise<ImportConfig> {
  return getJson<ImportConfig>('/api/local/import/ig/config')
}

export function fetchImportedFiles(): Promise<string[]> {
  return postJson<string[]>('/api/local/import/ig/existing')
}

export function fetchImportCounts(): Promise<ImportCounts> {
  return postJson<ImportCounts>('/api/local/import/ig/processing')
}

export function fetchImportedPosts(cursor: string | null): Promise<ImportedPosts> {
  return postJson<ImportedPosts>('/api/local/import/ig/posts', cursor ? { cursor } : undefined)
}

export async function uploadImportMedia(files: File[]): Promise<void> {
  const body = new FormData()
  files.forEach((file, index) => body.append(`file[${index}]`, file, file.name))
  await http.post('/api/local/import/ig/media', body, { timeout: 0 })
}

export function submitImportPosts(
  files: InstagramPost[],
): Promise<{ success: boolean; msg: string; errors: string[] }> {
  return postJson('/api/local/import/ig', { files }, { timeout: 0 })
}
