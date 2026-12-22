import { i18n } from '@/i18n'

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

function t(key: string, values: Record<string, unknown> = {}): string {
  return i18n.global.t(key, values)
}

function sec(key: string, label: () => string, hint: () => string, title?: string): LandingSectionDef {
  return {
    key,
    get label() {
      return label()
    },
    get hint() {
      return hint()
    },
    title,
  }
}

function field(
  key: string,
  label: () => string,
  max: number,
  fallback: LandingCopyDef['fallback'],
  long?: boolean,
): LandingCopyDef {
  return {
    key,
    get label() {
      return label()
    },
    max,
    fallback,
    long,
  }
}

function layout(
  key: LandingLayoutKey,
  label: () => string,
  hint: () => string,
  sections: LandingSectionDef[],
  copy: LandingCopyDef[],
): LandingLayoutDef {
  return {
    key,
    get label() {
      return label()
    },
    get hint() {
      return hint()
    },
    sections,
    copy,
  }
}

const creators = () => t('webui.landing.copy.creators')
const guidelines = () => t('webui.landing.copy.guidelines')
const popularPhotos = () => t('webui.landing.sections.popular_photos')
const headline = () => t('webui.landing.fields.headline')
const heading = () => t('webui.landing.fields.heading')
const tagline = () => t('webui.landing.fields.tagline')

const tagFallback: LandingCopyDef['fallback'] = (_domain, description) => description || t('webui.landing.copy.tagline')
const domainOnly: LandingCopyDef['fallback'] = (domain) => domain

export const LOGO_GRADIENT =
  'linear-gradient(118deg, #ffb000 0%, #ff7725 14%, #ff5c34 26%, #eb0256 40%, #ff257e 50%, #a63fdb 62%, #0087ff 78%, #00fff0 90%, #03ff6e 100%)'

export const LANDING_GRADIENT = [
  'linear-gradient(180deg, rgb(17 17 19 / 0.32), rgb(17 17 19 / 0) 34%, rgb(17 17 19 / 0) 70%, rgb(17 17 19 / 0.22))',
  LOGO_GRADIENT,
].join(', ')

export const WHY_CARDS = [{ icon: 'time-outline' }, { icon: 'eye-off-outline' }, { icon: 'earth-outline' }] as const

export const LANDING_LAYOUTS: LandingLayoutDef[] = [
  layout(
    'gallery',
    () => t('webui.landing.layouts.gallery'),
    () => t('webui.landing.layouts.gallery_hint'),
    [
      sec('popular', popularPhotos, () => t('webui.landing.sections.popular_gallery_hint'), 'popular_title'),
      sec('creators', creators, () => t('webui.landing.sections.creators_gallery_hint'), 'creators_title'),
      sec(
        'about',
        () => t('webui.common.about'),
        () => t('webui.landing.sections.about_hint'),
        'about_title',
      ),
      sec('guidelines', guidelines, () => t('webui.landing.sections.guidelines_gallery_hint'), 'guidelines_title'),
    ],
    [
      field('headline', headline, 80, domainOnly),
      field('tagline', tagline, 300, tagFallback, true),
      field(
        'popular_title',
        () => t('webui.landing.fields.caption'),
        80,
        (domain) => t('webui.landing.copy.popular_on_domain', { domain }),
      ),
      field('creators_title', heading, 60, () => t('webui.landing.copy.creators')),
      field('about_title', heading, 60, (domain) => t('webui.landing.copy.about', { domain })),
      field('guidelines_title', heading, 60, () => t('webui.landing.copy.guidelines')),
    ],
  ),
  layout(
    'server',
    () => t('webui.common.server'),
    () => t('webui.landing.layouts.server_hint'),
    [
      sec(
        'banner',
        () => t('webui.landing.sections.banner'),
        () => t('webui.landing.sections.banner_hint'),
      ),
      sec(
        'details',
        () => t('webui.landing.sections.server_details'),
        () => t('webui.landing.sections.details_hint'),
      ),
      sec(
        'run_by',
        () => t('webui.landing.sections.run_by'),
        () => t('webui.landing.sections.run_by_hint'),
      ),
      sec('popular', popularPhotos, () => t('webui.landing.sections.popular_server_hint'), 'popular_title'),
      sec('creators', creators, () => t('webui.landing.sections.creators_server_hint'), 'creators_title'),
      sec('guidelines', guidelines, () => t('webui.landing.sections.guidelines_sidebar_hint'), 'guidelines_title'),
    ],
    [
      field('headline', headline, 80, domainOnly),
      field('tagline', tagline, 300, tagFallback, true),
      field('popular_title', heading, 60, () => t('webui.landing.copy.popular')),
      field('creators_title', heading, 60, () => t('webui.landing.copy.creators')),
      field('guidelines_title', heading, 60, () => t('webui.landing.copy.guidelines')),
    ],
  ),
  layout(
    'feed',
    () => t('webui.landing.layouts.feed'),
    () => t('webui.landing.layouts.feed_hint'),
    [
      sec(
        'popular',
        () => t('webui.landing.sections.popular_tab'),
        () => t('webui.landing.sections.popular_tab_hint'),
      ),
      sec(
        'featured',
        () => t('webui.landing.sections.featured_tab'),
        () => t('webui.landing.sections.featured_tab_hint'),
      ),
      sec(
        'server',
        () => t('webui.landing.sections.server_card'),
        () => t('webui.landing.sections.server_card_hint'),
      ),
      sec('creators', creators, () => t('webui.landing.sections.creators_feed_hint'), 'creators_title'),
      sec('guidelines', guidelines, () => t('webui.landing.sections.guidelines_sidebar_hint'), 'guidelines_title'),
    ],
    [
      field('headline', headline, 80, domainOnly),
      field('tagline', tagline, 300, tagFallback, true),
      field('creators_title', heading, 60, () => t('webui.landing.copy.creators')),
      field('guidelines_title', heading, 60, () => t('webui.landing.copy.guidelines')),
    ],
  ),
  layout(
    'spotlight',
    () => t('webui.landing.layouts.spotlight'),
    () => t('webui.landing.layouts.spotlight_hint'),
    [
      sec(
        'spotlight',
        () => t('webui.landing.layouts.spotlight'),
        () => t('webui.landing.sections.spotlight_hint'),
      ),
      sec('popular', popularPhotos, () => t('webui.landing.sections.popular_spotlight_hint'), 'popular_title'),
      sec(
        'why',
        () => t('webui.landing.sections.why_pixelfed'),
        () => t('webui.landing.sections.why_hint'),
      ),
      sec('creators', creators, () => t('webui.landing.sections.creators_spotlight_hint'), 'creators_title'),
      sec(
        'join',
        () => t('webui.landing.sections.join_band'),
        () => t('webui.landing.sections.join_hint'),
        'join_title',
      ),
    ],
    [
      field('headline', headline, 120, () => t('webui.landing.copy.tagline')),
      field('tagline', tagline, 300, (domain) => t('webui.landing.copy.spotlight_tagline', { domain }), true),
      field('popular_title', heading, 60, () => t('webui.landing.copy.popular')),
      field(
        'why_1_title',
        () => t('webui.landing.fields.card_title', { number: 1 }),
        60,
        () => t('webui.landing.copy.why_1_title'),
      ),
      field(
        'why_1_text',
        () => t('webui.landing.fields.card_text', { number: 1 }),
        200,
        () => t('webui.landing.copy.why_1_text'),
      ),
      field(
        'why_2_title',
        () => t('webui.landing.fields.card_title', { number: 2 }),
        60,
        () => t('webui.landing.copy.why_2_title'),
      ),
      field(
        'why_2_text',
        () => t('webui.landing.fields.card_text', { number: 2 }),
        200,
        () => t('webui.landing.copy.why_2_text'),
      ),
      field(
        'why_3_title',
        () => t('webui.landing.fields.card_title', { number: 3 }),
        60,
        () => t('webui.landing.copy.why_3_title'),
      ),
      field(
        'why_3_text',
        () => t('webui.landing.fields.card_text', { number: 3 }),
        200,
        () => t('webui.landing.copy.why_3_text'),
      ),
      field('creators_title', heading, 60, () => t('webui.landing.copy.more_creators')),
      field('join_title', heading, 80, (domain) => t('webui.landing.copy.join', { domain })),
    ],
  ),
]

export const GRID_SIZES = [6, 9, 12] as const

export function layoutDef(key: string): LandingLayoutDef {
  return LANDING_LAYOUTS.find((layout) => layout.key === key) ?? LANDING_LAYOUTS[0]
}

export function copyDef(layout: string, key: string): LandingCopyDef | undefined {
  return layoutDef(layout).copy.find((item) => item.key === key)
}

export function copyText(
  layout: string,
  copy: Record<string, string> | undefined,
  key: string,
  domain: string,
  description = '',
): string {
  const custom = copy?.[key]?.trim()
  if (custom) {
    return custom
  }
  return copyDef(layout, key)?.fallback(domain, description) ?? ''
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
