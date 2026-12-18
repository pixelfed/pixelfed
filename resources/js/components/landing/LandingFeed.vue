<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { I18nT } from 'vue-i18n'
import type { Landing } from '@/api/instance'
import EmojiText from '@/components/EmojiText.vue'
import GuestHeader from '@/components/GuestHeader.vue'
import LandingActions from '@/components/landing/LandingActions.vue'
import LandingFooter from '@/components/landing/LandingFooter.vue'
import LandingSideCreators from '@/components/landing/LandingSideCreators.vue'
import LandingSideGuidelines from '@/components/landing/LandingSideGuidelines.vue'
import { useLandingContent, type LandingPhoto } from '@/composables/useLandingContent'
import { useI18n } from '@/i18n'
import { LANDING_GRADIENT } from '@/lib/landingLayouts'
import { formatCount, timeAgo } from '@/utils/format'

type TabKey = 'popular' | 'featured'

interface Tab {
  key: TabKey
  label: string
  items: LandingPhoto[]
}

const props = defineProps<{ landing: Landing }>()
const { t } = useI18n()

const { domain, canRegister, rules, stats, popular, featured, creators, banner, dropBanner, on, text } =
  useLandingContent(() => props.landing)

const selected = ref<TabKey>(props.landing.options.open_on ?? 'popular')

watch(
  () => props.landing.options.open_on,
  (value) => (selected.value = value ?? 'popular'),
)

const tabs = computed<Tab[]>(() => {
  const list: Tab[] = []
  if (on('popular') && popular.value.length) {
    list.push({ key: 'popular', label: t('landing.feed.popular'), items: popular.value })
  }
  if (on('featured') && featured.value.length) {
    list.push({ key: 'featured', label: t('landing.feed.featured'), items: featured.value })
  }
  return list
})
const active = computed(() => tabs.value.find((tab) => tab.key === selected.value) ?? tabs.value[0] ?? null)
const showServer = computed(() => on('server'))
const showCreators = computed(() => on('creators') && creators.value.length > 0)
const showGuidelines = computed(() => on('guidelines') && rules.value.length > 0)
const showAside = computed(() => showServer.value || showCreators.value || showGuidelines.value)

function ratio(aspect: number | null): number {
  return Math.min(Math.max(aspect ?? 1, 0.8), 1.91)
}

function likes(count: number): string {
  return t('landing.feed.likes', { count: formatCount(count) }, count)
}

async function onTabKey(event: KeyboardEvent) {
  if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
    return
  }
  event.preventDefault()
  const index = tabs.value.findIndex((tab) => tab.key === active.value?.key)
  const next = tabs.value[(index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.value.length) % tabs.value.length]
  selected.value = next.key
  await nextTick()
  document.getElementById(`landing-tab-${next.key}`)?.focus()
}
</script>

<template>
  <div class="flex min-h-dvh flex-col bg-bg text-ink">
    <GuestHeader />

    <main
      class="mx-auto grid w-full flex-1 items-start gap-x-14 gap-y-6 px-4 pt-2 pb-8 sm:px-6"
      :class="
        active && showAside
          ? 'max-w-[64rem] lg:grid-cols-[minmax(0,600px)_minmax(0,340px)] lg:justify-center'
          : 'max-w-[600px]'
      "
    >
      <h1 v-if="!showServer" class="sr-only">{{ domain }}</h1>

      <section
        v-if="showServer && active"
        aria-labelledby="landing-headline-compact"
        data-landing-server-compact
        class="flex flex-col gap-2 rounded-[24px] bg-tile p-5 lg:hidden"
      >
        <h1
          id="landing-headline-compact"
          class="font-display text-[26px] leading-[1.1] font-bold tracking-[-0.04em] wrap-anywhere"
        >
          {{ text('headline') }}
        </h1>
        <p class="line-clamp-3 text-[15px] leading-[1.45] text-ink-soft">{{ text('tagline') }}</p>
        <LandingActions :can-register="canRegister" class="mt-2" />
      </section>

      <section v-if="active" :aria-label="t('landing.feed.posts')" class="flex min-w-0 flex-col gap-6">
        <div
          v-if="tabs.length > 1"
          role="tablist"
          :aria-label="t('landing.feed.posts')"
          class="flex gap-2"
          @keydown="onTabKey"
        >
          <button
            v-for="tab in tabs"
            :id="`landing-tab-${tab.key}`"
            :key="tab.key"
            type="button"
            role="tab"
            :aria-selected="active.key === tab.key"
            :aria-controls="`landing-panel-${tab.key}`"
            :tabindex="active.key === tab.key ? 0 : -1"
            class="inline-flex h-10 items-center rounded-full px-[18px] text-[15px] font-semibold transition-colors"
            :class="active.key === tab.key ? 'bg-ink text-bg' : 'bg-tile hover:bg-hover'"
            @click="selected = tab.key"
          >
            {{ tab.label }}
          </button>
        </div>

        <div
          :id="`landing-panel-${active.key}`"
          :role="tabs.length > 1 ? 'tabpanel' : undefined"
          :aria-labelledby="tabs.length > 1 ? `landing-tab-${active.key}` : undefined"
          data-landing-feed
          class="flex flex-col gap-9"
        >
          <article v-for="post in active.items" :key="post.key" class="flex flex-col gap-3">
            <header class="flex min-w-0 items-center gap-2.5">
              <RouterLink
                :to="{ name: 'profile', params: { username: post.acct } }"
                class="flex min-w-0 items-center gap-2.5"
              >
                <img
                  :src="post.avatar"
                  alt=""
                  loading="lazy"
                  class="size-9 shrink-0 rounded-full bg-tile object-cover"
                />
                <span class="truncate text-[15px] font-semibold">{{ post.username }}</span>
              </RouterLink>
              <time :datetime="post.createdAt" class="shrink-0 text-small text-mute">
                · {{ timeAgo(post.createdAt, 'short') }}
              </time>
            </header>
            <RouterLink
              :to="{ name: 'post', params: { username: post.acct, id: post.id } }"
              class="block overflow-hidden rounded-[20px] bg-tile"
            >
              <img
                :src="post.full"
                :alt="post.alt"
                loading="lazy"
                decoding="async"
                class="block w-full object-cover"
                :style="{ aspectRatio: ratio(post.aspect), objectPosition: post.position }"
              />
            </RouterLink>
            <p class="text-[15px] font-semibold tabular-nums">{{ likes(post.likes) }}</p>
            <p v-if="post.caption" class="-mt-1.5 line-clamp-3 text-[15px] leading-[1.45] wrap-anywhere">
              <RouterLink :to="{ name: 'profile', params: { username: post.acct } }" class="font-semibold">
                {{ post.username }}
              </RouterLink>
              <EmojiText :text="` ${post.caption}`" :emojis="post.captionEmojis" />
            </p>
          </article>

          <div class="flex flex-col items-start gap-4 rounded-[24px] bg-tile p-6">
            <p class="font-display text-[22px] leading-tight font-bold tracking-[-0.03em]">
              {{ t('landing.feed.seeMore', { domain }) }}
            </p>
            <LandingActions :can-register="canRegister" />
          </div>
        </div>
      </section>

      <aside v-if="showAside" :aria-label="t('landing.server.aboutLabel')" class="flex flex-col gap-4">
        <section
          v-if="showServer"
          aria-labelledby="landing-headline"
          data-landing-server-card
          class="flex flex-col overflow-hidden rounded-[28px] bg-tile"
          :class="active ? 'max-lg:hidden' : ''"
        >
          <div class="h-[140px]">
            <img v-if="banner" :src="banner" alt="" class="size-full object-cover" @error="dropBanner" />
            <div v-else aria-hidden="true" class="size-full" :style="{ background: LANDING_GRADIENT }" />
          </div>
          <div class="flex flex-col gap-3 p-6">
            <h1
              id="landing-headline"
              class="font-display text-[30px] leading-[1.05] font-bold tracking-[-0.04em] wrap-anywhere"
            >
              {{ text('headline') }}
            </h1>
            <p class="text-[15px] leading-[1.45] text-ink-soft">
              {{ text('tagline') }}
            </p>
            <p v-if="stats" class="flex flex-wrap gap-x-6 gap-y-1 text-[15px] tabular-nums">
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
            <LandingActions :can-register="canRegister" stack class="mt-1" />
          </div>
        </section>
        <LandingSideCreators v-if="showCreators" :title="text('creators_title')" :creators="creators" />
        <LandingSideGuidelines v-if="showGuidelines" :title="text('guidelines_title')" :rules="rules" />
      </aside>
    </main>

    <LandingFooter :domain="domain" />
  </div>
</template>
