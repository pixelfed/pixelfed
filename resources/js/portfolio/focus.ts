import type { PortfolioMedia } from './types'

export function focusPosition(media: { focus?: PortfolioMedia['focus'] } | null | undefined): string | undefined {
  const x = Number(media?.focus?.x)
  const y = Number(media?.focus?.y)
  if (!Number.isFinite(x) || !Number.isFinite(y) || (x === 0 && y === 0)) {
    return undefined
  }
  const clamp = (value: number) => Math.min(1, Math.max(-1, value))
  return `${Math.round(((clamp(x) + 1) / 2) * 1000) / 10}% ${Math.round(((1 - clamp(y)) / 2) * 1000) / 10}%`
}

export function cropSrc(media: PortfolioMedia | null | undefined): string {
  if (!media) {
    return ''
  }
  return media.type === 'image' && focusPosition(media) ? media.url : media.preview_url
}
