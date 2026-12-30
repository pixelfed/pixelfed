import { isAxiosError } from 'axios'
import type { SensitiveLabel, SensitiveProfileLabels } from '@/types/pixelfed'

export const SENSITIVE_LABELS: { key: SensitiveLabel; label: string }[] = [
  { key: 'nudity', label: 'Nudity' },
  { key: 'sexual', label: 'Sexual content' },
  { key: 'violence', label: 'Graphic violence' },
  { key: 'other', label: 'Other' },
]

export const SENSITIVE_NOTE_MAX = 40

export const SENSITIVE_SEEN_MS = 24 * 60 * 60 * 1000

const STORAGE_KEY = 'pf:sensitive-profiles:seen'

export interface SensitiveWall {
  acct: string | null
  labels: SensitiveProfileLabels | null
}

export function sensitiveLabelText(value: SensitiveProfileLabels | null | undefined): string[] {
  if (!value) {
    return []
  }
  return SENSITIVE_LABELS.filter((item) => value.labels.includes(item.key)).map((item) =>
    item.key === 'other' && value.note ? `Other: ${value.note}` : item.label,
  )
}

export function sameSensitiveLabels(a: SensitiveLabel[], b: SensitiveLabel[]): boolean {
  return a.toSorted().join(',') === b.toSorted().join(',')
}

function readSeen(): Record<string, number> {
  try {
    const parsed: unknown = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '{}')
    return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? (parsed as Record<string, number>) : {}
  } catch {
    return {}
  }
}

export function sensitiveProfileSeen(id: string, now = Date.now()): boolean {
  const until = readSeen()[id]
  return typeof until === 'number' && until > now
}

export function rememberSensitiveProfile(id: string, now = Date.now()): void {
  const next: Record<string, number> = {}
  for (const [key, until] of Object.entries(readSeen())) {
    if (typeof until === 'number' && until > now) {
      next[key] = until
    }
  }
  next[id] = now + SENSITIVE_SEEN_MS
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(next))
  } catch {}
}

export function sensitiveWall(error: unknown): SensitiveWall | null {
  if (!isAxiosError(error) || error.response?.status !== 403) {
    return null
  }
  const data = error.response.data as {
    error?: string
    acct?: string | null
    sensitive_profile?: SensitiveProfileLabels | null
  }
  if (data?.error !== 'sensitive_profile') {
    return null
  }
  return { acct: data.acct ?? null, labels: data.sensitive_profile ?? null }
}
