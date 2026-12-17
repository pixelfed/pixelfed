export interface EmojiSupport {
  version: number
  flags: boolean
}

const STORAGE_KEY = 'pf:emoji:support'
const SIZE = 24
const FONT = `${SIZE - 4}px "Apple Color Emoji","Segoe UI Emoji","Noto Color Emoji",sans-serif`
const FLAG = '\u{1F1E8}\u{1F1E6}'

function cached(latest: number): EmojiSupport | null {
  try {
    const stored = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null') as
      | (EmojiSupport & { agent: string; latest: number })
      | null
    return stored && stored.agent === navigator.userAgent && stored.latest === latest
      ? { version: stored.version, flags: stored.flags }
      : null
  } catch {
    return null
  }
}

function remember(support: EmojiSupport, latest: number) {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify({ ...support, latest, agent: navigator.userAgent }))
  } catch {
    return
  }
}

function probes(rows: [emoji: string, version: number][]): [version: number, emoji: string][] {
  const byVersion = new Map<number, string>()
  for (const [emoji, version] of rows) {
    const current = byVersion.get(version)
    if (!current || (Array.from(current).length > 1 && Array.from(emoji).length === 1)) {
      byVersion.set(version, emoji)
    }
  }
  return [...byVersion.entries()].toSorted((a, b) => b[0] - a[0])
}

export function detectSupport(rows: [emoji: string, version: number][]): EmojiSupport {
  const list = probes(rows)
  const latest = list[0]?.[0] ?? 0
  const everything = { version: latest, flags: true }
  const known = cached(latest)
  if (known) {
    return known
  }

  const canvas = document.createElement('canvas')
  canvas.width = SIZE * 3
  canvas.height = SIZE
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  if (!ctx) {
    return everything
  }
  ctx.font = FONT
  ctx.textBaseline = 'top'
  ctx.fillStyle = '#000'
  const single = ctx.measureText('\u{1F600}').width

  function draws(emoji: string): boolean {
    if (!ctx || ctx.measureText(emoji).width > single * 1.4) {
      return false
    }
    ctx.clearRect(0, 0, canvas.width, canvas.height)
    ctx.fillText(emoji, 0, 0)
    const data = ctx.getImageData(0, 0, SIZE, SIZE).data
    for (let index = 0; index < data.length; index += 4) {
      const red = data[index] ?? 0
      const green = data[index + 1] ?? 0
      const blue = data[index + 2] ?? 0
      if ((data[index + 3] ?? 0) > 0 && (Math.abs(red - green) > 16 || Math.abs(green - blue) > 16)) {
        return true
      }
    }
    return false
  }

  if (!single || !draws('\u{1F600}')) {
    return everything
  }

  const supported = list.find(([, emoji]) => draws(emoji))
  const support = { version: supported?.[0] ?? latest, flags: draws(FLAG) }
  remember(support, latest)
  return support
}
