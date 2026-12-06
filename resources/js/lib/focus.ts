import type { MediaFocus } from '@/types/pixelfed'

export interface FocusPoint {
  x: number
  y: number
}

export interface FocusShape {
  key: 'grid' | 'feed' | 'wide'
  label: string
  ratio: number
}

export const FOCUS_SHAPES: FocusShape[] = [
  { key: 'grid', label: 'Grid', ratio: 1 },
  { key: 'feed', label: 'Feed', ratio: 4 / 5 },
  { key: 'wide', label: 'Wide', ratio: 16 / 9 },
]

const unit = (value: number) => Math.min(1, Math.max(-1, value))
const fraction = (value: number) => Math.min(1, Math.max(0, value))
const round = (value: number) => {
  const rounded = Math.round(value * 100) / 100
  return rounded === 0 ? 0 : rounded
}

export function readFocus(value: unknown): MediaFocus | null {
  if (!value || typeof value !== 'object') {
    return null
  }
  const { x, y } = value as { x?: unknown; y?: unknown }
  const fx = Number(x)
  const fy = Number(y)
  if (!Number.isFinite(fx) || !Number.isFinite(fy)) {
    return null
  }
  const focus = { x: round(unit(fx)), y: round(unit(fy)) }
  return focus.x === 0 && focus.y === 0 ? null : focus
}

type WithFocus = { meta?: { focus?: unknown } | null; focus?: unknown } | null | undefined

export function mediaFocus(media: WithFocus): MediaFocus | null {
  return readFocus(media?.meta?.focus ?? media?.focus)
}

export function toPoint(focus: MediaFocus | null | undefined): FocusPoint | null {
  return focus ? { x: (unit(focus.x) + 1) / 2, y: (1 - unit(focus.y)) / 2 } : null
}

export function fromPoint(point: FocusPoint | null | undefined): MediaFocus | null {
  return point ? readFocus({ x: fraction(point.x) * 2 - 1, y: 1 - fraction(point.y) * 2 }) : null
}

export function clampPoint(point: FocusPoint): FocusPoint {
  return { x: fraction(point.x), y: fraction(point.y) }
}

export function sameFocus(a: MediaFocus | null | undefined, b: MediaFocus | null | undefined): boolean {
  const left = readFocus(a)
  const right = readFocus(b)
  return left?.x === right?.x && left?.y === right?.y
}

export function focusParam(focus: MediaFocus | null | undefined): string {
  const value = readFocus(focus)
  return value ? `${value.x},${value.y}` : '0,0'
}

export function pointPosition(point: FocusPoint | null | undefined): string | undefined {
  if (!point) {
    return undefined
  }
  const x = Math.round(fraction(point.x) * 1000) / 10
  const y = Math.round(fraction(point.y) * 1000) / 10
  return x === 50 && y === 50 ? undefined : `${x}% ${y}%`
}

export function focusPosition(media: WithFocus): string | undefined {
  return pointPosition(toPoint(mediaFocus(media)))
}

export function focusStyle(media: WithFocus): { objectPosition: string } | undefined {
  const position = focusPosition(media)
  return position ? { objectPosition: position } : undefined
}

type FocusMedia = {
  type?: string | null
  url?: string | null
  preview_url?: string | null
  meta?: { focus?: unknown } | null
  focus?: unknown
}

export function hasFocus(media: FocusMedia | null | undefined): boolean {
  return !!media && media.type !== 'video' && media.type !== 'gifv' && !!mediaFocus(media)
}

export function cropSrc(media: FocusMedia | null | undefined, preview?: string | null): string {
  const fallback = preview ?? media?.preview_url ?? media?.url ?? ''
  return hasFocus(media) && media?.url ? media.url : fallback
}

export function cropStyle(media: FocusMedia | null | undefined): { objectPosition: string } | undefined {
  return hasFocus(media) ? focusStyle(media) : undefined
}
