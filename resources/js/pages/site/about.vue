<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import BrandLogo from '@/components/BrandLogo.vue'
import EmojiText from '@/components/EmojiText.vue'
import RichText from '@/components/RichText.vue'
import SiteFooter from '@/components/SiteFooter.vue'
import { useStartConversation } from '@/composables/useDirect'
import { useInstance } from '@/composables/useInstance'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { brand } from '@/lib/brand'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import { LANDING_GRADIENT } from '@/lib/landingLayouts'
import { formatCount } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'
import { videoRule } from '@/utils/media'

interface Feature {
  key: string
  icon: IconName
  title: string
  text: string
}

interface Fact {
  key: string
  icon: IconName
  label: string
  value: string
  href?: string
  wide?: boolean
}

const RULES_SHOWN = 5
const RELEASES = 'https://github.com/pixelfed/pixelfed/releases'

const router = useRouter()
const instance = useInstance()
const { config, limits } = useSiteConfig()
const { user } = useSession()
const start = useStartConversation()

const info = computed(() => instance.data.value)
const domain = computed(() => info.value?.uri || appConfig.domain)
const title = computed(() => info.value?.title || appConfig.name)
const canRegister = computed(() => info.value?.registrations !== false)
const summary = computed(() => plainText(info.value?.short_description))

const description = computed(() => {
  const raw = info.value?.description?.trim() ?? ''
  return raw && plainText(raw) !== summary.value ? raw : ''
})
const descriptionIsHtml = computed(() => /<[a-z][^>]*>/i.test(description.value))

const brokenBanner = ref<string | null>(null)
const banner = computed(() => {
  const url = info.value?.thumbnail
  return url && !url.endsWith('headers/default.jpg') && url !== brokenBanner.value ? url : null
})

const version = computed(() => info.value?.version?.match(/Pixelfed ([^)\s]+)/)?.[1] ?? '')

const language = computed(() => {
  const code = info.value?.languages?.[0]
  if (!code) {
    return ''
  }
  try {
    return new Intl.DisplayNames(undefined, { type: 'language' }).of(code) ?? code
  } catch {
    return code
  }
})

const signups = computed(() => {
  if (!canRegister.value) {
    return 'Closed'
  }
  return info.value?.approval_required ? 'Open, with approval' : 'Open, no approval needed'
})

const facts = computed<Fact[]>(() => {
  const stats = info.value?.stats
  const list: Fact[] = []

  if (stats) {
    list.push(
      { key: 'people', icon: 'people-outline', label: 'People', value: formatCount(stats.user_count) },
      { key: 'posts', icon: 'images-outline', label: 'Posts', value: formatCount(stats.status_count) },
    )
    if (config.value?.activitypub?.enabled !== false && stats.domain_count > 0) {
      list.push({
        key: 'servers',
        icon: 'earth-outline',
        label: 'Connected servers',
        value: formatCount(stats.domain_count),
      })
    }
  }

  list.push({ key: 'signups', icon: 'person-add-outline', label: 'Sign-ups', value: signups.value })

  if (language.value) {
    list.push({ key: 'language', icon: 'chatbubble-outline', label: 'Language', value: language.value, wide: true })
  }

  list.push({
    key: 'software',
    icon: 'server-outline',
    label: 'Software',
    value: version.value ? `Pixelfed ${version.value}` : 'Pixelfed',
    href: /^\d+\.\d+\.\d+$/.test(version.value) ? `${RELEASES}/tag/v${version.value}` : RELEASES,
    wide: true,
  })

  return list
})

const rules = computed(() => info.value?.rules ?? [])
const showAllRules = ref(false)
const shownRules = computed(() => (showAllRules.value ? rules.value : rules.value.slice(0, RULES_SHOWN)))

const contact = computed(() => info.value?.contact_account ?? null)
const email = computed(() => info.value?.email?.trim() || '')
const hasContact = computed(() => !!contact.value || !!email.value)
const canMessage = computed(() => !!user.value && !!contact.value && contact.value.id !== user.value.id)
const messageError = computed(() => (start.isError.value ? getErrorMessage(start.error.value) : ''))

const features = computed<Feature[]>(() => {
  const flags = config.value?.features
  const video = !!flags?.video
  const list: Feature[] = [
    {
      key: 'albums',
      icon: 'images-outline',
      title: 'Albums',
      text: `Up to ${limits.value.albumLimit} photos in one post${video ? `, and ${videoRule(limits.value.videoLimit)}` : ''}`,
    },
  ]

  if (video) {
    list.push({ key: 'video', icon: 'videocam-outline', title: 'Video', text: 'Share clips alongside your photos' })
  }
  if (flags?.stories) {
    list.push({ key: 'stories', icon: 'time-outline', title: 'Stories', text: 'Moments that disappear after 24 hours' })
  }

  list.push(
    {
      key: 'alt',
      icon: 'document-text-outline',
      title: 'Alt text',
      text: 'Describe photos for people using screen readers',
    },
    { key: 'places', icon: 'location-outline', title: 'Places', text: 'Tag where a photo was taken' },
    { key: 'hashtags', icon: 'pricetag-outline', title: 'Hashtags', text: 'Follow tags to find more of what you love' },
    { key: 'collections', icon: 'albums-outline', title: 'Collections', text: 'Group posts into galleries' },
    { key: 'portfolio', icon: 'desktop-outline', title: 'Portfolio', text: 'A personal site for your best work' },
  )

  if (flags?.groups) {
    list.push({
      key: 'groups',
      icon: 'people-circle-outline',
      title: 'Groups',
      text: 'Communities built around shared interests',
    })
  }

  list.push(
    { key: 'messages', icon: 'paper-plane-outline', title: 'Direct messages', text: 'Private conversations' },
    { key: 'private', icon: 'lock-closed-outline', title: 'Private accounts', text: 'Choose who can follow you' },
  )

  if (config.value?.activitypub?.enabled) {
    list.push({ key: 'federation', icon: 'earth-outline', title: 'Federation', text: 'Follow people on other servers' })
  }
  if (flags?.mobile_apis) {
    list.push({
      key: 'apps',
      icon: 'phone-portrait-outline',
      title: 'Mobile apps',
      text: 'Official apps and compatible clients',
    })
  }
  if (flags?.import?.instagram) {
    list.push({
      key: 'import',
      icon: 'cloud-upload-outline',
      title: 'Instagram import',
      text: 'Bring your photos over from Instagram',
    })
  }

  list.push({
    key: 'export',
    icon: 'download-outline',
    title: 'Data export',
    text: 'Download your posts and profile anytime',
  })

  return list
})

function plainText(raw: string | null | undefined): string {
  if (!raw) {
    return ''
  }
  const text = new DOMParser().parseFromString(raw, 'text/html').body.textContent ?? ''
  return text.replace(/\s+/g, ' ').trim()
}

function message() {
  const account = contact.value
  if (!account || start.isPending.value) {
    return
  }
  start.mutate([account.id], {
    onSuccess: (conversation) => router.push({ name: 'messages', params: { id: conversation.id } }),
  })
}

const pill =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold disabled:opacity-50'
const heading = 'font-display text-[22px] leading-[1.12] font-bold tracking-[-0.035em] @4xl:text-[24px]'
</script>

<template>
  <div class="@container mx-auto flex w-full max-w-[1152px] flex-col pt-6 text-[15px] leading-[1.45] @4xl:pt-12">
    <div v-if="instance.isPending.value" class="flex flex-col gap-4" aria-busy="true">
      <div class="h-12 w-72 max-w-full rounded-2xl bg-tile" />
      <div class="h-5 w-96 max-w-full rounded-full bg-tile" />
      <div class="h-64 w-full rounded-[28px] bg-tile" />
    </div>

    <div v-else-if="!info" class="flex flex-col items-center gap-4 py-16 text-center">
      <p class="text-body-lg text-mute">This page could not be loaded.</p>
      <button type="button" :class="pill" @click="instance.refetch()">Try again</button>
    </div>

    <template v-else>
      <div
        class="grid grid-cols-1 gap-y-9 @4xl:grid-cols-[minmax(0,1fr)_380px] @4xl:grid-rows-[auto_auto_auto_1fr] @4xl:gap-x-16 @4xl:gap-y-10"
      >
        <header class="flex min-w-0 flex-col gap-3.5">
          <h1
            class="font-display text-[34px] leading-[1.04] font-bold tracking-[-0.045em] wrap-anywhere @4xl:text-[48px]"
          >
            About {{ domain }}
          </h1>
          <RichText
            v-if="summary"
            :text="summary"
            class="text-[17px] leading-[1.45] text-pretty text-mute @4xl:text-[19px]"
          />
        </header>

        <section
          data-about-card
          aria-labelledby="about-card-title"
          class="flex min-w-0 flex-col overflow-hidden rounded-[28px] bg-tile @4xl:col-start-2 @4xl:row-span-4 @4xl:row-start-1 @4xl:self-start"
        >
          <div class="h-[90px] @4xl:h-[110px]">
            <img
              v-if="banner"
              :src="banner"
              :srcset="brand.images.banner?.srcset"
              sizes="(min-width: 640px) 480px, 100vw"
              alt=""
              class="size-full object-cover"
              @error="brokenBanner = banner"
            />
            <div v-else aria-hidden="true" class="size-full" :style="{ background: LANDING_GRADIENT }" />
          </div>
          <div class="flex flex-col px-[22px] pb-[22px]">
            <span
              v-if="brand.logo !== 'none'"
              class="-mt-[34px] flex size-[72px] items-center justify-center rounded-[22px] bg-bg"
            >
              <BrandLogo class="size-[46px]" />
            </span>
            <div class="mt-2.5 mb-2 flex min-w-0 flex-col gap-0.5">
              <h2
                id="about-card-title"
                class="font-display text-[26px] leading-[1.12] font-bold tracking-[-0.035em] wrap-anywhere"
              >
                {{ title }}
              </h2>
              <span class="text-small wrap-anywhere text-mute">{{ domain }}</span>
            </div>

            <dl class="flex flex-col">
              <div
                v-for="fact in facts"
                :key="fact.key"
                :data-fact="fact.key"
                class="flex items-center gap-3 border-t border-line py-[11px] first:border-t-0"
                :class="fact.wide ? '@max-4xl:hidden' : ''"
              >
                <AppIcon :name="fact.icon" :size="18" class="shrink-0 text-mute" />
                <dt class="flex-1 text-mute">{{ fact.label }}</dt>
                <dd class="min-w-0 text-right font-semibold wrap-anywhere tabular-nums">
                  <a v-if="fact.href" :href="fact.href" target="_blank" rel="noopener" class="hover:underline">
                    {{ fact.value }}
                  </a>
                  <template v-else>{{ fact.value }}</template>
                </dd>
              </div>
            </dl>

            <div
              v-if="hasContact"
              data-about-contact="card"
              class="flex flex-col gap-3 border-t border-line pt-3.5 pb-1 @max-4xl:hidden"
            >
              <span class="text-small text-mute">Run by</span>
              <div v-if="contact" class="flex min-w-0 items-center gap-3">
                <RouterLink
                  :to="{ name: 'profile', params: { username: contact.acct } }"
                  class="flex min-w-0 flex-1 items-center gap-3"
                >
                  <Avatar :src="contact.avatar" :name="contact.username" :size="40" />
                  <span class="flex min-w-0 flex-col leading-[1.3]">
                    <span class="font-semibold wrap-anywhere">
                      <EmojiText :text="contact.display_name || contact.username" :emojis="contact.emojis" />
                    </span>
                    <span class="text-small wrap-anywhere text-mute">@{{ contact.acct }}</span>
                  </span>
                </RouterLink>
                <button
                  v-if="canMessage"
                  type="button"
                  class="inline-flex h-[38px] shrink-0 items-center justify-center rounded-full border-[1.5px] border-ink px-4 text-[14px] font-semibold disabled:opacity-50"
                  :disabled="start.isPending.value"
                  @click="message"
                >
                  Message
                </button>
              </div>
              <p v-if="messageError" class="text-caption text-like" role="alert">{{ messageError }}</p>
              <a
                v-if="email"
                :href="`mailto:${email}`"
                class="inline-flex min-h-touch items-center gap-2 self-start font-semibold wrap-anywhere text-accent"
              >
                <AppIcon name="mail-outline" :size="18" />
                {{ email }}
              </a>
            </div>

            <a
              v-if="!user && canRegister"
              href="/register"
              class="mt-3.5 inline-flex h-12 items-center justify-center rounded-full bg-primary px-6 text-[16px] font-semibold text-on-primary transition-transform hover:scale-[1.02] active:scale-[0.98]"
            >
              Create account
            </a>
          </div>
        </section>

        <section v-if="description" class="flex min-w-0 flex-col gap-3">
          <h2 :class="heading">About this server</h2>
          <RichText
            :html="descriptionIsHtml ? description : null"
            :text="descriptionIsHtml ? null : description"
            tag="div"
            class="text-[16px] leading-[1.55] wrap-anywhere text-ink-soft [&_p+p]:mt-3"
          />
        </section>

        <section v-if="rules.length" data-about-rules class="flex min-w-0 flex-col gap-1.5">
          <h2 :class="heading">Server rules</h2>
          <ol class="flex flex-col">
            <li
              v-for="(rule, index) in shownRules"
              :key="rule.id"
              class="flex gap-3.5 border-t border-line py-3 first:border-t-0"
            >
              <span class="w-[22px] shrink-0 font-bold text-mute tabular-nums">{{ index + 1 }}</span>
              <span class="min-w-0 wrap-anywhere">{{ rule.text }}</span>
            </li>
          </ol>
          <button
            v-if="rules.length > RULES_SHOWN"
            type="button"
            class="mt-1.5 inline-flex h-11 items-center justify-center self-start rounded-full bg-tile px-5 text-[15px] font-semibold"
            :aria-expanded="showAllRules"
            @click="showAllRules = !showAllRules"
          >
            {{ showAllRules ? 'Show fewer rules' : `Show all ${rules.length} rules` }}
          </button>
        </section>
      </div>

      <section
        v-if="config"
        data-about-features
        class="mt-12 flex flex-col gap-5 border-t border-line pt-9 @4xl:mt-14 @4xl:gap-6 @4xl:pt-10"
      >
        <h2 :class="heading">Made for photos</h2>
        <ul class="grid grid-cols-1 gap-x-7 gap-y-[22px] @xl:grid-cols-2 @4xl:grid-cols-3">
          <li v-for="feature in features" :key="feature.key" class="flex items-start gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-tile @4xl:size-11">
              <AppIcon :name="feature.icon" :size="20" />
            </span>
            <span class="flex min-w-0 flex-col gap-0.5 pt-0.5">
              <span class="font-semibold">{{ feature.title }}</span>
              <span class="text-small text-mute">{{ feature.text }}</span>
            </span>
          </li>
        </ul>
      </section>

      <section
        v-if="hasContact"
        data-about-contact="end"
        aria-labelledby="about-contact"
        class="mt-12 flex flex-col gap-3 border-t border-line pt-9 @4xl:hidden"
      >
        <h2 id="about-contact" :class="heading">Contact</h2>
        <div v-if="contact" class="flex min-w-0 items-center gap-3">
          <RouterLink
            :to="{ name: 'profile', params: { username: contact.acct } }"
            class="flex min-w-0 flex-1 items-center gap-3"
          >
            <Avatar :src="contact.avatar" :name="contact.username" :size="44" />
            <span class="flex min-w-0 flex-col leading-[1.3]">
              <span class="font-semibold wrap-anywhere">
                <EmojiText :text="contact.display_name || contact.username" :emojis="contact.emojis" />
              </span>
              <span class="text-small wrap-anywhere text-mute">@{{ contact.acct }}</span>
            </span>
          </RouterLink>
          <button v-if="canMessage" type="button" :class="pill" :disabled="start.isPending.value" @click="message">
            Message
          </button>
        </div>
        <p v-if="messageError" class="text-caption text-like" role="alert">{{ messageError }}</p>
        <a
          v-if="email"
          :href="`mailto:${email}`"
          class="inline-flex min-h-touch items-center gap-2 self-start font-semibold wrap-anywhere text-accent"
        >
          <AppIcon name="mail-outline" :size="18" />
          {{ email }}
        </a>
      </section>

      <SiteFooter class="mt-14" />
    </template>
  </div>
</template>
