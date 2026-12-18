import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue'
import type { Landing } from '@/api/instance'
import { useInstance } from '@/composables/useInstance'
import { useI18n } from '@/i18n'
import { appConfig } from '@/lib/config'
import { cropSrc, focusPosition, hasFocus } from '@/lib/focus'
import { copyDef } from '@/lib/landingLayouts'
import type { Account, CustomEmoji, Status } from '@/types/pixelfed'
import { plainText } from '@/utils/statuses'

export interface LandingPhoto {
  key: string
  id: string
  acct: string
  username: string
  name: string
  emojis: CustomEmoji[]
  avatar: string
  src: string
  full: string
  position?: string
  alt: string
  likes: number
  aspect: number | null
  caption: string
  captionEmojis: CustomEmoji[]
  createdAt: string
}

export interface LandingPerson {
  key: string
  id: string
  acct: string
  name: string
  emojis: CustomEmoji[]
  avatar: string
  line: string
  bio: string
  cover: LandingPhoto
  more: LandingPhoto[]
}

export function landingPhoto(status: Status): LandingPhoto | null {
  const media = status.media_attachments?.find((item) => item.type === 'image')
  if (!media) {
    return null
  }
  const aspect = media.meta?.original?.aspect
  return {
    key: status.id,
    id: status.id,
    acct: status.account.acct,
    username: status.account.username,
    name: status.account.display_name || status.account.username,
    emojis: status.account.emojis ?? [],
    avatar: status.account.avatar,
    src: cropSrc(media),
    full: media.url,
    position: hasFocus(media) ? focusPosition(media) : undefined,
    alt: media.description ?? '',
    likes: status.favourites_count ?? 0,
    aspect: typeof aspect === 'number' && aspect > 0 ? aspect : null,
    caption: plainText(status),
    captionEmojis: status.emojis ?? [],
    createdAt: status.created_at,
  }
}

function photos(list: Status[]): LandingPhoto[] {
  return list.flatMap((status) => {
    const photo = landingPhoto(status)
    return photo ? [photo] : []
  })
}

function person(account: Account, cover: Status, more: Status[] = []): LandingPerson | null {
  const photo = landingPhoto(cover)
  if (!photo) {
    return null
  }
  return {
    key: account.id,
    id: account.id,
    acct: account.acct,
    name: account.display_name || account.username,
    emojis: account.emojis ?? [],
    avatar: account.avatar,
    line: account.note_text?.trim() || `@${account.acct}`,
    bio: account.note_text?.trim() ?? '',
    cover: photo,
    more: photos(more),
  }
}

export function useLandingContent(source: MaybeRefOrGetter<Landing>) {
  const { t } = useI18n()
  const instance = useInstance()
  const landing = computed(() => toValue(source))

  const domain = computed(() => instance.data.value?.uri || appConfig.domain)
  const canRegister = computed(() => instance.data.value?.registrations !== false)
  const rules = computed(() => (instance.data.value?.rules ?? []).slice(0, 3))
  const stats = computed(() => instance.data.value?.stats)
  const description = computed(() => {
    const raw = instance.data.value?.short_description || instance.data.value?.description || ''
    return new DOMParser().parseFromString(raw, 'text/html').body.textContent?.trim() ?? ''
  })

  const popular = computed(() => photos(landing.value.popular))
  const featured = computed(() => photos(landing.value.featured))
  const creators = computed(() =>
    landing.value.creators.flatMap(({ account, cover, more }) => {
      const item = person(account, cover, more)
      return item ? [item] : []
    }),
  )

  function on(key: string): boolean {
    return landing.value.sections[key] === true
  }

  function fallbackText(layout: string, key: string): string {
    const domainValue = { domain: domain.value }
    switch (`${layout}.${key}`) {
      case 'spotlight.headline':
        return t('landing.copy.spotlightHeadline')
      case 'spotlight.tagline':
        return t('landing.copy.spotlightTagline', domainValue)
      case 'spotlight.popular_title':
      case 'server.popular_title':
        return t('landing.copy.popularThisWeek')
      case 'spotlight.creators_title':
        return t('landing.copy.moreCreators')
      case 'spotlight.join_title':
        return t('landing.copy.join', domainValue)
      case 'spotlight.why_1_title':
        return t('landing.copy.why1Title')
      case 'spotlight.why_1_text':
        return t('landing.copy.why1Text')
      case 'spotlight.why_2_title':
        return t('landing.copy.why2Title')
      case 'spotlight.why_2_text':
        return t('landing.copy.why2Text')
      case 'spotlight.why_3_title':
        return t('landing.copy.why3Title')
      case 'spotlight.why_3_text':
        return t('landing.copy.why3Text')
      case 'gallery.popular_title':
        return t('landing.copy.galleryPopular', domainValue)
      case 'gallery.about_title':
        return t('landing.copy.about', domainValue)
      case 'gallery.tagline':
      case 'server.tagline':
      case 'feed.tagline':
        return t('landing.copy.tagline')
      default:
        break
    }
    if (key === 'creators_title') return t('landing.copy.creators')
    if (key === 'guidelines_title') return t('landing.copy.guidelines')
    return ''
  }

  function text(key: string): string {
    const custom = landing.value.copy?.[key]?.trim()
    if (custom) {
      return custom
    }
    const layout = landing.value.layout
    if (!copyDef(layout, key)) {
      return ''
    }
    if (key === 'headline' && layout !== 'spotlight') {
      return domain.value
    }
    if (key === 'tagline' && layout !== 'spotlight' && description.value) {
      return description.value
    }
    return fallbackText(layout, key)
  }

  const bannerFailed = ref<string | null>(null)
  const banner = computed(() => {
    const url = landing.value.banner
    return url && url !== bannerFailed.value ? url : null
  })

  function dropBanner() {
    bannerFailed.value = landing.value.banner
  }

  return {
    landing,
    domain,
    canRegister,
    rules,
    stats,
    description,
    popular,
    featured,
    creators,
    banner,
    dropBanner,
    on,
    text,
  }
}

export type LandingContent = ReturnType<typeof useLandingContent>
