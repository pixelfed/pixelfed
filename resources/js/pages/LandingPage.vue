<script setup lang="ts">
import { computed } from 'vue'
import GuestHeader from '@/components/GuestHeader.vue'
import { useInstance, useLandingPosts } from '@/composables/useInstance'
import { appConfig } from '@/lib/config'
import { formatCount } from '@/utils/format'

interface WallShot {
  key: string
  src: string
  alt: string
  tall: boolean
}

const instance = useInstance()
const posts = useLandingPosts()

const domain = computed(() => instance.data.value?.uri || appConfig.domain)
const canRegister = computed(() => instance.data.value?.registrations !== false)
const rules = computed(() => (instance.data.value?.rules ?? []).slice(0, 3))
const stats = computed(() => instance.data.value?.stats)

const description = computed(() => {
  const raw = instance.data.value?.short_description || instance.data.value?.description || ''
  return new DOMParser().parseFromString(raw, 'text/html').body.textContent?.trim() ?? ''
})

const shots = computed(() =>
  (posts.data.value ?? []).flatMap((status) => {
    const media = status.media_attachments?.find((item) => item.type === 'image')
    return media ? [{ key: status.id, src: media.preview_url || media.url, alt: media.description ?? '' }] : []
  }),
)

const columns = computed<WallShot[][]>(() => {
  const out: WallShot[][] = [[], [], []]
  shots.value.slice(0, 6).forEach((shot, index) => {
    const column = index % 3
    out[column].push({ ...shot, tall: (out[column].length + column) % 2 === 0 })
  })
  return out.filter((column) => column.length)
})

const offsets = ['pt-14', '', 'pt-[104px]']

const primary =
  'inline-flex h-[52px] items-center justify-center rounded-full bg-ink px-7 text-[17px] font-semibold text-bg transition-transform hover:scale-[1.03] active:scale-[0.98]'
const secondary =
  'inline-flex h-[52px] items-center justify-center rounded-full border-[1.5px] border-ink px-7 text-[17px] font-semibold transition-transform hover:scale-[1.03] active:scale-[0.98]'
</script>

<template>
  <div class="flex min-h-dvh flex-col bg-bg text-ink">
    <GuestHeader />

    <main class="mx-auto flex w-full max-w-[75rem] flex-1 flex-col gap-24 px-6 pt-10 pb-16">
      <section class="flex flex-wrap items-center gap-x-16 gap-y-12">
        <div class="flex min-w-0 flex-1 basis-[380px] flex-col items-start gap-7">
          <h1
            class="font-display text-[clamp(2.75rem,6vw,5rem)] leading-none font-bold tracking-[-0.045em] text-balance"
          >
            Share your photos.
          </h1>
          <p class="max-w-[30rem] text-[20px] leading-[1.4] text-pretty text-mute">
            Pixelfed is photo sharing with no ads and no third-party tracking. Follow people, post what you see, and
            read your feed in the order it happened.
          </p>
          <div class="flex flex-wrap gap-3">
            <a v-if="canRegister" href="/register" :class="primary">Create account</a>
            <a href="/login" :class="canRegister ? secondary : primary">Log in</a>
          </div>
          <p class="text-[15px] text-mute">
            Also on iPhone and Android.
            <a href="https://pixelfed.org" class="font-semibold text-accent">Get the app</a>
          </p>
        </div>

        <div
          v-if="columns.length"
          aria-label="Recent photos from this server"
          class="flex min-w-0 flex-1 basis-[480px] gap-4"
        >
          <div
            v-for="(column, index) in columns"
            :key="index"
            class="flex min-w-0 flex-1 flex-col gap-4"
            :class="offsets[index]"
          >
            <img
              v-for="shot in column"
              :key="shot.key"
              :src="shot.src"
              :alt="shot.alt"
              loading="lazy"
              class="block w-full rounded-tile bg-tile object-cover"
              :class="shot.tall ? 'aspect-[4/5]' : 'aspect-square'"
            />
          </div>
        </div>
        <div v-else-if="instance.data.value?.thumbnail" class="min-w-0 flex-1 basis-[480px]">
          <img
            :src="instance.data.value.thumbnail"
            alt=""
            class="block aspect-[4/3] w-full rounded-tile bg-tile object-cover"
          />
        </div>
      </section>

      <section class="grid grid-cols-[repeat(auto-fit,minmax(min(360px,100%),1fr))] gap-4">
        <div class="flex flex-col gap-4 rounded-tile bg-tile p-9">
          <h2 class="font-display text-[28px] leading-[1.1] font-bold tracking-[-0.03em]">About {{ domain }}.</h2>
          <p v-if="description" class="text-body-lg text-pretty text-ink-soft">{{ description }}</p>
          <p v-if="stats" class="flex flex-wrap gap-x-8 gap-y-2 text-[15px]">
            <span>
              <strong class="font-semibold">{{ formatCount(stats.user_count) }}</strong>
              members
            </span>
            <span>
              <strong class="font-semibold">{{ formatCount(stats.status_count) }}</strong>
              posts
            </span>
          </p>
        </div>
        <div v-if="rules.length" class="flex flex-col gap-4 rounded-tile bg-tile p-9">
          <h2 class="font-display text-[28px] leading-[1.1] font-bold tracking-[-0.03em]">Community rules.</h2>
          <ol class="flex flex-col gap-3">
            <li v-for="(rule, index) in rules" :key="rule.id" class="flex gap-3 text-[15px] leading-[1.45]">
              <span class="font-semibold text-mute">{{ index + 1 }}</span>
              <span>{{ rule.text }}</span>
            </li>
          </ol>
          <RouterLink :to="{ name: 'communityGuidelines' }" class="text-[15px] font-semibold text-accent">
            Read all rules
          </RouterLink>
        </div>
      </section>
    </main>

    <footer
      class="mx-auto flex w-full max-w-[75rem] flex-wrap items-center justify-between gap-x-6 gap-y-3 px-6 pt-8 pb-10 text-small text-mute"
    >
      <span>{{ domain }}</span>
      <nav aria-label="Footer" class="flex flex-wrap gap-x-6 gap-y-2">
        <RouterLink :to="{ name: 'about' }">About</RouterLink>
        <a href="/site/help">Help</a>
        <RouterLink :to="{ name: 'terms' }">Terms</RouterLink>
        <RouterLink :to="{ name: 'privacy' }">Privacy</RouterLink>
        <a href="/site/language">Language</a>
      </nav>
    </footer>
  </div>
</template>
