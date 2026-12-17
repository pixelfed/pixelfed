import { getJson, patchJson } from '@/lib/http'
import type { CustomEmoji } from '@/types/pixelfed'

export interface EmojiPreferences {
  skin_tone: number
  half_life_days: number
  frequent: { emoji: string; score: number }[]
}

export interface EmojiPreferencesInput {
  skin_tone?: number
  uses?: { emoji: string; count: number }[]
}

export function fetchCustomEmojis(): Promise<CustomEmoji[]> {
  return getJson<CustomEmoji[]>('/api/v1/custom_emojis')
}

export function fetchEmojiPreferences(): Promise<EmojiPreferences> {
  return getJson<EmojiPreferences>('/api/v1.2/emoji/preferences')
}

export function updateEmojiPreferences(body: EmojiPreferencesInput): Promise<EmojiPreferences> {
  return patchJson<EmojiPreferences>('/api/v1.2/emoji/preferences', body)
}
