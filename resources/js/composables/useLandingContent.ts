import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Landing } from '@/api/instance'
import { useInstance } from '@/composables/useInstance'
import { appConfig } from '@/lib/config'
import { cropSrc, focusPosition, hasFocus } from '@/lib/focus'
import { copyText } from '@/lib/landingLayouts'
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

  const { t } = useI18n()

  function translateCopy(key: string, values: { domain: string }): string {
    return t(key === 'guidelines' ? 'helpcenter.communityGuidelines' : `webui.landing.copy.${key}`, values)
  }

  function text(key: string): string {
    return copyText(landing.value.layout, landing.value.copy, key, domain.value, description.value, translateCopy)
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
