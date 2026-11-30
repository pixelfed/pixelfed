<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import RichText from '@/components/RichText.vue'
import { useStartConversation } from '@/composables/useDirect'
import { useInstance } from '@/composables/useInstance'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import { formatCount } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'

interface Feature {
  key: string
  icon: IconName
  title: string
  text: string
}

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

const stats = computed(() => {
  const value = info.value?.stats
  if (!value) {
    return []
  }
  return [
    { key: 'people', value: formatCount(value.user_count), label: value.user_count === 1 ? 'person' : 'people' },
    { key: 'posts', value: formatCount(value.status_count), label: value.status_count === 1 ? 'post' : 'posts' },
  ]
})

const rules = computed(() =>
  (info.value?.rules ?? []).map((rule, index) => ({
    id: rule.id,
    text: rule.text,
    number: String(index + 1).padStart(2, '0'),
  })),
)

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
      text: `Up to ${limits.value.albumLimit} ${video ? 'photos or videos' : 'photos'} in one post`,
    },
  ]

  if (video) {
    list.push({ key: 'video', icon: 'videocam-outline', title: 'Video', text: 'Share clips alongside your photos' })
  }
  if (flags?.stories) {
    list.push({ key: 'stories', icon: 'time-outline', title: 'Stories', text: 'Moments that disappear after 24 hours' })
  }

  list.push(
    { key: 'collections', icon: 'albums-outline', title: 'Collections', text: 'Group posts into galleries' },
    { key: 'portfolio', icon: 'desktop-outline', title: 'Portfolio', text: 'A personal site for your best work' },
    { key: 'messages', icon: 'paper-plane-outline', title: 'Direct messages', text: 'Private conversations' },
  )

  if (flags?.import?.instagram) {
    list.push({
      key: 'import',
      icon: 'download-outline',
      title: 'Instagram import',
      text: 'Bring your photos over from Instagram',
    })
  }
  if (flags?.mobile_apis) {
    list.push({
      key: 'apps',
      icon: 'phone-portrait-outline',
      title: 'Mobile apps',
      text: 'Official apps and compatible clients',
    })
  }
  if (config.value?.activitypub?.enabled) {
    list.push({ key: 'federation', icon: 'earth-outline', title: 'Federation', text: 'Follow people on other servers' })
  }

  return list
})

const legalNotice = computed(() => !!config.value?.show_legal_notice_link)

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

const primary =
  'inline-flex h-12 items-center justify-center rounded-full bg-ink px-6 text-[16px] font-semibold text-bg transition-transform hover:scale-[1.03] active:scale-[0.98]'
const secondary =
  'inline-flex h-12 items-center justify-center rounded-full border-[1.5px] border-ink px-6 text-[16px] font-semibold transition-transform hover:scale-[1.03] active:scale-[0.98]'
const pill =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold disabled:opacity-50'
const heading = 'font-display text-[28px] leading-[1.15] font-bold tracking-[-0.035em]'
</script>

<template>
  <div class="@container mx-auto flex w-full max-w-[936px] flex-col gap-16 pt-12 text-[15px] leading-[1.45]">
    <div v-if="instance.isPending.value" class="flex flex-col items-center gap-4" aria-busy="true">
      <div class="h-7 w-32 rounded-full bg-tile" />
      <div class="h-14 w-64 max-w-full rounded-2xl bg-tile" />
      <div class="h-5 w-80 max-w-full rounded-full bg-tile" />
    </div>

    <div v-else-if="!info" class="flex flex-col items-center gap-4 py-16 text-center">
      <p class="text-body-lg text-mute">This page could not be loaded.</p>
      <button type="button" :class="pill" @click="instance.refetch()">Try again</button>
    </div>

    <template v-else>
      <section class="flex flex-col items-center gap-4 text-center">
        <span class="inline-flex h-7 items-center rounded-full bg-tile px-3 text-small text-ink-soft">{{
          domain
        }}</span>
        <h1
          class="max-w-full font-display text-[44px] leading-none font-bold tracking-[-0.045em] wrap-anywhere @xl:text-[56px]"
        >
          {{ title }}
        </h1>
        <RichText v-if="summary" :text="summary" class="max-w-[36ch] text-[19px] leading-[1.4] text-pretty text-mute" />
        <div v-if="!user" class="flex flex-wrap justify-center gap-2 pt-1">
          <a v-if="canRegister" href="/register" :class="primary">Create account</a>
          <RouterLink :to="{ name: 'login' }" :class="canRegister ? secondary : primary">Log in</RouterLink>
        </div>
        <dl v-if="stats.length" class="flex flex-wrap justify-center gap-x-10 gap-y-3 pt-2">
          <div v-for="stat in stats" :key="stat.key" class="flex flex-col items-center">
            <dt class="order-2 text-small text-mute">{{ stat.label }}</dt>
            <dd class="order-1 font-display text-[24px] font-bold tracking-[-0.03em]">{{ stat.value }}</dd>
          </div>
        </dl>
      </section>

      <section v-if="description || hasContact" class="flex flex-wrap items-start gap-x-12 gap-y-6">
        <div v-if="description" class="flex min-w-0 flex-[999_1_420px] flex-col gap-3.5">
          <h2 class="font-display text-title">About this server</h2>
          <RichText
            :html="descriptionIsHtml ? description : null"
            :text="descriptionIsHtml ? null : description"
            tag="div"
            class="text-body-lg leading-[1.55] wrap-anywhere text-ink-soft"
          />
        </div>

        <div
          v-if="hasContact"
          class="flex flex-[1_1_260px] flex-col gap-3.5 rounded-tile bg-tile p-5"
          :class="description ? '' : 'mx-auto w-full max-w-[420px]'"
        >
          <span class="text-small text-mute">Run by</span>
          <RouterLink
            v-if="contact"
            :to="{ name: 'profile', params: { username: contact.acct } }"
            class="flex min-w-0 items-center gap-3 self-start"
          >
            <Avatar :src="contact.avatar" :name="contact.username" :size="48" />
            <span class="flex min-w-0 flex-col leading-[1.3]">
              <span class="font-semibold wrap-anywhere">{{ contact.display_name || contact.username }}</span>
              <span class="text-small wrap-anywhere text-mute">@{{ contact.acct }}</span>
            </span>
          </RouterLink>
          <button v-if="canMessage" type="button" :class="pill" :disabled="start.isPending.value" @click="message">
            Message
          </button>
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
      </section>

      <section v-if="rules.length" class="flex flex-col gap-5">
        <div class="flex flex-col items-center gap-1.5 text-center">
          <h2 :class="heading">Server rules</h2>
          <p class="text-mute">
            Everyone here agrees to these. The
            <a href="/site/terms" class="text-accent hover:underline">Terms of use</a>
            cover the details.
          </p>
        </div>
        <ol class="grid grid-cols-1 gap-3 @xl:grid-cols-2 @3xl:grid-cols-3">
          <li v-for="rule in rules" :key="rule.id" class="flex flex-col gap-2.5 rounded-2xl bg-tile p-5">
            <span
              aria-hidden="true"
              class="font-display text-[24px] leading-none font-bold tracking-[-0.03em] text-mute"
            >
              {{ rule.number }}
            </span>
            <span class="wrap-anywhere">{{ rule.text }}</span>
          </li>
        </ol>
      </section>

      <section v-if="config" class="flex flex-col gap-6">
        <h2 :class="[heading, 'text-center']">Made for photos</h2>
        <ul class="flex flex-wrap justify-center gap-x-4 gap-y-7">
          <li
            v-for="feature in features"
            :key="feature.key"
            class="flex w-[calc((100%-1rem)/2)] flex-col gap-2.5 @3xl:w-[calc((100%-2rem)/3)]"
          >
            <span class="flex size-12 items-center justify-center rounded-full bg-tile">
              <AppIcon :name="feature.icon" :size="22" />
            </span>
            <span class="flex flex-col gap-0.5">
              <span class="font-semibold">{{ feature.title }}</span>
              <span class="text-small text-mute">{{ feature.text }}</span>
            </span>
          </li>
        </ul>
      </section>

      <footer class="flex flex-wrap justify-center gap-x-5 gap-y-2 border-t border-line pt-5 text-small text-mute">
        <a href="/site/terms" class="hover:text-ink">Terms of use</a>
        <a href="/site/privacy" class="hover:text-ink">Privacy policy</a>
        <a href="/site/kb/community-guidelines" class="hover:text-ink">Community guidelines</a>
        <a href="/site/help" class="hover:text-ink">Help</a>
        <a v-if="legalNotice" href="/site/legal-notice" class="hover:text-ink">Legal notice</a>
        <a href="https://pixelfed.org" rel="noopener" class="hover:text-ink">Powered by Pixelfed</a>
      </footer>
    </template>
  </div>
</template>
