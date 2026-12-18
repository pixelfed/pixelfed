<script setup lang="ts">
import { computed } from 'vue'
import { I18nT } from 'vue-i18n'
import type { Landing } from '@/api/instance'
import markUrl from '@/assets/pixelfed-mark.png'
import EmojiText from '@/components/EmojiText.vue'
import GuestHeader from '@/components/GuestHeader.vue'
import LandingActions from '@/components/landing/LandingActions.vue'
import LandingFooter from '@/components/landing/LandingFooter.vue'
import LandingRules from '@/components/landing/LandingRules.vue'
import { useLandingContent } from '@/composables/useLandingContent'
import { useI18n } from '@/i18n'
import { LANDING_GRADIENT } from '@/lib/landingLayouts'
import { formatCount } from '@/utils/format'

interface Tile {
  key: string
  src: string
  position?: string
  shape: string
}

const props = defineProps<{ landing: Landing; ready: boolean }>()
const { t } = useI18n()

const MOSAIC_MINIMUM = 8
const COLUMNS = 5
const ROWS = 4
const SHAPES = ['aspect-[4/5]', 'aspect-square', 'aspect-[3/4]', 'aspect-[5/4]']
const OFFSETS = ['-mt-[60px]', '-mt-[10px]', '-mt-[90px]', '-mt-[30px]', '-mt-[70px]']

const { domain, canRegister, rules, stats, description, popular, creators, banner, dropBanner, on, text } =
  useLandingContent(() => props.landing)

const showCreators = computed(() => on('creators') && creators.value.length > 0)
const showAbout = computed(() => on('about'))
const showGuidelines = computed(() => on('guidelines') && rules.value.length > 0)

const mosaic = computed<Tile[][]>(() => {
  const list = on('popular') ? popular.value : []
  if (list.length < MOSAIC_MINIMUM) {
    return []
  }
  return Array.from({ length: COLUMNS }, (_, column) =>
    Array.from({ length: ROWS }, (_, row) => {
      const photo = list[(row * COLUMNS + column) % list.length]
      return {
        key: `${column}-${row}`,
        src: photo.src,
        position: photo.position,
        shape: SHAPES[(column + row) % SHAPES.length],
      }
    }),
  )
})

const backdrop = computed(() => {
  if (!props.ready) {
    return null
  }
  if (mosaic.value.length) {
    return 'mosaic'
  }
  return banner.value ? 'banner' : 'gradient'
})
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
              :style="tile.position ? { objectPosition: tile.position } : undefined"
            />
          </div>
        </div>
        <img
          v-else-if="backdrop === 'banner'"
          :src="banner ?? ''"
          alt=""
          class="absolute inset-0 -z-10 size-full object-cover"
          @error="dropBanner"
        />
        <div
          v-else-if="backdrop === 'gradient'"
          aria-hidden="true"
          class="absolute inset-0 -z-10"
          :style="{ background: LANDING_GRADIENT }"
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
          <h1
            class="font-display text-[30px] leading-[1.05] font-bold tracking-[-0.04em] text-balance wrap-anywhere sm:text-[40px]"
          >
            {{ text('headline') }}
          </h1>
          <p class="line-clamp-4 text-[15px] leading-[1.45] text-pretty text-ink-soft sm:text-[16px]">
            {{ text('tagline') }}
          </p>
          <LandingActions :can-register="canRegister" size="lg" stack />
          <p v-if="stats" class="text-small text-mute max-sm:hidden">
            {{
              t('landing.stats.summary', {
                members: formatCount(stats.user_count),
                posts: formatCount(stats.status_count),
              })
            }}
          </p>
        </div>
      </div>

      <p
        v-if="backdrop === 'mosaic'"
        class="absolute bottom-6 left-6 text-small text-white/85 max-sm:hidden sm:left-12"
      >
        {{ text('popular_title') }}
      </p>
    </section>

    <main class="mx-auto flex w-full max-w-[75rem] flex-1 flex-col gap-20 px-6 pt-[72px] pb-8">
      <section v-if="showCreators" aria-labelledby="featured-creators" class="flex flex-col gap-[22px]">
        <h2 id="featured-creators" class="font-display text-[34px] leading-[1.1] font-bold tracking-[-0.04em]">
          {{ text('creators_title') }}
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
                :src="creator.cover.src"
                :alt="creator.cover.alt"
                loading="lazy"
                class="block aspect-[4/5] w-full rounded-tile bg-tile object-cover transition-transform duration-300 group-hover:scale-[1.015] motion-reduce:transition-none"
                :style="creator.cover.position ? { objectPosition: creator.cover.position } : undefined"
              />
              <img
                :src="creator.avatar"
                alt=""
                loading="lazy"
                class="absolute -bottom-[22px] left-4 size-[52px] rounded-full bg-tile object-cover ring-4 ring-bg"
              />
            </span>
            <span class="flex min-w-0 flex-col gap-0.5 pt-[22px]">
              <span class="truncate text-[16px] font-semibold">
                <EmojiText :text="creator.name" :emojis="creator.emojis" />
              </span>
              <span class="truncate text-body text-mute">
                <EmojiText :text="creator.line" :emojis="creator.emojis" />
              </span>
            </span>
          </RouterLink>
        </div>
      </section>

      <div
        v-if="showAbout || showGuidelines"
        class="grid gap-x-16 gap-y-12"
        :class="showAbout && showGuidelines ? 'md:grid-cols-2' : ''"
      >
        <section v-if="showAbout" class="flex flex-col gap-3.5">
          <h2 class="font-display text-[28px] leading-[1.1] font-bold tracking-[-0.04em]">{{ text('about_title') }}</h2>
          <p v-if="description" class="text-body-lg text-pretty text-ink-soft">{{ description }}</p>
          <p v-if="stats" class="flex flex-wrap gap-x-7 gap-y-1 text-[15px]">
            <i18n-t scope="global" keypath="landing.stats.members" tag="span">
              <template #count>
                <strong class="font-semibold">{{ formatCount(stats.user_count) }}</strong>
              </template>
            </i18n-t>
            <i18n-t scope="global" keypath="landing.stats.posts" tag="span">
              <template #count>
                <strong class="font-semibold">{{ formatCount(stats.status_count) }}</strong>
              </template>
            </i18n-t>
          </p>
        </section>
        <section v-if="showGuidelines" class="flex flex-col gap-3.5">
          <h2 class="font-display text-[28px] leading-[1.1] font-bold tracking-[-0.04em]">
            {{ text('guidelines_title') }}
          </h2>
          <LandingRules :rules="rules" />
        </section>
      </div>
    </main>

    <LandingFooter :domain="domain" />
  </div>
</template>
