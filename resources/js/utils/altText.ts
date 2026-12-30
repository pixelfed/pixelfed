import type { AltTextPhoto, AltTextSquare } from '@/types/altText'

const EXACT_FROM = 100

function compareIds(a: string, b: string): number {
  return a.length - b.length || (a < b ? -1 : a > b ? 1 : 0)
}

export function shareDigits(total: number): number {
  return total > EXACT_FROM ? 1 : 0
}

export function missingShare(missing: number, total: number): number {
  if (total === 0 || missing === 0) {
    return 0
  }
  const step = 10 ** -shareDigits(total)
  const share = Math.round(((missing / total) * 100) / step) * step
  return missing === total ? 100 : Math.min(100 - step, Math.max(step, share))
}

export function squareOf(squares: AltTextSquare[], photo: Pick<AltTextPhoto, 'id' | 'status_id'>): number {
  return squares.findIndex(({ last }) => {
    const order = compareIds(photo.status_id, last.status_id)
    return order > 0 || (order === 0 && compareIds(photo.id, last.id) <= 0)
  })
}
