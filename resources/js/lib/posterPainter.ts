import { toPoint } from '@/lib/focus'
import type { MediaFocus } from '@/types/pixelfed'
import { wave } from '@/utils/everyColor'

export const POSTER_FONT = '"Sofia Sans Extra Condensed", "Arial Narrow", sans-serif'
export const RECEIPT_FONT = '"VT323", monospace'

const TRACKING = -0.02
const COPY_LEADING = 1.1
const CAP_HEIGHT = 0.66

type Align = 'left' | 'right' | 'center'

export interface TextStyle {
  size: number
  weight?: 400 | 700 | 900
  font?: string
  tracking?: number
  color?: string
  align?: Align
}

export interface BlockStyle extends TextStyle {
  x: number
  width: number
  lines?: number
  top?: number
  middle?: number
  bottom?: number
  leading?: number
  height?: number
}

export interface Block {
  top: number
  bottom: number
  size: number
}

export interface Box {
  x: number
  y: number
  width: number
  height: number
}

export class PosterPainter {
  constructor(
    readonly context: CanvasRenderingContext2D,
    readonly width: number,
    readonly height: number,
    readonly scale: number,
    readonly leading: number,
  ) {
    context.setTransform(scale, 0, 0, scale, 0, 0)
    context.textBaseline = 'alphabetic'
    context.textAlign = 'left'
  }

  private use(style: TextStyle) {
    this.context.font = `${style.weight ?? 700} ${style.size}px ${style.font ?? POSTER_FONT}`
  }

  measure(text: string, style: TextStyle): number {
    this.use(style)
    return this.context.measureText(text).width + text.length * (style.tracking ?? 0) * style.size
  }

  line(text: string, x: number, baseline: number, style: TextStyle) {
    const width = this.measure(text, style)
    const left = style.align === 'right' ? x - width : style.align === 'center' ? x - width / 2 : x
    const step = (style.tracking ?? 0) * style.size
    this.use(style)
    this.context.fillStyle = style.color ?? '#000000'
    if (!step) {
      this.context.fillText(text, left, baseline)
      return
    }
    let before = ''
    for (const letter of text) {
      this.context.fillText(
        letter,
        left +
          this.context.measureText(before + letter).width -
          this.context.measureText(letter).width +
          before.length * step,
        baseline,
      )
      before += letter
    }
  }

  clip(text: string, width: number, style: TextStyle): string {
    if (this.measure(text, style) <= width) {
      return text
    }
    let letters = [...text]
    while (letters.length > 1 && this.measure(`${letters.join('')}…`, style) > width) {
      letters = letters.slice(0, -1)
    }
    return `${letters.join('').trimEnd()}…`
  }

  wrap(text: string, width: number, style: TextStyle): string[] {
    const lines: string[] = []
    for (const part of text.split('\n')) {
      let current = ''
      for (const word of part.split(' ')) {
        const next = current ? `${current} ${word}` : word
        if (current && this.measure(next, style) > width) {
          lines.push(current)
          current = word
        } else {
          current = next
        }
      }
      lines.push(current)
    }
    return lines
  }

  private fit(text: string, style: BlockStyle, leading: number): { size: number; lines: string[] } {
    const limit = style.lines ?? 2
    const attempt = (size: number) => {
      const sized = { ...style, size }
      const lines = this.wrap(text, style.width, sized)
      const height = ((lines.length - 1) * leading + CAP_HEIGHT) * size
      const fits =
        lines.length <= limit &&
        height <= (style.height ?? Infinity) &&
        lines.every((line) => this.measure(line, sized) <= style.width + 0.5)
      return { fits, lines }
    }

    const full = attempt(style.size)
    if (full.fits) {
      return { size: style.size, lines: full.lines }
    }
    let low = style.size * 0.08
    let high = style.size
    for (let step = 0; step < 14; step++) {
      const middle = (low + high) / 2
      if (attempt(middle).fits) {
        low = middle
      } else {
        high = middle
      }
    }
    return { size: low, lines: attempt(low).lines }
  }

  private balance(lines: string[], text: string, style: BlockStyle): string[] {
    if (lines.length < 2) {
      return lines
    }
    let low = style.width / 2
    let high = style.width
    for (let step = 0; step < 8; step++) {
      const middle = (low + high) / 2
      if (this.wrap(text, middle, style).length <= lines.length) {
        high = middle
      } else {
        low = middle
      }
    }
    return this.wrap(text, high, style)
  }

  private block(lines: string[], style: BlockStyle, size: number, leading: number): Block {
    const cap = CAP_HEIGHT * size
    const pitch = leading * size
    const height = (lines.length - 1) * pitch + cap
    const lowest = style.middle === undefined ? (style.bottom ?? this.height) : style.middle + height / 2
    const top = style.top ?? lowest - height
    const x =
      style.align === 'right' ? style.x + style.width : style.align === 'center' ? style.x + style.width / 2 : style.x
    lines.forEach((line, index) => this.line(line, x, top + cap + index * pitch, { ...style, size }))
    return { top, bottom: top + height, size }
  }

  poster(text: string, style: BlockStyle): Block {
    const full: BlockStyle = { weight: 900, tracking: TRACKING, ...style }
    const leading = style.leading ?? this.leading
    const { size, lines } = this.fit(text.toLocaleUpperCase(), full, leading)
    return this.block(lines, full, size, leading)
  }

  label(text: string, style: BlockStyle): Block {
    const full: BlockStyle = { weight: 900, tracking: TRACKING, lines: 1, ...style }
    const leading = style.leading ?? 0.9
    const { size, lines } = this.fit(text, full, leading)
    return this.block(lines, full, size, leading)
  }

  copy(text: string, style: BlockStyle): Block {
    if (!text) {
      const edge = style.top ?? style.bottom ?? this.height
      return { top: edge, bottom: edge, size: style.size }
    }
    const lines = this.balance(this.wrap(text, style.width, style), text, style)
    return this.block(lines, style, style.size, style.leading ?? COPY_LEADING)
  }

  snap(value: number): number {
    return Math.round(value * this.scale) / this.scale
  }

  fill(color: string, box: Box = { x: 0, y: 0, width: this.width, height: this.height }) {
    const left = this.snap(box.x)
    const top = this.snap(box.y)
    this.context.fillStyle = color
    this.context.fillRect(left, top, this.snap(box.x + box.width) - left, this.snap(box.y + box.height) - top)
  }

  stripes(colors: string[], box: Box, options: { low: number; high: number; offset?: number }) {
    colors.forEach((color, index) => {
      this.fill(color, {
        x: box.x + (box.width * index) / colors.length,
        y: box.y,
        width: box.width / colors.length,
        height: (box.height * wave((options.offset ?? 0) + index / colors.length, options.low, options.high)) / 100,
      })
    })
  }

  photo(image: HTMLImageElement | undefined, box: Box, focus: MediaFocus | null | undefined, fallback: string) {
    this.fill(fallback, box)
    if (!image?.naturalWidth) {
      return
    }
    const point = toPoint(focus) ?? { x: 0.5, y: 0.5 }
    const ratio = Math.max(box.width / image.naturalWidth, box.height / image.naturalHeight)
    const width = box.width / ratio
    const height = box.height / ratio
    this.context.drawImage(
      image,
      (image.naturalWidth - width) * point.x,
      (image.naturalHeight - height) * point.y,
      width,
      height,
      box.x,
      box.y,
      box.width,
      box.height,
    )
  }

  turned(degrees: number, x: number, y: number, draw: () => void) {
    this.context.save()
    this.context.translate(x, y)
    this.context.rotate((degrees * Math.PI) / 180)
    this.context.translate(-x, -y)
    draw()
    this.context.restore()
  }

  rounded(color: string, box: Box, radii: number | number[], edge?: string) {
    this.context.beginPath()
    this.context.roundRect(box.x, box.y, box.width, box.height, radii)
    this.context.fillStyle = color
    this.context.fill()
    if (edge) {
      this.context.strokeStyle = edge
      this.context.lineWidth = 1
      this.context.stroke()
    }
  }
}
