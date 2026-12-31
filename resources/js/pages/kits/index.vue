<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import KitBrowseCard from '@/components/KitBrowseCard.vue'
import SearchField from '@/components/SearchField.vue'
import StarterKitEditor from '@/components/StarterKitEditor.vue'
import { useDebounced } from '@/composables/useDebounced'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { useStarterKitBrowse, useStarterKitExplore } from '@/composables/useStarterKits'
import { useTranslationConfig } from '@/composables/useTranslation'
import { appConfig } from '@/lib/config'
import { baseLanguage, languageName, localeLanguage } from '@/lib/languages'
import type { StarterKit, StarterKitScope, StarterKitSort } from '@/types/pixelfed'

const route = useRoute()
const router = useRouter()
const { active } = useLayout()
const { isAuthenticated } = useSession()
const translation = useTranslationConfig()

const isDock = computed(() => active.value === 'dock')

function one(value: unknown): string {
  return typeof value === 'string' ? value : Array.isArray(value) && typeof value[0] === 'string' ? value[0] : ''
}

const scope = computed<StarterKitScope>(() => (one(route.query.from) === 'elsewhere' ? 'remote' : 'local'))
const sort = computed<StarterKitSort>(() => (one(route.query.sort) === 'new' ? 'new' : 'popular'))
const topic = computed(() => one(route.query.topic).replace(/^#/, '') || null)
const readOnly = computed(() => one(route.query.lang) === 'read')
const following = computed(() => one(route.query.following) === '1' && isAuthenticated.value)

const text = ref(one(route.query.q))
const debounced = useDebounced(text, 300)
const q = computed(() => debounced.value.trim())

function update(patch: Record<string, string | null>) {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    const v = typeof value === 'string' ? value : one(value)
    if (v) {
      query[key] = v
    }
  }
  router.replace({ query })
}

watch(q, (value) => {
  if (value !== one(route.query.q)) {
    update({ q: value || null })
  }
})

watch(
  () => one(route.query.q),
  (value) => {
    if (value !== text.value.trim()) {
      text.value = value
    }
  },
)

const readLanguages = computed(() => {
  const list: string[] = []
  const add = (code: string | null | undefined) => {
    const base = code ? baseLanguage(code) : ''
    if (base && !list.includes(base)) {
      list.push(base)
    }
  }
  const config = translation.data.value
  if (config) {
    add(config.interface)
    config.languages.forEach(add)
  } else {
    add(localeLanguage(document.documentElement.lang))
    add(localeLanguage(navigator.language))
  }
  return list
})
const languages = computed(() => (readOnly.value ? readLanguages.value : []))
const readNames = computed(() =>
  readLanguages.value
    .map((code) => languageName(code))
    .filter(Boolean)
    .join(', '),
)

const explore = useStarterKitExplore(scope, languages)
const data = computed(() => explore.data.value)
const enabled = computed(() => data.value?.enabled !== false)
const remoteOn = computed(() => !!data.value?.remote)
const topics = computed(() => {
  const list = data.value?.topics ?? []
  return topic.value && !list.some((t) => t.toLowerCase() === topic.value?.toLowerCase())
    ? [topic.value, ...list]
    : list
})

const sections = computed(() => scope.value === 'local' && !topic.value && !q.value && !following.value)
const picks = computed(() => (sections.value ? (data.value?.picks ?? []) : []))
const friends = computed(() => (sections.value ? (data.value?.following ?? []) : []))

const browse = useStarterKitBrowse(
  computed(() => ({
    scope: scope.value,
    sort: sort.value,
    topic: topic.value,
    q: q.value,
    languages: languages.value,
    following: following.value,
    shelves: sections.value,
  })),
  enabled,
)
const kits = computed(() => browse.data.value?.pages.flatMap((page) => page.data) ?? [])
const loading = computed(() => browse.isPending.value || explore.isPending.value)

const sentinel = ref<HTMLElement | null>(null)
useInfiniteScroll(sentinel, () => {
  if (browse.hasNextPage.value && !browse.isFetchingNextPage.value) {
    browse.fetchNextPage()
  }
})

const heading = computed(() => {
  if (following.value) {
    return 'From people you follow'
  }
  if (q.value) {
    return `Results for “${q.value}”`
  }
  if (topic.value) {
    return scope.value === 'remote' ? `#${topic.value} from other servers` : `#${topic.value}`
  }
  if (scope.value === 'remote') {
    return 'From other servers'
  }
  return 'All starter kits'
})

const empty = computed(() => {
  const where = readOnly.value ? ' in languages you read' : ''
  if (q.value) {
    return `No starter kits match “${q.value}”${where}.`
  }
  if (topic.value) {
    return `No starter kits about #${topic.value}${where}.`
  }
  if (scope.value === 'remote') {
    return readOnly.value
      ? 'No kits from other servers in languages you read.'
      : 'No kits from other servers yet. Paste a link to one in Search to open it here.'
  }
  if (following.value) {
    return 'People you follow have not made any starter kits yet.'
  }
  return readOnly.value ? 'No starter kits in languages you read yet.' : 'No starter kits yet.'
})

const subtitle = computed(() =>
  scope.value === 'remote'
    ? 'Kits people here have opened. Paste a link to any kit in Search to open a new one.'
    : `People worth following, put together by people on ${appConfig.domain}.`,
)

const SORTS: { key: StarterKitSort; label: string }[] = [
  { key: 'popular', label: 'Popular' },
  { key: 'new', label: 'New' },
]

const creating = ref(false)

function onCreated(kit: StarterKit) {
  creating.value = false
  router.push({ name: 'starterKit', params: { id: kit.id } })
}

function pickTopic(value: string | null) {
  update({ topic: value, following: null })
}

const segment = 'inline-flex shrink-0 gap-0.5 rounded-full bg-tile p-1'
const segmentButton = (on: boolean) =>
  [
    'h-8 shrink-0 rounded-full px-3.5 text-small font-semibold whitespace-nowrap',
    on ? 'bg-surface text-ink shadow-[0_1px_3px_rgb(0_0_0/0.08)] dark:bg-screen' : 'text-mute hover:text-ink',
  ].join(' ')
const chipClass = (on: boolean) => [
  'inline-flex shrink-0 items-center rounded-full px-3.5 font-semibold whitespace-nowrap',
  isDock.value ? 'h-[34px] text-[13px]' : 'h-9 text-[14px]',
  on ? 'bg-primary text-on-primary' : 'bg-tile hover:bg-screen',
]
const menuButton = computed(() => [
  'inline-flex shrink-0 items-center gap-1.5 rounded-full pr-3 pl-3.5 font-semibold whitespace-nowrap ring-1 ring-edge ring-inset hover:bg-tile aria-expanded:ring-ink',
  isDock.value ? 'h-[34px] text-[13px]' : 'h-9 text-[14px]',
])

useDocumentTitle('Starter kits')
</script>

<template>
  <div class="flex flex-col" :class="isDock ? 'gap-3' : 'gap-4 pt-9'" data-kits-page>
    <header v-if="isDock" class="-ml-2 flex min-h-12 items-center gap-1">
      <RouterLink
        :to="{ name: 'discover' }"
        aria-label="Back to Discover"
        class="flex size-10 shrink-0 items-center justify-center rounded-full hover:bg-tile"
        data-page-back
      >
        <AppIcon name="chevron-back" :size="22" />
      </RouterLink>
      <h1 class="min-w-0 flex-1 truncate font-display text-[24px] leading-[1.15] font-bold tracking-[-0.03em]">
        Starter kits
      </h1>
      <button
        v-if="data?.can_create"
        type="button"
        aria-label="New starter kit"
        class="-mr-2 flex size-10 shrink-0 items-center justify-center rounded-full hover:bg-tile"
        data-kits-new
        @click="creating = true"
      >
        <AppIcon name="add-outline" :size="24" />
      </button>
    </header>

    <header v-else class="flex flex-col gap-2">
      <RouterLink
        :to="{ name: 'discover' }"
        class="inline-flex items-center gap-0.5 self-start text-small text-mute hover:text-ink"
        data-page-back
      >
        <AppIcon name="chevron-back" :size="14" />
        Discover
      </RouterLink>
      <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
        <div class="flex min-w-0 flex-col gap-1.5">
          <h1 class="font-display text-[30px] leading-[1.1] font-bold tracking-[-0.03em]">Starter kits</h1>
          <p class="text-[14px] text-mute" data-kits-subtitle>{{ subtitle }}</p>
        </div>
        <button
          v-if="data?.can_create"
          type="button"
          class="inline-flex h-10 items-center gap-1.5 rounded-full px-4 text-[14px] font-semibold ring-1 ring-edge ring-inset hover:bg-tile"
          data-kits-new
          @click="creating = true"
        >
          <AppIcon name="add-outline" :size="18" />
          New starter kit
        </button>
      </div>
    </header>

    <p v-if="!enabled" class="py-16 text-center text-mute" data-kits-off>Starter kits are turned off on this server.</p>

    <template v-else>
      <form role="search" class="pt-1" @submit.prevent>
        <SearchField v-model="text" placeholder="Search starter kits" />
      </form>

      <div class="flex flex-col gap-2.5" :class="isDock ? '' : 'sm:flex-row sm:items-center sm:gap-3'">
        <div
          role="group"
          aria-label="Topics"
          class="flex min-w-0 flex-1 [scrollbar-width:none] gap-2 overflow-x-auto overscroll-x-contain [&::-webkit-scrollbar]:hidden"
          :class="isDock ? '-mx-4 px-4' : 'sm:[mask-image:linear-gradient(to_right,black_calc(100%-28px),transparent)]'"
          data-kits-topics
        >
          <button type="button" :aria-pressed="!topic" :class="chipClass(!topic)" @click="pickTopic(null)">All</button>
          <button
            v-for="name in topics"
            :key="name"
            type="button"
            :aria-pressed="topic?.toLowerCase() === name.toLowerCase()"
            :class="chipClass(topic?.toLowerCase() === name.toLowerCase())"
            :data-kit-topic="name"
            @click="pickTopic(topic?.toLowerCase() === name.toLowerCase() ? null : name)"
          >
            #{{ name }}
          </button>
        </div>

        <div class="flex shrink-0 gap-2">
          <DropdownMenu
            v-if="remoteOn"
            label="Where kits come from"
            :width="300"
            align="start"
            title="Where kits come from"
          >
            <template #trigger="{ toggle, expanded }">
              <button
                type="button"
                :class="menuButton"
                aria-haspopup="menu"
                :aria-expanded="expanded"
                data-kits-scope
                @click="toggle"
              >
                <AppIcon :name="scope === 'remote' ? 'globe-outline' : 'home-outline'" :size="16" />
                {{ scope === 'remote' ? 'Other servers' : appConfig.domain }}
                <AppIcon name="chevron-down" :size="14" class="opacity-70" />
              </button>
            </template>
            <DropdownItem
              icon="home-outline"
              :checked="scope === 'local'"
              sub="Made by people here"
              @select="update({ from: null, following: null })"
            >
              {{ appConfig.domain }}
            </DropdownItem>
            <DropdownItem
              icon="globe-outline"
              :checked="scope === 'remote'"
              sub="Kits people here have opened"
              @select="update({ from: 'elsewhere', following: null })"
            >
              Other servers
            </DropdownItem>
          </DropdownMenu>

          <DropdownMenu label="Languages" :width="280" title="Languages">
            <template #trigger="{ toggle, expanded }">
              <button
                type="button"
                :class="menuButton"
                aria-haspopup="menu"
                :aria-expanded="expanded"
                data-kits-language
                @click="toggle"
              >
                <AppIcon name="language-outline" :size="16" />
                {{ readOnly ? 'Languages I read' : 'Any language' }}
                <AppIcon name="chevron-down" :size="14" class="opacity-70" />
              </button>
            </template>
            <DropdownItem :checked="!readOnly" @select="update({ lang: null })">Any language</DropdownItem>
            <DropdownItem :checked="readOnly" :sub="readNames" @select="update({ lang: 'read' })">
              Languages I read
            </DropdownItem>
          </DropdownMenu>
        </div>
      </div>

      <div v-if="loading" class="flex flex-col gap-4 pt-4" aria-hidden="true" data-kits-loading>
        <span class="h-6 w-48 animate-pulse rounded-full bg-tile motion-reduce:animate-none" />
        <div class="grid grid-cols-[repeat(auto-fill,minmax(min(260px,100%),1fr))] gap-5">
          <span
            v-for="n in 3"
            :key="n"
            class="aspect-[2.5/1] animate-pulse rounded-[14px] bg-tile motion-reduce:animate-none"
          />
        </div>
      </div>

      <template v-else>
        <section v-if="picks.length" class="flex flex-col gap-2.5 pt-3" aria-labelledby="kits-picks" data-kits-picks>
          <h2 id="kits-picks" class="flex min-h-touch items-center font-display text-title">
            Picked by {{ appConfig.domain }}
          </h2>
          <div
            v-if="isDock"
            class="-mx-4 flex snap-x snap-mandatory scroll-px-4 [scrollbar-width:none] gap-3.5 overflow-x-auto overscroll-x-contain px-4 [&::-webkit-scrollbar]:hidden"
          >
            <KitBrowseCard
              v-for="kit in picks"
              :key="kit.id"
              :kit="kit"
              large
              class="w-[78%] max-w-[300px] shrink-0 snap-start"
            />
          </div>
          <div v-else class="grid grid-cols-[repeat(auto-fill,minmax(min(260px,100%),1fr))] gap-x-5 gap-y-7">
            <KitBrowseCard v-for="kit in picks" :key="kit.id" :kit="kit" large />
          </div>
        </section>

        <section
          v-if="friends.length"
          class="flex flex-col gap-2.5 pt-3"
          aria-labelledby="kits-following"
          data-kits-following
        >
          <div class="flex min-h-touch items-center justify-between gap-3">
            <h2 id="kits-following" class="font-display text-title">From people you follow</h2>
            <button
              v-if="data?.following_more"
              type="button"
              class="min-h-touch text-small font-semibold text-accent"
              @click="update({ following: '1' })"
            >
              See all
            </button>
          </div>
          <div v-if="isDock" class="flex flex-col">
            <KitBrowseCard v-for="kit in friends" :key="kit.id" :kit="kit" variant="row" />
          </div>
          <div v-else class="grid grid-cols-[repeat(auto-fill,minmax(min(260px,100%),1fr))] gap-5">
            <KitBrowseCard v-for="kit in friends" :key="kit.id" :kit="kit" variant="faces" />
          </div>
        </section>

        <section class="flex flex-col gap-2.5 pt-3" aria-labelledby="kits-all" data-kits-all>
          <div class="flex min-h-touch flex-wrap items-center justify-between gap-x-3 gap-y-2">
            <div class="flex min-w-0 items-center gap-1">
              <button
                v-if="following"
                type="button"
                aria-label="Back to all starter kits"
                class="-ml-2 flex size-9 shrink-0 items-center justify-center rounded-full hover:bg-tile"
                @click="update({ following: null })"
              >
                <AppIcon name="chevron-back" :size="18" />
              </button>
              <h2 id="kits-all" class="truncate font-display text-title">{{ heading }}</h2>
            </div>
            <div v-if="kits.length > 1" role="radiogroup" aria-label="Sort starter kits" :class="segment">
              <button
                v-for="option in SORTS"
                :key="option.key"
                type="button"
                role="radio"
                :aria-checked="sort === option.key"
                :class="segmentButton(sort === option.key)"
                :data-kits-sort="option.key"
                @click="update({ sort: option.key === 'new' ? 'new' : null })"
              >
                {{ option.label }}
              </button>
            </div>
          </div>
          <p v-if="scope === 'remote' && isDock" class="text-small text-mute">{{ subtitle }}</p>

          <div
            v-if="kits.length === 0"
            class="flex flex-col items-center gap-2 rounded-[20px] bg-tile px-6 py-8 text-center"
            data-kits-empty
          >
            <AppIcon name="people-outline" :size="24" class="text-mute" />
            <p class="text-pretty text-ink-soft">{{ empty }}</p>
            <button
              v-if="readOnly"
              type="button"
              class="min-h-touch text-[14px] font-semibold text-accent"
              @click="update({ lang: null })"
            >
              Show every language
            </button>
            <button
              v-else-if="data?.can_create && scope === 'local' && !topic && !q && !following"
              type="button"
              class="min-h-touch text-[14px] font-semibold text-accent"
              @click="creating = true"
            >
              Make the first one
            </button>
          </div>

          <div v-else-if="isDock" class="flex flex-col" data-kits-list>
            <KitBrowseCard v-for="kit in kits" :key="kit.id" :kit="kit" variant="row" />
          </div>
          <div
            v-else
            class="grid grid-cols-[repeat(auto-fill,minmax(min(260px,100%),1fr))] gap-x-5 gap-y-7"
            data-kits-list
          >
            <KitBrowseCard v-for="kit in kits" :key="kit.id" :kit="kit" />
          </div>

          <div ref="sentinel" class="h-px" />
          <p v-if="browse.isFetchingNextPage.value" class="py-6 text-center text-small text-mute" role="status">
            Loading more
          </p>
        </section>
      </template>
    </template>

    <StarterKitEditor v-if="creating" :max-items="data?.max_items" @close="creating = false" @saved="onCreated" />
  </div>
</template>
