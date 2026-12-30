export type LandingLayoutKey = 'gallery' | 'server' | 'feed' | 'spotlight'

export interface LandingSectionDef {
  key: string
  label: string
  hint: string
  title?: string
}

export interface LandingCopyDef {
  key: string
  label: string
  max: number
  fallback: (domain: string, description: string) => string
  long?: boolean
  i18n?: string
}

export interface LandingLayoutDef {
  key: LandingLayoutKey
  label: string
  hint: string
  sections: LandingSectionDef[]
  copy: LandingCopyDef[]
}

export interface LandingLayoutConfig {
  sections: Record<string, boolean>
  options: Record<string, string | number | null>
  copy: Record<string, string>
}

export type LandingLayouts = Record<LandingLayoutKey, LandingLayoutConfig>

const TAGLINE = 'Share your photography with a community that values creativity, authenticity, and privacy.'

export const LOGO_GRADIENT =
  'linear-gradient(118deg, #ffb000 0%, #ff7725 14%, #ff5c34 26%, #eb0256 40%, #ff257e 50%, #a63fdb 62%, #0087ff 78%, #00fff0 90%, #03ff6e 100%)'

export const LANDING_GRADIENT = [
  'linear-gradient(180deg, rgb(17 17 19 / 0.32), rgb(17 17 19 / 0) 34%, rgb(17 17 19 / 0) 70%, rgb(17 17 19 / 0.22))',
  LOGO_GRADIENT,
].join(', ')

export const WHY_CARDS = [
  {
    icon: 'time-outline',
    title: 'Your feed, in order',
    text: 'Posts from people you follow, newest first. Nothing reshuffled.',
  },
  {
    icon: 'eye-off-outline',
    title: 'No ads, no tracking',
    text: 'Nothing is sold, and no third party watches what you look at.',
  },
  {
    icon: 'earth-outline',
    title: 'Part of the fediverse',
    text: 'Follow people on Mastodon and other servers from the same account.',
  },
] as const

export const LANDING_LAYOUTS: LandingLayoutDef[] = [
  {
    key: 'gallery',
    label: 'Gallery',
    hint: 'Photos fill the screen behind a sign up card',
    sections: [
      {
        key: 'popular',
        label: 'Popular photos',
        hint: 'Fill the background behind the sign up card',
        title: 'popular_title',
      },
      {
        key: 'creators',
        label: 'Featured Creators',
        hint: 'Below the sign up card, with their newest photo',
        title: 'creators_title',
      },
      { key: 'about', label: 'About', hint: 'Your server description and numbers', title: 'about_title' },
      {
        key: 'guidelines',
        label: 'Community Guidelines',
        hint: 'The first three, with a link to the rest',
        title: 'guidelines_title',
      },
    ],
    copy: [
      { key: 'headline', label: 'Headline', max: 80, fallback: (domain) => domain },
      {
        key: 'tagline',
        label: 'Tagline',
        max: 300,
        fallback: (_domain, description) => description || TAGLINE,
        long: true,
        i18n: 'tagline',
      },
      {
        key: 'popular_title',
        label: 'Caption',
        max: 80,
        fallback: (domain) => `Popular on ${domain} this week`,
        i18n: 'popular_on_domain',
      },
      { key: 'creators_title', label: 'Heading', max: 60, fallback: () => 'Featured Creators', i18n: 'creators' },
      { key: 'about_title', label: 'Heading', max: 60, fallback: (domain) => `About ${domain}.`, i18n: 'about' },
      {
        key: 'guidelines_title',
        label: 'Heading',
        max: 60,
        fallback: () => 'Community Guidelines',
        i18n: 'guidelines',
      },
    ],
  },
  {
    key: 'server',
    label: 'Server',
    hint: 'Your banner, numbers and who runs it',
    sections: [
      { key: 'banner', label: 'Banner', hint: 'Your server banner across the top' },
      { key: 'details', label: 'Server details', hint: 'Members, posts and how long you have been running' },
      { key: 'run_by', label: 'Run by', hint: 'Who visitors see running this server' },
      { key: 'popular', label: 'Popular photos', hint: 'A grid beside your Featured Creators', title: 'popular_title' },
      {
        key: 'creators',
        label: 'Featured Creators',
        hint: 'In the sidebar with a link to each profile',
        title: 'creators_title',
      },
      {
        key: 'guidelines',
        label: 'Community Guidelines',
        hint: 'In the sidebar, the first three',
        title: 'guidelines_title',
      },
    ],
    copy: [
      { key: 'headline', label: 'Headline', max: 80, fallback: (domain) => domain },
      {
        key: 'tagline',
        label: 'Tagline',
        max: 300,
        fallback: (_domain, description) => description || TAGLINE,
        long: true,
        i18n: 'tagline',
      },
      { key: 'popular_title', label: 'Heading', max: 60, fallback: () => 'Popular this week', i18n: 'popular' },
      { key: 'creators_title', label: 'Heading', max: 60, fallback: () => 'Featured Creators', i18n: 'creators' },
      {
        key: 'guidelines_title',
        label: 'Heading',
        max: 60,
        fallback: () => 'Community Guidelines',
        i18n: 'guidelines',
      },
    ],
  },
  {
    key: 'feed',
    label: 'Preview feed',
    hint: 'A feed visitors can scroll first',
    sections: [
      { key: 'popular', label: 'Popular tab', hint: 'Most liked photos from the past week' },
      { key: 'featured', label: 'Featured tab', hint: 'Recent posts from your Featured Creators' },
      { key: 'server', label: 'Server card', hint: 'Banner, description, numbers and sign up' },
      { key: 'creators', label: 'Featured Creators', hint: 'In the sidebar', title: 'creators_title' },
      {
        key: 'guidelines',
        label: 'Community Guidelines',
        hint: 'In the sidebar, the first three',
        title: 'guidelines_title',
      },
    ],
    copy: [
      { key: 'headline', label: 'Headline', max: 80, fallback: (domain) => domain },
      {
        key: 'tagline',
        label: 'Tagline',
        max: 300,
        fallback: (_domain, description) => description || TAGLINE,
        long: true,
        i18n: 'tagline',
      },
      { key: 'creators_title', label: 'Heading', max: 60, fallback: () => 'Featured Creators', i18n: 'creators' },
      {
        key: 'guidelines_title',
        label: 'Heading',
        max: 60,
        fallback: () => 'Community Guidelines',
        i18n: 'guidelines',
      },
    ],
  },
  {
    key: 'spotlight',
    label: 'Spotlight',
    hint: 'One creator up top, editorial',
    sections: [
      { key: 'spotlight', label: 'Spotlight', hint: 'One Featured Creator with a big photo at the top' },
      { key: 'popular', label: 'Popular photos', hint: 'A strip of six under the spotlight', title: 'popular_title' },
      { key: 'why', label: 'Why Pixelfed', hint: 'Three cards about what makes this place different' },
      { key: 'creators', label: 'Featured Creators', hint: 'Everyone else on your list', title: 'creators_title' },
      { key: 'join', label: 'Join band', hint: 'A closing sign up band with your numbers', title: 'join_title' },
    ],
    copy: [
      {
        key: 'headline',
        label: 'Headline',
        max: 120,
        fallback: () => 'Share your photography with a community that values creativity, authenticity, and privacy.',
        i18n: 'tagline',
      },
      {
        key: 'tagline',
        label: 'Tagline',
        max: 300,
        fallback: (domain) => `No ads, no third-party tracking. ${domain} is one of many Pixelfed servers.`,
        long: true,
        i18n: 'spotlight_tagline',
      },
      { key: 'popular_title', label: 'Heading', max: 60, fallback: () => 'Popular this week', i18n: 'popular' },
      ...WHY_CARDS.flatMap((card, index) => [
        {
          key: `why_${index + 1}_title`,
          label: `Card ${index + 1} title`,
          max: 60,
          fallback: () => card.title,
          i18n: `why_${index + 1}_title`,
        },
        {
          key: `why_${index + 1}_text`,
          label: `Card ${index + 1} text`,
          max: 200,
          fallback: () => card.text,
          i18n: `why_${index + 1}_text`,
        },
      ]),
      {
        key: 'creators_title',
        label: 'Heading',
        max: 60,
        fallback: () => 'More Featured Creators',
        i18n: 'more_creators',
      },
      { key: 'join_title', label: 'Heading', max: 80, fallback: (domain) => `Join ${domain}.`, i18n: 'join' },
    ],
  },
]

export const GRID_SIZES = [6, 9, 12] as const

export function layoutDef(key: string): LandingLayoutDef {
  return LANDING_LAYOUTS.find((layout) => layout.key === key) ?? LANDING_LAYOUTS[0]
}

export function copyDef(layout: string, key: string): LandingCopyDef | undefined {
  return layoutDef(layout).copy.find((item) => item.key === key)
}

export type CopyTranslator = (key: string, values: { domain: string }) => string

export function copyText(
  layout: string,
  copy: Record<string, string> | undefined,
  key: string,
  domain: string,
  description = '',
  translate?: CopyTranslator,
): string {
  const custom = copy?.[key]?.trim()
  if (custom) {
    return custom
  }
  const def = copyDef(layout, key)
  if (!def) {
    return ''
  }
  const fallback = def.fallback(domain, description)
  if (!def.i18n || !translate || fallback !== def.fallback(domain, '')) {
    return fallback
  }
  return translate(def.i18n, { domain })
}

export interface LandingDraft {
  layout: LandingLayoutKey
  layouts: LandingLayouts
  min_likes: number
  creators: string[]
}

export const LANDING_DRAFT_KEY = 'pf:admin:landing-draft'

const DRAFT_TTL = 12 * 60 * 60 * 1000

export function saveLandingDraft(draft: LandingDraft) {
  try {
    localStorage.setItem(LANDING_DRAFT_KEY, JSON.stringify({ at: Date.now(), draft }))
  } catch {}
}

export function readLandingDraft(): LandingDraft | null {
  try {
    const raw = JSON.parse(localStorage.getItem(LANDING_DRAFT_KEY) ?? 'null') as { at?: number; draft?: LandingDraft }
    if (!raw?.draft || typeof raw.at !== 'number' || Date.now() - raw.at > DRAFT_TTL) {
      return null
    }
    return raw.draft
  } catch {
    return null
  }
}
