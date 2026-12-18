<script setup lang="ts">
import { computed } from 'vue'
import { I18nT } from 'vue-i18n'
import type { Landing } from '@/api/instance'
import markUrl from '@/assets/pixelfed-mark.png'
import GuestHeader from '@/components/GuestHeader.vue'
import LandingActions from '@/components/landing/LandingActions.vue'
import LandingFooter from '@/components/landing/LandingFooter.vue'
import LandingPhotoTile from '@/components/landing/LandingPhotoTile.vue'
import LandingSideCreators from '@/components/landing/LandingSideCreators.vue'
import LandingSideGuidelines from '@/components/landing/LandingSideGuidelines.vue'
import { useLandingContent } from '@/composables/useLandingContent'
import { useI18n } from '@/i18n'
import { LANDING_GRADIENT } from '@/lib/landingLayouts'
import { formatCount } from '@/utils/format'

const props = defineProps<{ landing: Landing }>()
const { t } = useI18n()

const { domain, canRegister, rules, stats, popular, creators, banner, dropBanner, on, text } = useLandingContent(
  () => props.landing,
)

const runBy = computed(() => props.landing.run_by)
const chips = computed(() => {
  if (!on('details')) {
    return []
  }
  const list: { key: 'members' | 'posts' | 'since'; value: string }[] = []
  if (stats.value) {
    list.push({ key: 'members', value: formatCount(stats.value.user_count) })
    list.push({ key: 'posts', value: formatCount(stats.value.status_count) })
  }
  if (props.landing.since) {
    list.push({ key: 'since', value: props.landing.since })
  }
  return list
})
const grid = computed(() => (on('popular') ? popular.value.slice(0, props.landing.options.grid ?? 9) : []))
const showCreators = computed(() => on('creators') && creators.value.length > 0)
const showGuidelines = computed(() => on('guidelines') && rules.value.length > 0)
const showAside = computed(() => showCreators.value || showGuidelines.value)
</script>

<template>
  <div class="flex min-h-dvh flex-col bg-bg text-ink">
    <GuestHeader />

    <main class="mx-auto flex w-full max-w-[75rem] flex-1 flex-col gap-14 px-4 pt-2 pb-8 sm:px-6">
      <section aria-labelledby="landing-headline" class="flex flex-col">
        <div class="relative" :class="on('banner') ? 'pb-11 sm:pb-[54px]' : ''">
          <div
            v-if="on('banner')"
            data-landing-banner
            class="aspect-[2/1] w-full overflow-hidden rounded-[24px] bg-tile sm:aspect-auto sm:h-[300px] sm:rounded-[32px]"
          >
            <img v-if="banner" :src="banner" alt="" class="size-full object-cover" @error="dropBanner" />
            <div v-else aria-hidden="true" class="size-full" :style="{ background: LANDING_GRADIENT }" />
          </div>
          <span
            class="flex size-[84px] items-center justify-center rounded-[26px] bg-bg sm:size-[108px] sm:rounded-[32px]"
            :class="on('banner') ? 'absolute bottom-0 left-3 sm:left-7' : ''"
          >
            <img :src="markUrl" alt="" class="size-14 sm:size-[72px] dark:invert" />
          </span>
        </div>

        <div class="mt-4 flex flex-col gap-4 sm:mt-6 sm:flex-row sm:items-start sm:justify-between sm:gap-8">
          <h1
            id="landing-headline"
            class="font-display text-[38px] leading-[1.02] font-bold tracking-[-0.045em] text-balance wrap-anywhere sm:text-[56px]"
          >
            {{ text('headline') }}
          </h1>
          <LandingActions :can-register="canRegister" size="lg" class="shrink-0 max-sm:hidden sm:pt-2" />
        </div>
        <p class="mt-4 max-w-[46rem] text-[16px] leading-[1.5] text-pretty text-ink-soft sm:text-[18px]">
          {{ text('tagline') }}
        </p>
        <ul v-if="chips.length || runBy" :aria-label="t('landing.server.aboutLabel')" class="mt-4 flex flex-wrap gap-2">
          <li
            v-for="chip in chips"
            :key="chip.key"
            class="inline-flex h-9 items-center gap-1.5 rounded-full bg-tile px-3.5 text-[14px] tabular-nums"
          >
            <i18n-t v-if="chip.key === 'members'" scope="global" keypath="landing.stats.members" tag="span">
              <template #count>
                <strong class="font-semibold">{{ chip.value }}</strong>
              </template>
            </i18n-t>
            <i18n-t v-else-if="chip.key === 'posts'" scope="global" keypath="landing.stats.posts" tag="span">
              <template #count>
                <strong class="font-semibold">{{ chip.value }}</strong>
              </template>
            </i18n-t>
            <template v-else>{{ t('landing.server.since', { date: chip.value }) }}</template>
          </li>
          <li v-if="runBy">
            <RouterLink
              :to="{ name: 'profile', params: { username: runBy.acct } }"
              data-landing-run-by
              class="inline-flex h-9 items-center gap-2 rounded-full bg-tile pr-3.5 pl-1.5 text-[14px]"
            >
              <img :src="runBy.avatar" alt="" class="size-6 rounded-full bg-bg object-cover" />
              <i18n-t scope="global" keypath="landing.server.runBy" tag="span">
                <template #acct>
                  <strong class="font-semibold">@{{ runBy.acct }}</strong>
                </template>
              </i18n-t>
            </RouterLink>
          </li>
        </ul>
        <LandingActions :can-register="canRegister" class="mt-6 sm:hidden" />
      </section>

      <div
        v-if="grid.length || showAside"
        class="grid items-start gap-x-12 gap-y-12"
        :class="grid.length && showAside ? 'lg:grid-cols-[minmax(0,1fr)_360px]' : ''"
      >
        <section v-if="grid.length" aria-labelledby="landing-popular" class="flex min-w-0 flex-col gap-4">
          <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <h2
              id="landing-popular"
              class="font-display text-[26px] leading-[1.1] font-bold tracking-[-0.04em] sm:text-[30px]"
            >
              {{ text('popular_title') }}
            </h2>
            <p class="text-small text-mute">
              {{ t('landing.server.popularNote', { count: formatCount(landing.min_likes) }) }}
            </p>
          </div>
          <ul class="grid grid-cols-3 gap-1.5 sm:gap-2">
            <li v-for="photo in grid" :key="photo.key">
              <LandingPhotoTile :photo="photo" />
            </li>
          </ul>
        </section>
        <aside v-if="showAside" :aria-label="t('landing.server.moreAboutLabel')" class="flex flex-col gap-4">
          <LandingSideCreators v-if="showCreators" :title="text('creators_title')" :creators="creators" />
          <LandingSideGuidelines v-if="showGuidelines" :title="text('guidelines_title')" :rules="rules" />
        </aside>
      </div>
    </main>

    <LandingFooter :domain="domain" />
  </div>
</template>
