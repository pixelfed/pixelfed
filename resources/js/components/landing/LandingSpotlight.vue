<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Landing } from '@/api/instance'
import AppIcon from '@/components/AppIcon.vue'
import EmojiText from '@/components/EmojiText.vue'
import GuestHeader from '@/components/GuestHeader.vue'
import LandingActions from '@/components/landing/LandingActions.vue'
import LandingFooter from '@/components/landing/LandingFooter.vue'
import LandingPhotoTile from '@/components/landing/LandingPhotoTile.vue'
import { useLandingContent } from '@/composables/useLandingContent'
import { WHY_CARDS } from '@/lib/landingLayouts'
import { formatCount } from '@/utils/format'

const props = defineProps<{ landing: Landing }>()

const { t } = useI18n()

const { domain, canRegister, stats, popular, creators, on, text } = useLandingContent(() => props.landing)

const star = computed(() =>
  on('spotlight') ? (creators.value.find((creator) => creator.id === props.landing.spotlight) ?? null) : null,
)
const strip = computed(() => (on('popular') ? popular.value.slice(0, 6) : []))
const others = computed(() => (on('creators') ? creators.value.filter((creator) => creator.id !== star.value?.id) : []))
const cards = computed(() =>
  WHY_CARDS.map((card, index) => ({
    icon: card.icon,
    title: text(`why_${index + 1}_title`),
    text: text(`why_${index + 1}_text`),
  })),
)
</script>

<template>
  <div class="flex min-h-dvh flex-col bg-bg text-ink">
    <GuestHeader />

    <main class="mx-auto flex w-full max-w-[75rem] flex-1 flex-col gap-16 px-4 pt-4 pb-8 sm:gap-20 sm:px-6 sm:pt-10">
      <section aria-labelledby="landing-headline" class="flex flex-col gap-8 sm:gap-10">
        <div class="grid items-end gap-6 md:grid-cols-[minmax(0,1fr)_minmax(0,320px)] md:gap-12">
          <h1
            id="landing-headline"
            class="font-display text-[40px] leading-[1.02] font-bold tracking-[-0.045em] text-balance wrap-anywhere sm:text-[64px]"
          >
            {{ text('headline') }}
          </h1>
          <div class="flex flex-col gap-4">
            <p class="text-[16px] leading-[1.5] text-pretty text-ink-soft">{{ text('tagline') }}</p>
            <LandingActions :can-register="canRegister" />
          </div>
        </div>

        <RouterLink
          v-if="star"
          :to="{ name: 'profile', params: { username: star.acct } }"
          data-landing-spotlight
          class="group relative block overflow-hidden rounded-[28px] bg-tile sm:rounded-[36px]"
        >
          <img
            :src="star.cover.full"
            :alt="star.cover.alt"
            decoding="async"
            class="block aspect-[4/5] w-full object-cover sm:aspect-[2/1] sm:max-h-[560px]"
            :style="star.cover.position ? { objectPosition: star.cover.position } : undefined"
          />
          <span
            aria-hidden="true"
            class="absolute inset-x-0 bottom-0 h-1/2 bg-[linear-gradient(180deg,transparent,rgb(0_0_0/0.45))]"
          />
          <span
            class="absolute right-4 bottom-4 left-4 flex items-center gap-3 rounded-[20px] bg-black/45 p-3 pr-5 text-white backdrop-blur-md sm:right-auto sm:bottom-6 sm:left-6 sm:max-w-[420px]"
          >
            <img :src="star.avatar" alt="" class="size-11 shrink-0 rounded-full bg-white/20 object-cover" />
            <span class="flex min-w-0 flex-col">
              <span class="flex items-center gap-1.5 text-[12px] text-white/80">
                <AppIcon name="sparkles-outline" :size="13" />
                {{ t('webui.landing.featured_creator') }}
              </span>
              <span class="truncate text-[16px] font-semibold">
                <EmojiText :text="star.name" :emojis="star.emojis" />
              </span>
              <span v-if="star.bio" class="truncate text-[13px] text-white/85 max-sm:hidden">
                <EmojiText :text="star.bio" :emojis="star.emojis" />
              </span>
            </span>
          </span>
          <span
            aria-hidden="true"
            class="absolute right-6 bottom-6 inline-flex h-7 items-center gap-1 rounded-full bg-black/55 px-2.5 text-[13px] font-semibold text-white tabular-nums max-sm:hidden"
          >
            <AppIcon name="heart" :size="13" />
            {{ formatCount(star.cover.likes) }}
          </span>
        </RouterLink>
      </section>

      <section v-if="strip.length" aria-labelledby="landing-popular" class="flex flex-col gap-4">
        <h2
          id="landing-popular"
          class="font-display text-[26px] leading-[1.1] font-bold tracking-[-0.04em] sm:text-[30px]"
        >
          {{ text('popular_title') }}
        </h2>
        <ul class="grid grid-cols-3 gap-2 sm:grid-cols-6 sm:gap-3">
          <li v-for="photo in strip" :key="photo.key">
            <LandingPhotoTile :photo="photo" />
          </li>
        </ul>
      </section>

      <section v-if="on('why')" aria-labelledby="landing-why" class="grid gap-3 md:grid-cols-3">
        <h2 id="landing-why" class="sr-only">{{ t('webui.landing.why_domain', { domain }) }}</h2>
        <div v-for="card in cards" :key="card.icon" class="flex flex-col gap-2 rounded-[24px] bg-tile p-6">
          <AppIcon :name="card.icon" :size="22" />
          <h3 class="mt-2 text-[18px] leading-tight font-semibold">{{ card.title }}</h3>
          <p class="text-[15px] leading-[1.45] text-pretty text-ink-soft">{{ card.text }}</p>
        </div>
      </section>

      <section v-if="others.length" aria-labelledby="landing-creators" class="flex flex-col gap-4">
        <h2
          id="landing-creators"
          class="font-display text-[26px] leading-[1.1] font-bold tracking-[-0.04em] sm:text-[30px]"
        >
          {{ text('creators_title') }}
        </h2>
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <li v-for="creator in others" :key="creator.key">
            <RouterLink
              :to="{ name: 'profile', params: { username: creator.acct } }"
              class="flex h-full flex-col gap-3 rounded-[24px] bg-tile p-4 transition-colors hover:bg-hover"
            >
              <span class="flex min-w-0 items-center gap-3">
                <img
                  :src="creator.avatar"
                  alt=""
                  loading="lazy"
                  class="size-10 shrink-0 rounded-full bg-bg object-cover"
                />
                <span class="flex min-w-0 flex-col">
                  <span class="truncate text-[15px] font-semibold">
                    <EmojiText :text="creator.name" :emojis="creator.emojis" />
                  </span>
                  <span class="truncate text-small text-mute">@{{ creator.acct }}</span>
                </span>
              </span>
              <span v-if="creator.bio" class="line-clamp-2 text-[14px] leading-[1.4] text-ink-soft">
                <EmojiText :text="creator.bio" :emojis="creator.emojis" />
              </span>
              <span class="mt-auto grid grid-cols-3 gap-1.5">
                <img
                  v-for="photo in [creator.cover, ...creator.more].slice(0, 3)"
                  :key="photo.key"
                  :src="photo.src"
                  :alt="photo.alt"
                  loading="lazy"
                  class="block aspect-square w-full rounded-[12px] bg-bg object-cover"
                  :style="photo.position ? { objectPosition: photo.position } : undefined"
                />
              </span>
            </RouterLink>
          </li>
        </ul>
      </section>

      <section
        v-if="on('join')"
        aria-labelledby="landing-join"
        data-landing-join
        class="flex flex-col gap-6 rounded-[28px] bg-[#111113] p-7 text-white sm:flex-row sm:items-center sm:justify-between sm:rounded-[36px] sm:p-10 dark:bg-tile"
      >
        <div class="flex min-w-0 flex-col gap-2">
          <h2
            id="landing-join"
            class="font-display text-[30px] leading-[1.05] font-bold tracking-[-0.04em] wrap-anywhere sm:text-[40px]"
          >
            {{ text('join_title') }}
          </h2>
          <p class="text-[15px] text-white/75">
            <template v-if="stats">
              {{ t('webui.landing.members', { count: formatCount(stats.user_count) }, stats.user_count) }} ·
            </template>
            <RouterLink :to="{ name: 'communityGuidelines' }" class="underline underline-offset-2">
              {{ t('helpcenter.communityGuidelines') }}
            </RouterLink>
          </p>
        </div>
        <LandingActions :can-register="canRegister" tone="dark" class="shrink-0" />
      </section>
    </main>

    <LandingFooter :domain="domain" />
  </div>
</template>
