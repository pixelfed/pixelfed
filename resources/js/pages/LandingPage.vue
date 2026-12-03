<script setup lang="ts">
import { computed } from 'vue'
import markUrl from '@/assets/pixelfed-mark.png'
import GuestHeader from '@/components/GuestHeader.vue'
import { useInstance, useLanding } from '@/composables/useInstance'
import { appConfig } from '@/lib/config'
import { formatCount } from '@/utils/format'

interface Tile {
  key: string
  src: string
  shape: string
}

const MOSAIC_MINIMUM = 8
const COLUMNS = 5
const ROWS = 4
const SHAPES = ['aspect-[4/5]', 'aspect-square', 'aspect-[3/4]', 'aspect-[5/4]']
const OFFSETS = ['-mt-[60px]', '-mt-[10px]', '-mt-[90px]', '-mt-[30px]', '-mt-[70px]']
const GRADIENT = [
  'radial-gradient(55% 75% at 12% 18%, rgb(0 102 204 / 0.6), transparent 62%)',
  'radial-gradient(50% 70% at 88% 26%, rgb(122 92 255 / 0.55), transparent 62%)',
  'radial-gradient(60% 80% at 72% 92%, rgb(255 79 139 / 0.45), transparent 62%)',
  'radial-gradient(45% 60% at 18% 96%, rgb(255 159 28 / 0.35), transparent 62%)',
  '#111113',
].join(', ')

const instance = useInstance()
const landing = useLanding()

const domain = computed(() => instance.data.value?.uri || appConfig.domain)
const canRegister = computed(() => instance.data.value?.registrations !== false)
const rules = computed(() => (instance.data.value?.rules ?? []).slice(0, 3))
const stats = computed(() => instance.data.value?.stats)
const creators = computed(() =>
  (landing.data.value?.creators ?? []).flatMap(({ account, cover }) => {
    const media = cover.media_attachments?.find((item) => item.type === 'image')
    if (!media) {
      return []
    }
    return [
      {
        key: account.id,
        acct: account.acct,
        avatar: account.avatar,
        name: account.display_name || account.username,
        line: account.note_text?.trim() || `@${account.acct}`,
        src: media.preview_url || media.url,
        alt: media.description ?? '',
      },
    ]
  }),
)
const banner = computed(() => landing.data.value?.banner ?? null)

const description = computed(() => {
  const raw = instance.data.value?.short_description || instance.data.value?.description || ''
  return new DOMParser().parseFromString(raw, 'text/html').body.textContent?.trim() ?? ''
})

const photos = computed(() =>
  (landing.data.value?.popular ?? []).flatMap((status) => {
    const media = status.media_attachments?.find((item) => item.type === 'image')
    return media ? [{ key: status.id, src: media.preview_url || media.url }] : []
  }),
)

const mosaic = computed<Tile[][]>(() => {
  const list = photos.value
  if (list.length < MOSAIC_MINIMUM) {
    return []
  }
  return Array.from({ length: COLUMNS }, (_, column) =>
    Array.from({ length: ROWS }, (_, row) => {
      const photo = list[(row * COLUMNS + column) % list.length]
      return { key: `${column}-${row}`, src: photo.src, shape: SHAPES[(column + row) % SHAPES.length] }
    }),
  )
})

const backdrop = computed(() => {
  if (!landing.isFetched.value) {
    return null
  }
  if (mosaic.value.length) {
    return 'mosaic'
  }
  return banner.value ? 'banner' : 'gradient'
})

const primary =
  'flex h-[52px] w-full items-center justify-center rounded-full bg-ink text-[17px] font-semibold text-bg transition-transform hover:scale-[1.02] active:scale-[0.98] motion-reduce:transition-none'
const secondary =
  'flex h-[52px] w-full items-center justify-center rounded-full border-[1.5px] border-ink text-[17px] font-semibold transition-transform hover:scale-[1.02] active:scale-[0.98] motion-reduce:transition-none'
</script>

<template>
  <div class="flex min-h-dvh flex-col bg-bg text-ink">
    <section
      class="relative isolate flex h-dvh min-h-[600px] flex-col overflow-hidden bg-[#111113] sm:h-[720px] sm:min-h-0"
      :data-backdrop="backdrop ?? 'loading'"
    >
      <Transition
        appear
        enter-active-class="transition-opacity duration-500 motion-reduce:transition-none"
        enter-from-class="opacity-0"
      >
        <div v-if="backdrop === 'mosaic'" aria-hidden="true" data-mosaic class="absolute inset-0 -z-10 flex gap-2 px-1">
          <div
            v-for="(column, index) in mosaic"
            :key="index"
            class="flex min-w-0 flex-1 flex-col gap-2"
            :class="[OFFSETS[index], index > 2 ? 'max-sm:hidden' : '']"
          >
            <img
              v-for="tile in column"
              :key="tile.key"
              :src="tile.src"
              alt=""
              decoding="async"
              class="block w-full rounded-[18px] bg-white/10 object-cover"
              :class="tile.shape"
            />
          </div>
        </div>
        <img
          v-else-if="backdrop === 'banner'"
          :src="banner ?? ''"
          alt=""
          class="absolute inset-0 -z-10 size-full object-cover"
        />
        <div
          v-else-if="backdrop === 'gradient'"
          aria-hidden="true"
          class="absolute inset-0 -z-10"
          :style="{ background: GRADIENT }"
        />
      </Transition>
      <div
        v-if="backdrop === 'mosaic' || backdrop === 'banner'"
        aria-hidden="true"
        class="absolute inset-0 -z-10 bg-[linear-gradient(180deg,rgb(0_0_0/0.55),rgb(0_0_0/0.15)_30%,rgb(0_0_0/0.25)_75%,rgb(0_0_0/0.6))]"
      />

      <GuestHeader tone="light" />

      <div class="flex flex-1 items-end justify-center px-4 pb-6 sm:items-start sm:pt-[74px] sm:pb-0">
        <div
          class="flex w-full max-w-[460px] flex-col items-center gap-[18px] rounded-[32px] bg-surface p-6 text-center shadow-[0_30px_80px_rgb(0_0_0/0.35)] sm:p-9"
        >
          <img :src="markUrl" alt="" class="hidden size-[52px] sm:block dark:invert" />
          <h1 class="font-display text-[30px] leading-[1.05] font-bold tracking-[-0.04em] break-all sm:text-[40px]">
            {{ domain }}
          </h1>
          <p class="line-clamp-4 text-[15px] leading-[1.45] text-pretty text-ink-soft sm:text-[16px]">
            <template v-if="description">{{ description }}</template>
            <template v-else>
              Share your photography with a community that values creativity, authenticity, and privacy.
            </template>
          </p>
          <div class="flex w-full flex-col gap-2.5">
            <a v-if="canRegister" href="/register" :class="primary">Create account</a>
            <a href="/login" :class="canRegister ? secondary : primary">Log in</a>
          </div>
          <p v-if="stats" class="text-small text-mute max-sm:hidden">
            {{ formatCount(stats.user_count) }} members · {{ formatCount(stats.status_count) }} posts
          </p>
        </div>
      </div>

      <p
        v-if="backdrop === 'mosaic'"
        class="absolute bottom-6 left-6 text-small text-white/85 max-sm:hidden sm:left-12"
      >
        Popular on {{ domain }} this week
      </p>
    </section>

    <main class="mx-auto flex w-full max-w-[75rem] flex-1 flex-col gap-20 px-6 pt-[72px] pb-8">
      <section v-if="creators.length" aria-labelledby="featured-creators" class="flex flex-col gap-[22px]">
        <h2 id="featured-creators" class="font-display text-[34px] leading-[1.1] font-bold tracking-[-0.04em]">
          Featured Creators
        </h2>
        <div class="grid grid-cols-[repeat(auto-fill,minmax(min(240px,40vw),1fr))] gap-x-6 gap-y-10">
          <RouterLink
            v-for="creator in creators"
            :key="creator.key"
            :to="{ name: 'profile', params: { username: creator.acct } }"
            class="group flex min-w-0 flex-col gap-3"
          >
            <span class="relative block">
              <img
                :src="creator.src"
                :alt="creator.alt"
                loading="lazy"
                class="block aspect-[4/5] w-full rounded-tile bg-tile object-cover transition-transform duration-300 group-hover:scale-[1.015] motion-reduce:transition-none"
              />
              <img
                :src="creator.avatar"
                alt=""
                loading="lazy"
                class="absolute -bottom-[22px] left-4 size-[52px] rounded-full bg-tile object-cover ring-4 ring-bg"
              />
            </span>
            <span class="flex min-w-0 flex-col gap-0.5 pt-[22px]">
              <span class="truncate text-[16px] font-semibold">{{ creator.name }}</span>
              <span class="truncate text-body text-mute">{{ creator.line }}</span>
            </span>
          </RouterLink>
        </div>
      </section>

      <div class="grid gap-x-16 gap-y-12 md:grid-cols-2">
        <section class="flex flex-col gap-3.5">
          <h2 class="font-display text-[28px] leading-[1.1] font-bold tracking-[-0.04em]">About {{ domain }}.</h2>
          <p v-if="description" class="text-body-lg text-pretty text-ink-soft">{{ description }}</p>
          <p v-if="stats" class="flex flex-wrap gap-x-7 gap-y-1 text-[15px]">
            <span>
              <strong class="font-semibold">{{ formatCount(stats.user_count) }}</strong>
              members
            </span>
            <span>
              <strong class="font-semibold">{{ formatCount(stats.status_count) }}</strong>
              posts
            </span>
          </p>
        </section>
        <section v-if="rules.length" class="flex flex-col gap-3.5">
          <h2 class="font-display text-[28px] leading-[1.1] font-bold tracking-[-0.04em]">Community Guidelines</h2>
          <ol class="flex flex-col gap-3">
            <li v-for="(rule, index) in rules" :key="rule.id" class="flex gap-3 text-[15px] leading-[1.45]">
              <span class="font-semibold text-mute">{{ index + 1 }}</span>
              <span>{{ rule.text }}</span>
            </li>
          </ol>
          <RouterLink :to="{ name: 'communityGuidelines' }" class="text-[15px] font-semibold text-accent">
            Read all guidelines
          </RouterLink>
        </section>
      </div>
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
