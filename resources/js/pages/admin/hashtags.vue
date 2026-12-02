<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import IconButton from '@/components/IconButton.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import DiscoverCategories from '@/components/admin/DiscoverCategories.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useHashtags, useUpdateHashtag } from '@/composables/useAdminContent'
import { getErrorMessage } from '@/lib/http'
import type { AdminHashtag, HashtagFilter, HashtagFlags, HashtagSort } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, pluralize } from '@/utils/format'

const FILTERS: { key: HashtagFilter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'trending', label: 'Can trend' },
  { key: 'kept', label: 'Kept out of trending' },
  { key: 'sensitive', label: 'Sensitive' },
  { key: 'hidden', label: 'Hidden' },
]

const SORTS: { key: HashtagSort; label: string }[] = [
  { key: 'posts', label: 'Most posts' },
  { key: 'newest', label: 'Newest' },
  { key: 'name', label: 'A to Z' },
]

const TREND_SIZES = [40, 34, 30, 26, 24]

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()

const filter = computed<HashtagFilter>(() => {
  const value = route.query.filter
  return typeof value === 'string' && FILTERS.some((f) => f.key === value) ? (value as HashtagFilter) : 'all'
})
const sort = computed<HashtagSort>(() => {
  const value = route.query.sort
  return typeof value === 'string' && SORTS.some((s) => s.key === value) ? (value as HashtagSort) : 'posts'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const list = useHashtags(filter, sort, q, page)
const update = useUpdateHashtag()

const search = ref(q.value)
const notice = ref('')
const busy = ref<string[]>([])
const hiding = ref<AdminHashtag | null>(null)
const hideError = ref('')
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const rows = computed(() => list.data.value?.data ?? [])
const stats = computed(() => list.data.value?.stats ?? null)
const trending = computed(() => list.data.value?.trending ?? [])
const meta = computed(() => list.data.value?.meta ?? null)
const canAct = computed(() => can('hashtags'))

const tiles = computed(() => {
  const s = stats.value
  if (!s) {
    return []
  }
  return [
    { label: 'Tags', value: compactNumber(s.total), hint: `+${compactNumber(s.week)} this week`, filter: null },
    { label: 'Kept out of trending', value: compactNumber(s.kept), hint: 'Still searchable', filter: 'kept' as const },
    { label: 'Marked sensitive', value: compactNumber(s.sensitive), hint: 'Never trend', filter: 'sensitive' as const },
    {
      label: 'Hidden everywhere',
      value: compactNumber(s.hidden),
      hint: 'No trending, no search',
      filter: 'hidden' as const,
    },
  ]
})

function setQuery(patch: Record<string, string | null>) {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    if (typeof value === 'string' && value !== '') {
      query[key] = value
    }
  }
  router.replace({ query })
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function spark(values: number[]): string {
  const max = Math.max(...values)
  const min = Math.min(...values)
  const span = max - min || 1
  return values
    .map(
      (value, i) =>
        `${Math.round((i / (values.length - 1)) * 94) + 1},${(26 - ((value - min) / span) * 24).toFixed(1)}`,
    )
    .join(' ')
}

function weekTotal(tag: AdminHashtag): number {
  return tag.week.reduce((sum, value) => sum + value, 0)
}

function save(tag: AdminHashtag, flags: HashtagFlags, done: string) {
  if (busy.value.includes(tag.id)) {
    return
  }
  busy.value = [...busy.value, tag.id]
  update.mutate(
    { id: tag.id, flags },
    {
      onSuccess: () => {
        hiding.value = null
        showNotice(done)
      },
      onError: (error) => {
        const message = getErrorMessage(error, 'That change could not be saved.')
        if (hiding.value) {
          hideError.value = message
        } else {
          showNotice(message)
        }
      },
      onSettled: () => {
        busy.value = busy.value.filter((id) => id !== tag.id)
      },
    },
  )
}

function toggle(tag: AdminHashtag, key: 'can_trend' | 'can_search' | 'is_nsfw') {
  const next = !tag[key]
  const name = `#${tag.name}`
  const copy = {
    can_trend: next ? `${name} can trend again.` : `${name} is kept out of trending.`,
    can_search: next ? `${name} shows in search again.` : `${name} is hidden from search.`,
    is_nsfw: next ? `${name} is marked sensitive.` : `${name} is no longer marked sensitive.`,
  }[key]
  save(tag, { [key]: next }, copy)
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => setQuery({ q: value.trim() || null, page: null }), 300)
})

watch(q, (value) => {
  if (value !== search.value.trim()) {
    search.value = value
  }
})

function toCategories() {
  document.getElementById('discover-categories')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

const scrollToCategories = ref(route.query.categories === '1')
const categoriesReady = ref(false)

watch(
  () => scrollToCategories.value && categoriesReady.value && !list.isPending.value,
  async (go) => {
    if (!go) {
      return
    }
    scrollToCategories.value = false
    await nextTick()
    document.getElementById('discover-categories')?.scrollIntoView({ block: 'start' })
  },
)

onMounted(() => {
  if (!scrollToCategories.value) {
    return
  }
  const url = new URL(window.location.href)
  url.searchParams.delete('categories')
  window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-4">
      <div class="flex min-w-0 flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Hashtags</h1>
        <p class="text-body-lg text-ink-soft">Choose what can trend, what shows up in search and what is sensitive</p>
      </div>
      <button v-if="canAct" type="button" :class="secondaryButton" @click="toCategories">Discover categories</button>
    </div>

    <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!stats">
      <template v-if="stats">
        <section
          aria-labelledby="hashtags-trending"
          class="col-span-2 flex flex-col gap-1.5 rounded-[32px] bg-ink p-7 text-bg lg:row-span-2"
        >
          <h2 id="hashtags-trending" class="mb-2.5 text-small font-semibold opacity-75">Trending now</h2>
          <a
            v-for="(tag, index) in trending"
            :key="tag.id"
            :href="tag.url"
            target="_blank"
            rel="noopener"
            class="grid grid-cols-[28px_1fr_auto] items-baseline gap-3 border-t border-bg/15 py-2"
          >
            <span class="text-small opacity-60">{{ index + 1 }}</span>
            <span
              class="truncate font-display text-[22px] leading-[1.1] font-extrabold tracking-[-0.04em] sm:text-(length:--tag-size)"
              :style="{ '--tag-size': `${TREND_SIZES[index] ?? 24}px` }"
            >
              #{{ tag.name }}
            </span>
            <span class="text-small whitespace-nowrap opacity-75">{{ pluralize(tag.posts, 'post', 'posts') }}</span>
          </a>
          <p v-if="!trending.length" class="border-t border-bg/15 pt-3 text-body opacity-75">
            Nothing is trending right now.
          </p>
        </section>
        <component
          :is="tile.filter ? 'button' : 'section'"
          v-for="tile in tiles"
          :key="tile.label"
          v-bind="
            tile.filter ? { type: 'button', 'aria-pressed': filter === tile.filter } : { 'aria-label': tile.label }
          "
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile px-[22px] py-5 text-left"
          :class="tile.filter ? (filter === tile.filter ? 'ring-2 ring-ink' : 'hover:bg-screen') : ''"
          @click="
            tile.filter ? setQuery({ filter: filter === tile.filter ? null : tile.filter, page: null }) : undefined
          "
        >
          <span class="text-label text-mute">{{ tile.label }}</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ tile.value }}
          </span>
          <span class="text-body text-ink-soft">{{ tile.hint }}</span>
        </component>
      </template>
      <template v-else>
        <div class="col-span-2 h-[260px] rounded-[32px] bg-tile lg:row-span-2" />
        <div v-for="n in 4" :key="n" class="h-[116px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
      <label
        class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[300px]"
      >
        <AppIcon name="search-outline" :size="18" />
        <span class="sr-only">Search hashtags</span>
        <input
          v-model="search"
          type="text"
          autocomplete="off"
          spellcheck="false"
          placeholder="Find a hashtag"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <div role="group" aria-label="Filter hashtags" class="flex flex-1 flex-wrap gap-1.5">
        <button
          v-for="f in FILTERS"
          :key="f.key"
          type="button"
          :aria-pressed="filter === f.key"
          class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
          :class="filter === f.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="setQuery({ filter: f.key === 'all' ? null : f.key, page: null })"
        >
          {{ f.label }}
        </button>
      </div>
      <label class="sr-only" for="hashtags-sort">Sort hashtags</label>
      <select
        id="hashtags-sort"
        :value="sort"
        class="h-10 rounded-full border border-edge bg-surface pr-8 pl-3.5 text-small font-semibold"
        @change="
          setQuery({
            sort:
              ($event.target as HTMLSelectElement).value === 'posts'
                ? null
                : ($event.target as HTMLSelectElement).value,
            page: null,
          })
        "
      >
        <option v-for="s in SORTS" :key="s.key" :value="s.key">{{ s.label }}</option>
      </select>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Hashtags could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>

    <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
      <table class="w-full min-w-[860px] border-collapse text-[14px]">
        <thead>
          <tr class="text-left text-caption font-semibold text-mute">
            <th class="border-b border-line px-2 py-3">Hashtag</th>
            <th class="border-b border-line px-2 py-3 text-right">Posts</th>
            <th class="border-b border-line px-2 py-3">Last 7 days</th>
            <th class="border-b border-line px-2 py-3 text-center">Can trend</th>
            <th class="border-b border-line px-2 py-3 text-center">In search</th>
            <th class="border-b border-line px-2 py-3 text-center">Sensitive</th>
            <th class="w-10 border-b border-line px-1 py-3"><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody v-if="!list.isPending.value">
          <tr v-for="tag in rows" :key="tag.id">
            <td class="border-b border-line px-2 py-2.5">
              <span class="flex flex-col leading-tight">
                <a :href="tag.url" target="_blank" rel="noopener" class="font-semibold">#{{ tag.name }}</a>
                <span v-if="tag.is_banned" class="text-caption text-mute">Hidden everywhere</span>
              </span>
            </td>
            <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ compactNumber(tag.posts) }}</td>
            <td class="border-b border-line px-2 py-2.5">
              <span class="flex items-center gap-2.5">
                <svg viewBox="0 0 96 28" width="96" height="28" aria-hidden="true" class="shrink-0 text-ink">
                  <polyline
                    :points="spark(tag.week)"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linejoin="round"
                    stroke-linecap="round"
                  />
                </svg>
                <span class="whitespace-nowrap text-mute">{{ pluralize(weekTotal(tag), 'post', 'posts') }}</span>
              </span>
            </td>
            <td class="border-b border-line px-2 py-2.5 text-center">
              <AdminSwitch
                :checked="tag.can_trend && !tag.is_nsfw && !tag.is_banned"
                :label="`Can trend for #${tag.name}`"
                :disabled="!canAct || tag.is_banned || tag.is_nsfw || busy.includes(tag.id)"
                @toggle="toggle(tag, 'can_trend')"
              />
            </td>
            <td class="border-b border-line px-2 py-2.5 text-center">
              <AdminSwitch
                :checked="tag.can_search && !tag.is_banned"
                :label="`In search for #${tag.name}`"
                :disabled="!canAct || tag.is_banned || busy.includes(tag.id)"
                @toggle="toggle(tag, 'can_search')"
              />
            </td>
            <td class="border-b border-line px-2 py-2.5 text-center">
              <AdminSwitch
                :checked="tag.is_nsfw"
                :label="`Sensitive for #${tag.name}`"
                :disabled="!canAct || busy.includes(tag.id)"
                @toggle="toggle(tag, 'is_nsfw')"
              />
            </td>
            <td class="border-b border-line px-1 py-1 text-right">
              <DropdownMenu label="Hashtag actions" :width="240" :title="`#${tag.name}`">
                <template #trigger="{ toggle: open, expanded }">
                  <IconButton
                    icon="ellipsis-horizontal"
                    :label="`More actions for #${tag.name}`"
                    :size="20"
                    aria-haspopup="menu"
                    :aria-expanded="expanded"
                    @click="open"
                  />
                </template>
                <DropdownItem v-if="can('posts')" :to="{ name: 'adminPosts', query: { q: `#${tag.name}` } }">
                  See posts
                </DropdownItem>
                <DropdownItem :href="tag.url">Open hashtag page</DropdownItem>
                <template v-if="canAct">
                  <DropdownItem
                    v-if="tag.is_banned"
                    divided
                    @select="save(tag, { is_banned: false }, `#${tag.name} is visible again.`)"
                  >
                    Show everywhere again
                  </DropdownItem>
                  <DropdownItem v-else tone="danger" divided @select="((hideError = ''), (hiding = tag))">
                    Hide everywhere
                  </DropdownItem>
                </template>
              </DropdownMenu>
            </td>
          </tr>
        </tbody>
      </table>
      <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
        <div v-for="n in 8" :key="n" class="h-[52px] rounded-[16px] bg-tile" />
      </div>
      <div v-else-if="!rows.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
        <span class="font-display text-title">No hashtags</span>
        <span class="text-body text-mute">Nothing matches this search or filter.</span>
      </div>
    </div>

    <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
      <span class="flex-1 text-small text-mute">Page {{ formatCount(page) }}</span>
      <button
        type="button"
        :class="secondaryButton"
        :disabled="page <= 1"
        @click="setQuery({ page: page > 2 ? String(page - 1) : null })"
      >
        Previous
      </button>
      <button
        type="button"
        :class="secondaryButton"
        :disabled="!meta?.has_more"
        @click="setQuery({ page: String(page + 1) })"
      >
        Next
      </button>
    </div>

    <DiscoverCategories
      v-if="canAct"
      class="mt-4 border-t border-line pt-8"
      @notice="showNotice"
      @ready="categoriesReady = true"
    />

    <ConfirmModal
      v-if="hiding"
      :title="`Hide #${hiding.name} everywhere`"
      body="It stops trending and showing in search, and its hashtag page shows nothing. Posts that use it are not changed."
      confirm-label="Hide"
      pending-label="Hiding"
      tone="danger"
      :pending="update.isPending.value"
      :error="hideError"
      @confirm="save(hiding, { is_banned: true }, `#${hiding.name} is hidden everywhere.`)"
      @close="hiding = null"
    />
  </div>
</template>
