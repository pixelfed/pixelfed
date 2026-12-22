import { i18n } from '@/i18n'
import type { Translate } from '@/i18n/translate'
import { plainText } from './emoji'
import { focusPosition } from './focus'
import type {
  PortfolioAccount,
  PortfolioCover,
  PortfolioDisplaySettings,
  PortfolioGallery,
  PortfolioPost,
  PortfolioUrls,
} from './types'

export interface PortfolioViewModel {
  account: PortfolioAccount
  settings: PortfolioDisplaySettings
  galleries: PortfolioGallery[]
  cover: PortfolioCover | null
  urls: PortfolioUrls
  galleryId: string | null
  posts: PortfolioPost[]
  loading: boolean
  done: boolean
  interactive: boolean
}

export interface PortfolioLink {
  key: 'profile' | 'website' | 'cv' | 'rss'
  label: string
  href: string
}

export function displayTitle(model: Pick<PortfolioViewModel, 'account' | 'settings'>): string {
  return model.settings.title || model.account.display_name || model.account.username
}

export function plainTitle(model: Pick<PortfolioViewModel, 'account' | 'settings'>): string {
  return plainText(displayTitle(model), model.account.emojis) || model.account.username
}

export function displayTagline(model: Pick<PortfolioViewModel, 'account' | 'settings'>): string | null {
  if (model.settings.tagline) {
    return model.settings.tagline
  }
  return model.settings.show_bio ? model.account.bio : null
}

export function displayBio(model: Pick<PortfolioViewModel, 'account' | 'settings'>): string | null {
  return model.settings.show_bio && model.settings.tagline ? model.account.bio : null
}

export function displayStatement(model: Pick<PortfolioViewModel, 'settings' | 'galleryId'>): string | null {
  return model.galleryId ? null : model.settings.statement
}

export const CV_LABEL = 'CV'

export function cvLabel(settings: Pick<PortfolioDisplaySettings, 'cv_label'>, t: Translate = i18n.global.t): string {
  return settings.cv_label?.trim() || t('webui.portfolio.model.cv_label')
}

export function profileHandle(model: Pick<PortfolioViewModel, 'account' | 'urls'>): string | null {
  if (model.account.handle) {
    return model.account.handle
  }
  try {
    return model.urls.profile ? `@${model.account.username}@${new URL(model.urls.profile).host}` : null
  } catch {
    return null
  }
}

export function displayAvatar(model: Pick<PortfolioViewModel, 'account' | 'settings'>): string | null {
  return model.settings.show_avatar ? model.account.avatar : null
}

export function portfolioLinks(
  model: Pick<PortfolioViewModel, 'account' | 'settings' | 'urls'>,
  t: Translate = i18n.global.t,
): PortfolioLink[] {
  const links: PortfolioLink[] = []
  if (model.settings.show_profile_button && model.urls.profile) {
    links.push({ key: 'profile', label: profileHandle(model) ?? t('webui.common.profile'), href: model.urls.profile })
  }
  if (model.settings.show_website && model.account.website) {
    links.push({ key: 'website', label: t('webui.common.website'), href: model.account.website })
  }
  if (model.settings.cv) {
    links.push({ key: 'cv', label: cvLabel(model.settings, t), href: '' })
  }
  if (model.settings.rss_enabled && model.settings.show_rss_button && model.urls.rss) {
    links.push({ key: 'rss', label: 'RSS', href: model.urls.rss })
  }
  return links
}

export function activeGallery(model: Pick<PortfolioViewModel, 'galleries' | 'galleryId'>): PortfolioGallery | null {
  return model.galleryId ? (model.galleries.find((gallery) => gallery.id === model.galleryId) ?? null) : null
}

export function coverImage(model: Pick<PortfolioViewModel, 'cover' | 'posts'>): string | null {
  if (model.cover) {
    return model.cover.url
  }
  const first = model.posts.find((post) => !post.sensitive && post.media[0]?.type === 'image')
  return first?.media[0]?.url ?? null
}

export function coverPosition(model: Pick<PortfolioViewModel, 'cover' | 'posts'>): string | undefined {
  if (model.cover) {
    return focusPosition(model.cover)
  }
  const first = model.posts.find((post) => !post.sensitive && post.media[0]?.type === 'image')
  return focusPosition(first?.media[0])
}

export function hostOf(url: string | null | undefined): string {
  if (!url) {
    return ''
  }
  try {
    return new URL(url).host
  } catch {
    return ''
  }
}
