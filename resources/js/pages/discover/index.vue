<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import DiscoverGrid from '@/components/DiscoverGrid.vue'
import DiscoverIntro from '@/components/DiscoverIntro.vue'
import DiscoverLayoutSwitch from '@/components/DiscoverLayoutSwitch.vue'
import {
  useDiscoverDismissals,
  useDiscoverFeed,
  useDiscoverHome,
  useDiscoverLayout,
  useDiscoverSettingsUpdate,
} from '@/composables/useDiscover'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useToast } from '@/composables/useToast'
import { loginUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import type { DiscoverHideKind, DiscoverSettings, Status } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

const FOR_YOU = 'for_you'
const TRENDING = 'trending'
const BLOCK = 12
const BIG = [0, 7]

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { active, isCompact } = useLayout()
const { user } = useSession()
const toast = useToast()
const layout = useDiscoverLayout()
const home = useDiscoverHome()
const settingsUpdate = useDiscoverSettingsUpdate()
const { dismissals, dismiss, undo } = useDiscoverDismissals()
const sentinel = ref<HTMLElement | null>(null)
const intro = ref<'first' | 'info' | null>(null)

const server = appConfig.domain
const isDock = computed(() => active.value === 'dock')
const { config: siteConfig } = useSiteConfig()
const kitsOn = computed(() => siteConfig.value?.features?.starter_kits !== false)
const categories = computed(() => home.data.value?.categories ?? [])
const requested = computed(() => (typeof route.query.feed === 'string' && route.query.feed) || FOR_YOU)
const builtIn = (value: string) => value === FOR_YOU || value === TRENDING
const feed = computed(() => {
  const value = requested.value
  if (builtIn(value) || !home.data.value) {
    return value
  }
  return categories.value.some((category) => category.slug === value) ? value : FOR_YOU
})
const category = computed(() => categories.value.find((item) => item.slug === feed.value) ?? null)
const settings = computed(() => home.data.value?.settings ?? null)
const posts = useDiscoverFeed(feed, () => builtIn(feed.value) || !!home.data.value)
const state = computed(
  () =>
    (feed.value === FOR_YOU ? posts.data.value?.pages[0]?.meta.state : undefined) ??
    home.data.value?.state ??
    'popular',
)

const blocked = computed(() => [home.error.value, posts.error.value].some(isForbidden))
const loading = computed(() => posts.isPending.value && !blocked.value)

const chips = computed<{ value: string; label: string; icon?: IconName }[]>(() => [
  {
    value: FOR_YOU,
    label: user.value ? t('webui.discover.title') : t('webui.common.popular'),
    icon: 'sparkles-outline',
  },
  { value: TRENDING, label: t('webui.common.trending'), icon: 'flame-outline' },
  ...categories.value.map((item) => ({ value: item.slug, label: item.name })),
])

const subtitle = computed(() => {
  if (feed.value === TRENDING) {
    return t('webui.discover.subtitle_trending', { server })
  }
  if (category.value) {
    return t('webui.discover.subtitle_category', { category: category.value.name })
  }
  if (state.value === 'personal') {
    return t('webui.discover.subtitle_personal')
  }
  if (state.value === 'learning') {
    return t('webui.discover.subtitle_learning', { server })
  }
  return t('webui.discover.subtitle_popular', { server })
})

const hiddenAuthors = computed(
  () =>
    new Set(
      Object.values(dismissals.value)
        .filter((entry) => entry.kind === 'author')
        .map((entry) => entry.accountId),
    ),
)

const statuses = computed(() => {
  const seen = new Set<string>()
  const out: Status[] = []
  for (const page of posts.data.value?.pages ?? []) {
    for (const status of page.data) {
      if (seen.has(status.id)) {
        continue
      }
      seen.add(status.id)
      const own = dismissals.value[status.id]
      if (own ? own.feed !== feed.value : hiddenAuthors.value.has(status.account.id)) {
        continue
      }
      out.push(status)
    }
  }
  return out
})

const dismissed = computed(() => {
  const out: Record<string, DiscoverHideKind> = {}
  for (const [id, entry] of Object.entries(dismissals.value)) {
    if (entry.feed === feed.value) {
      out[id] = entry.kind
    }
  }
  return out
})

const emptyText = computed(() => {
  if (category.value) {
    return t('webui.discover.empty_category', { category: category.value.name })
  }
  if (feed.value === TRENDING) {
    return t('webui.discover.empty_trending')
  }
  return t('webui.discover.empty', { server })
})

watch(
  () => !!user.value && settings.value?.intro_seen === false && settings.value.available,
  (first) => {
    if (first && intro.value === null) {
      intro.value = 'first'
    }
  },
  { immediate: true },
)

const kitsLink = computed(() => [
  'inline-flex shrink-0 items-center gap-1.5 rounded-full pr-2.5 font-semibold whitespace-nowrap ring-1 ring-edge ring-inset hover:bg-tile',
  isDock.value ? 'h-[34px] pl-3 text-[13px]' : 'h-9 pl-3.5 text-[14px]',
])

useDocumentTitle(() => t('webui.discover.title'))

useInfiniteScroll(sentinel, () => {
  if (posts.hasNextPage.value && !posts.isFetchingNextPage.value) {
    posts.fetchNextPage()
  }
})

function isForbidden(error: unknown): boolean {
  return isAxiosError(error) && [401, 403].includes(error.response?.status ?? 0)
}

function big(index: number): boolean {
  return BIG.includes(index % BLOCK)
}

function pick(value: string) {
  if (value === feed.value) {
    return
  }
  router.replace({ query: value === FOR_YOU ? {} : { feed: value } })
}

function finishIntro(patch: Partial<DiscoverSettings>) {
  intro.value = null
  settingsUpdate.mutate({ intro_seen: true, ...patch })
}

function closeIntro() {
  if (intro.value === 'first') {
    finishIntro({})
    return
  }
  intro.value = null
}

function hide(status: Status, kind: DiscoverHideKind) {
  dismiss(status, kind, feed.value).catch(() => {
    toast.show({
      message: kind === 'author' ? t('webui.discover.hide_author_failed') : t('webui.discover.hide_post_failed'),
    })
  })
}

function restore(status: Status, kind: DiscoverHideKind) {
  undo(status, kind).catch(() => {
    toast.show({ message: t('webui.discover.undo_failed') })
  })
}

async function copy(status: Status) {
  const url =
    status.url ||
    new URL(
      router.resolve({ name: 'post', params: { username: status.account.acct, id: status.id } }).href,
      window.location.origin,
    ).href
  try {
    await navigator.clipboard.writeText(url)
    toast.show({ message: t('webui.common.link_copied'), icon: 'link-outline' })
  } catch {
    toast.show({ message: t('webui.discover.copy_failed') })
  }
}
</script>

<template>
  <div class="flex flex-col" :class="isDock ? 'gap-3' : 'gap-[18px] pt-9'">
    <header v-if="isDock" class="flex min-h-12 items-center justify-between gap-2">
      <h1 class="font-display text-[24px] leading-[1.15] font-bold tracking-[-0.03em]">
        {{ t('webui.discover.title') }}
      </h1>
      <div class="-mr-2 flex items-center gap-0.5">
        <DiscoverLayoutSwitch v-model="layout" small />
        <button
          type="button"
          :aria-label="t('webui.discover.how_it_works')"
          class="flex size-10 items-center justify-center rounded-full text-mute hover:bg-tile hover:text-ink"
          data-discover-info
          @click="intro = 'info'"
        >
          <AppIcon name="information-circle-outline" :size="22" />
        </button>
        <RouterLink
          :to="{ name: 'search' }"
          :aria-label="t('webui.common.search')"
          class="flex size-10 items-center justify-center rounded-full hover:bg-tile"
          data-discover-search
        >
          <AppIcon name="search-outline" :size="22" />
        </RouterLink>
      </div>
    </header>

    <header v-else class="flex flex-wrap items-end justify-between gap-x-4 gap-y-2">
      <div class="flex min-w-0 flex-col gap-1.5">
        <h1 class="font-display text-[30px] leading-[1.1] font-bold tracking-[-0.03em]">
          {{ t('webui.discover.title') }}
        </h1>
        <p class="text-[14px] text-mute" data-discover-subtitle>{{ subtitle }}</p>
      </div>
      <div class="flex items-center gap-1.5">
        <button
          type="button"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3 text-[13px] font-semibold text-mute hover:bg-tile hover:text-ink"
          data-discover-info
          @click="intro = 'info'"
        >
          <AppIcon name="information-circle-outline" :size="17" />
          {{ t('webui.discover.how_it_works') }}
        </button>
        <DiscoverLayoutSwitch v-model="layout" />
      </div>
    </header>

    <div v-if="!blocked" class="flex items-center gap-2">
      <div
        role="group"
        :aria-label="t('webui.discover.feeds')"
        class="flex min-w-0 flex-1 [scrollbar-width:none] gap-2 overflow-x-auto overscroll-x-contain [&::-webkit-scrollbar]:hidden"
        :class="
          isCompact
            ? '-mx-4 px-4 sm:-mx-6 sm:px-6'
            : kitsOn
              ? '[mask-image:linear-gradient(to_right,black_calc(100%-28px),transparent)]'
              : ''
        "
        data-discover-chips
      >
        <RouterLink v-if="kitsOn && isCompact" :to="{ name: 'starterKits' }" :class="kitsLink" data-discover-kits>
          <AppIcon name="people-outline" :size="15" />
          {{ t('webui.discover.starter_kits') }}
          <AppIcon name="chevron-forward" :size="13" class="opacity-70" />
        </RouterLink>
        <button
          v-for="chip in chips"
          :key="chip.value"
          type="button"
          :aria-pressed="feed === chip.value"
          class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 font-semibold whitespace-nowrap"
          :class="[
            isDock ? 'h-[34px] text-[13px]' : 'h-9 text-[14px]',
            feed === chip.value ? 'bg-ink text-bg' : 'bg-tile hover:bg-screen',
          ]"
          :data-feed="chip.value"
          @click="pick(chip.value)"
        >
          <AppIcon v-if="chip.icon" :name="chip.icon" :size="16" />
          {{ chip.label }}
        </button>
      </div>
      <template v-if="kitsOn && !isCompact">
        <span aria-hidden="true" class="h-[22px] w-px shrink-0 bg-line" />
        <RouterLink :to="{ name: 'starterKits' }" :class="kitsLink" data-discover-kits>
          <AppIcon name="people-outline" :size="16" />
          {{ t('webui.discover.starter_kits') }}
          <AppIcon name="chevron-forward" :size="14" class="opacity-70" />
        </RouterLink>
      </template>
    </div>

    <div
      v-if="blocked"
      class="mx-auto flex max-w-[360px] flex-col items-center gap-3 py-16 text-center"
      data-discover-login
    >
      <span class="flex size-16 items-center justify-center rounded-full bg-tile">
        <AppIcon name="compass-outline" :size="30" />
      </span>
      <h2 class="font-display text-title">{{ t('webui.discover.login_title') }}</h2>
      <p class="text-[15px] text-pretty text-mute">{{ t('webui.discover.login_body', { server }) }}</p>
      <a
        :href="loginUrl(route.fullPath)"
        class="mt-2 inline-flex h-11 items-center rounded-full bg-ink px-6 text-[15px] font-semibold text-bg"
      >
        {{ t('webui.common.log_in') }}
      </a>
    </div>

    <div
      v-else-if="loading"
      class="grid animate-pulse grid-cols-3 motion-reduce:animate-none"
      :class="isCompact ? '-mx-4 gap-0.5 sm:-mx-6' : 'gap-1'"
      aria-hidden="true"
      data-discover-skeleton
    >
      <span
        v-for="n in BLOCK"
        :key="n"
        class="aspect-square bg-tile"
        :class="[big(n - 1) ? 'col-span-2 row-span-2' : '', isCompact ? '' : 'rounded-[4px]']"
      />
    </div>

    <div v-else-if="posts.isError.value" class="flex flex-col items-center gap-2 py-16 text-center">
      <p class="text-mute">{{ t('webui.discover.load_failed') }}</p>
      <button type="button" class="min-h-touch text-small font-semibold text-accent" @click="posts.refetch()">
        {{ t('webui.common.try_again') }}
      </button>
    </div>

    <p v-else-if="statuses.length === 0" class="py-16 text-center text-pretty text-mute" data-discover-empty>
      {{ emptyText }}
    </p>

    <template v-else>
      <div :class="isCompact ? '-mx-4 sm:-mx-6' : ''">
        <DiscoverGrid
          :statuses="statuses"
          :layout="layout"
          :compact="isCompact"
          :can-hide="!!user"
          :dismissed="dismissed"
          @hide="hide"
          @undo="restore"
          @copy="copy"
        />
      </div>
      <p v-if="!posts.hasNextPage.value" class="py-8 text-center text-small text-mute" data-discover-end>
        {{ t('webui.discover.end') }}
      </p>
    </template>

    <div ref="sentinel" class="h-px" />

    <DiscoverIntro
      v-if="intro"
      :mode="intro"
      :server="server"
      :sheet="isCompact"
      :signed-in="!!user"
      :personalized="(settings?.personalized ?? true) && (settings?.available ?? true)"
      :pending="settingsUpdate.isPending.value"
      :previews="statuses"
      @accept="finishIntro({})"
      @decline="finishIntro({ personalized: false })"
      @close="closeIntro"
    />
  </div>
</template>
