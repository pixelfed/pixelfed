import { deleteJson, getJson, putJson } from '@/lib/http'

export type TranslationAuto = 'nowhere' | 'captions' | 'everywhere'

export interface TranslationConfig {
  enabled: boolean
  source: 'server' | 'mozilla'
  interface: string
  languages: string[]
  auto: TranslationAuto
}

export interface TranslationUsage {
  bytes: number
  files: number
  pairs: number
  last_used_at: string | null
}

export function fetchTranslationConfig(): Promise<TranslationConfig> {
  return getJson<TranslationConfig>('/api/v1.2/translation')
}

export function updateTranslationConfig(input: {
  languages?: string[]
  auto?: TranslationAuto
}): Promise<TranslationConfig> {
  return putJson<TranslationConfig>('/api/v1.2/translation', input)
}

export function fetchTranslationUsage(): Promise<TranslationUsage> {
  return getJson<TranslationUsage>('/api/v1.2/admin/settings/translation')
}

export function clearTranslationModels(): Promise<TranslationUsage> {
  return deleteJson<TranslationUsage>('/api/v1.2/admin/settings/translation')
}
