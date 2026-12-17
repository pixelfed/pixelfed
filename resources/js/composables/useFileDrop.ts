import { onBeforeUnmount, onMounted, shallowRef } from 'vue'
import type { IconName } from '@/utils/ionicons'

export interface DropChoice {
  key: string
  icon: IconName
  label: string
  detail: string
  blocked?: boolean
  story?: boolean
  take: () => void
}

export interface DropSummary {
  photos: number
  videos: number
  other: number
  unknown: number
}

export type DropRoute =
  | { kind: 'off' }
  | { kind: 'owner'; take: (files: File[]) => void }
  | { kind: 'page'; choices: (files: File[]) => DropChoice[] }

interface Entry {
  id: symbol
  el: () => HTMLElement | null
  when: () => boolean
  owner: ((files: File[]) => void) | null
  choices: ((files: File[]) => DropChoice[]) | null
}

const entries = shallowRef<Entry[]>([])

export const dropDrag = shallowRef<{ kind: 'owner' | 'page'; summary: DropSummary } | null>(null)
export const dropPending = shallowRef<{ files: File[]; choices: DropChoice[] } | null>(null)

function register(entry: Omit<Entry, 'id'>) {
  const id = Symbol('drop')
  onMounted(() => {
    entries.value = [...entries.value, { ...entry, id }]
  })
  onBeforeUnmount(() => {
    entries.value = entries.value.filter((item) => item.id !== id)
  })
}

export function useDropTarget(
  el: () => HTMLElement | null,
  choices: (files: File[]) => DropChoice[],
  when: () => boolean = () => true,
) {
  register({ el, when, owner: null, choices })
}

export function useDropOwner(
  el: () => HTMLElement | null,
  take: (files: File[]) => void,
  when: () => boolean = () => true,
) {
  register({ el, when, owner: take, choices: null })
}

function topModal(): HTMLElement | null {
  const open = document.querySelectorAll<HTMLElement>('[aria-modal="true"]')
  return open.length > 0 ? open[open.length - 1] : null
}

export function resolveDrop(): DropRoute {
  const top = topModal()
  const live = entries.value.filter((entry) => {
    const el = entry.el()
    return !!el && el.isConnected && entry.when()
  })

  const owner = live
    .filter((entry) => {
      const el = entry.el() as HTMLElement
      return entry.owner && (!top || el.contains(top) || top.contains(el))
    })
    .at(-1)
  if (owner?.owner) {
    return { kind: 'owner', take: owner.owner }
  }

  const targets = live.filter((entry) => entry.choices && (!top || top.contains(entry.el() as HTMLElement)))
  if (top && targets.length === 0) {
    return { kind: 'off' }
  }
  return { kind: 'page', choices: (files) => targets.flatMap((entry) => entry.choices?.(files) ?? []) }
}

export function summarizeTypes(types: string[]): DropSummary {
  const summary: DropSummary = { photos: 0, videos: 0, other: 0, unknown: 0 }
  for (const type of types) {
    if (!type) {
      summary.unknown += 1
    } else if (type.startsWith('image/')) {
      summary.photos += 1
    } else if (type.startsWith('video/')) {
      summary.videos += 1
    } else {
      summary.other += 1
    }
  }
  return summary
}

function count(value: number, noun: string): string {
  return `${value} ${noun}${value === 1 ? '' : 's'}`
}

export function describeDrop(summary: DropSummary): string {
  const parts: string[] = []
  if (summary.photos) {
    parts.push(count(summary.photos, 'photo'))
  }
  if (summary.videos) {
    parts.push(count(summary.videos, 'video'))
  }
  const rest = summary.other + summary.unknown
  if (rest) {
    parts.push(parts.length ? count(rest, 'other file') : count(rest, 'file'))
  }
  return parts.join(' and ')
}

export function unpostable(summary: DropSummary): boolean {
  return summary.photos + summary.videos + summary.unknown === 0 && summary.other > 0
}

export function onePhotoChoice(
  files: File[],
  types: string[],
  noun: string,
  typesText = '',
): { blocked: boolean; detail: string; file: File | null } {
  if (files.length > 1) {
    return { blocked: true, detail: `${noun} take one photo at a time`, file: null }
  }
  const file = files[0]
  if (!file || !types.includes(file.type)) {
    let detail = "This file can't be added"
    if (file?.type.startsWith('video/')) {
      detail = `${noun} take photos only`
    } else if (file?.type.startsWith('image/') && typesText) {
      detail = `${noun} take ${typesText} photos`
    }
    return { blocked: true, detail, file: null }
  }
  return { blocked: false, detail: '', file }
}
