import type {
  PortfolioColors,
  PortfolioDisplaySettings,
  PortfolioFont,
  PortfolioLayout,
  PortfolioMedia,
  PortfolioShape,
  PortfolioSpacing,
  PortfolioTemplate,
  PortfolioTheme,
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

export interface BackgroundPreset {
  key: string
  label: string
  tone: 'light' | 'dark'
  theme: PortfolioTheme
  colors: PortfolioColors
}

export const BACKGROUND_PRESETS: BackgroundPreset[] = [
  { key: 'white', label: 'White', tone: 'light', theme: 'light', colors: { ...THEME_COLORS.light } },
  {
    key: 'paper',
    label: 'Paper',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#f6f2ea', text: '#1d1b18', accent: '#8a5a2b' },
  },
  {
    key: 'linen',
    label: 'Linen',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#efe7da', text: '#24201b', accent: '#7a4e2d' },
  },
  {
    key: 'cream',
    label: 'Cream',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#f6efdd', text: '#231f17', accent: '#7f6118' },
  },
  {
    key: 'stone',
    label: 'Stone',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#ebebe7', text: '#1c1c1a', accent: '#56604b' },
  },
  {
    key: 'mist',
    label: 'Mist',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#eef1f4', text: '#161a1f', accent: '#335f88' },
  },
  {
    key: 'sky',
    label: 'Sky',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#e5eef7', text: '#13202c', accent: '#1b63a0' },
  },
  {
    key: 'sage',
    label: 'Sage',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#e6ede3', text: '#18211a', accent: '#41693f' },
  },
  {
    key: 'blush',
    label: 'Blush',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#f6e8e4', text: '#2a1a18', accent: '#a04a40' },
  },
  {
    key: 'lilac',
    label: 'Lilac',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#ede7f4', text: '#1f1a29', accent: '#634897' },
  },
  {
    key: 'butter',
    label: 'Butter',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#f4ecc9', text: '#24200f', accent: '#76600f' },
  },
  {
    key: 'fog',
    label: 'Fog',
    tone: 'light',
    theme: 'custom',
    colors: { background: '#dfe3dc', text: '#1a1d19', accent: '#4b5745' },
  },
  { key: 'black', label: 'Black', tone: 'dark', theme: 'dark', colors: { ...THEME_COLORS.dark } },
  {
    key: 'charcoal',
    label: 'Charcoal',
    tone: 'dark',
    theme: 'custom',
    colors: { background: '#26272a', text: '#f1f1ef', accent: '#e0b25c' },
  },
  {
    key: 'navy',
    label: 'Navy',
    tone: 'dark',
    theme: 'custom',
    colors: { background: '#1b2230', text: '#eef1f6', accent: '#8fb4ff' },
  },
  {
    key: 'forest',
    label: 'Forest',
    tone: 'dark',
    theme: 'custom',
    colors: { background: '#1f2a24', text: '#eef2ea', accent: '#c8a96a' },
  },
  {
    key: 'oxblood',
    label: 'Oxblood',
    tone: 'dark',
    theme: 'custom',
    colors: { background: '#3a1d1f', text: '#f7ece9', accent: '#e8a598' },
  },
]

export function matchingPreset(theme: PortfolioTheme, colors: PortfolioColors): BackgroundPreset | null {
  if (theme !== 'custom') {
    return BACKGROUND_PRESETS.find((preset) => preset.theme === theme) ?? null
  }
  return (
    BACKGROUND_PRESETS.find(
      (preset) =>
        preset.theme === 'custom' &&
        (Object.keys(preset.colors) as (keyof PortfolioColors)[]).every(
          (key) => preset.colors[key].toLowerCase() === colors[key].toLowerCase(),
        ),
    ) ?? null
  )
}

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
