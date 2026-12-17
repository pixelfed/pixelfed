import type { ProfileLayout } from '@/types/pixelfed'

const STORAGE_KEY = 'pf:profile-layouts'
const LIMIT = 200
const LAYOUTS: readonly string[] = ['classic', 'centered', 'banner', 'compact']

function read(): Record<string, string> {
  try {
    const parsed: unknown = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '{}')
    return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? (parsed as Record<string, string>) : {}
  } catch {
    return {}
  }
}

export function rememberedLayout(acct: string): ProfileLayout {
  const value = read()[acct.toLowerCase()]
  return value && LAYOUTS.includes(value) ? (value as ProfileLayout) : 'classic'
}

export function rememberLayout(acct: string, layout: ProfileLayout) {
  const key = acct.toLowerCase()
  const layouts = read()
  if ((layouts[key] ?? 'classic') === layout) {
    return
  }
  delete layouts[key]
  if (layout !== 'classic') {
    layouts[key] = layout
  }
  const names = Object.keys(layouts)
  for (const name of names.slice(0, Math.max(0, names.length - LIMIT))) {
    delete layouts[name]
  }
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(layouts))
  } catch {}
}
