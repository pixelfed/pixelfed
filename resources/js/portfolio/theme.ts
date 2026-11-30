import type {
  PortfolioDisplaySettings,
  PortfolioFont,
  PortfolioLayout,
  PortfolioMedia,
  PortfolioShape,
  PortfolioSpacing,
  PortfolioTemplate,
} from './types'

export const FONT_STACKS: Record<PortfolioFont, { family: string; weight: string; tracking: string }> = {
  sans: {
    family: "'Inter Tight Variable', 'Inter Tight', 'Inter Variable', system-ui, sans-serif",
    weight: '700',
    tracking: '-0.035em',
  },
  serif: {
    family: "'Newsreader Variable', Newsreader, Georgia, 'Times New Roman', serif",
    weight: '400',
    tracking: '-0.02em',
  },
  mono: {
    family: "'JetBrains Mono Variable', 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace",
    weight: '500',
    tracking: '-0.03em',
  },
}

export const THEME_COLORS = {
  light: { background: '#ffffff', text: '#111113', accent: '#0066cc' },
  dark: { background: '#0b0b0c', text: '#f5f5f7', accent: '#4da3ff' },
} as const

export const GAPS: Record<PortfolioSpacing, number> = {
  none: 0,
  small: 6,
  large: 20,
}

export const TEMPLATE_DEFAULTS: Record<
  PortfolioTemplate,
  Pick<PortfolioDisplaySettings, 'layout' | 'columns' | 'shape' | 'spacing' | 'theme' | 'font'>
> = {
  gallery: { layout: 'grid', columns: 3, shape: 'square', spacing: 'small', theme: 'light', font: 'sans' },
  editorial: { layout: 'rows', columns: 3, shape: 'original', spacing: 'large', theme: 'light', font: 'serif' },
  darkroom: { layout: 'masonry', columns: 4, shape: 'original', spacing: 'small', theme: 'dark', font: 'sans' },
  index: { layout: 'masonry', columns: 3, shape: 'original', spacing: 'large', theme: 'light', font: 'sans' },
}

export function themeStyle(settings: Pick<PortfolioDisplaySettings, 'colors' | 'font' | 'spacing'>) {
  const { background, text, accent } = settings.colors
  const font = FONT_STACKS[settings.font] ?? FONT_STACKS.sans

  return {
    '--pf-bg': background,
    '--pf-ink': text,
    '--pf-accent': accent,
    '--pf-mute': `color-mix(in srgb, ${text} 64%, ${background})`,
    '--pf-line': `color-mix(in srgb, ${text} 13%, ${background})`,
    '--pf-tile': `color-mix(in srgb, ${text} 6%, ${background})`,
    '--pf-display': font.family,
    '--pf-display-weight': font.weight,
    '--pf-display-tracking': font.tracking,
    '--pf-gap': `${GAPS[settings.spacing] ?? GAPS.small}px`,
    colorScheme: isDark(background) ? 'dark' : 'light',
  }
}

export function isDark(hex: string): boolean {
  const value = hex.replace('#', '')
  if (value.length !== 6) {
    return false
  }
  const r = parseInt(value.slice(0, 2), 16)
  const g = parseInt(value.slice(2, 4), 16)
  const b = parseInt(value.slice(4, 6), 16)
  return 0.2126 * r + 0.7152 * g + 0.0722 * b < 128
}

export function mediaAspect(media?: PortfolioMedia | null): number {
  if (!media?.width || !media?.height) {
    return 1
  }
  return Math.min(2.2, Math.max(0.5, media.width / media.height))
}

export function tileAspect(shape: PortfolioShape, media?: PortfolioMedia | null): number {
  if (shape === 'square') {
    return 1
  }
  if (shape === 'portrait') {
    return 0.8
  }
  return mediaAspect(media)
}

export function fitColumns(layout: PortfolioLayout, columns: number, width: number): number {
  if (!width) {
    return columns
  }
  if (width < 360) {
    return Math.min(columns, 2)
  }
  if (width < 640) {
    return layout === 'masonry' ? Math.min(columns, 2) : Math.min(columns, 3)
  }
  if (width < 900) {
    return Math.min(columns, 3)
  }
  return columns
}

export const THEME_FALLBACK: Pick<PortfolioDisplaySettings, 'colors' | 'font' | 'spacing'> = {
  colors: { background: '#ffffff', text: '#111113', accent: '#0066cc' },
  font: 'sans',
  spacing: 'small',
}
