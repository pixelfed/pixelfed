<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import SortHeader from '@/components/admin/SortHeader.vue'
import UserSortMenu from '@/components/admin/UserSortMenu.vue'
import { useRemoteAccounts } from '@/composables/useAdminTools'
import { getErrorMessage } from '@/lib/http'
import type { RemoteAccountFilter, RemoteAccountRow, UserSort, UserSortColumn } from '@/types/admin'
import { compactNumber, nextUserSort, parseUserSort, userSortDirection } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'

interface Flag {
  kind: 'sensitive' | 'hidden' | 'filtered' | 'reports'
  label: string
}
const { t } = useI18n()
const FILTERS = computed<{ key: RemoteAccountFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'new', label: t('webui.admin.remote_accounts.new_this_week') },
  { key: 'reported', label: t('webui.admin.remote_accounts.reported') },
  { key: 'rules', label: t('webui.admin.remote_accounts.with_profile_rules') },
  { key: 'filtered', label: t('webui.admin.remote_accounts.filtered_from_feeds') },
])

const route = useRoute()
const router = useRouter()

const filter = computed<RemoteAccountFilter>(() => {
  const value = route.query.filter
  return typeof value === 'string' && FILTERS.value.some((f) => f.key === value)
    ? (value as RemoteAccountFilter)
    : 'all'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))
const sort = computed(() => parseUserSort(route.query.sort))

const list = useRemoteAccounts(filter, q, page, sort)
const search = ref(q.value)
let searchTimer: ReturnType<typeof setTimeout> | undefined

const rows = computed(() => list.data.value?.data ?? [])
const stats = computed(() => list.data.value?.stats ?? null)
const meta = computed(() => list.data.value?.meta ?? null)

const tiles = computed(() => {
  const s = stats.value
  if (!s) {
    return []
  }
  return [
    {
      label: t('webui.admin.remote_accounts.tile_total'),
      value: compactNumber(s.total),
      filter: 'all' as const,
      dark: true,
    },
    {
      label: t('webui.admin.remote_accounts.new_this_week'),
      value: compactNumber(s.new),
      filter: 'new' as const,
      dark: false,
    },
    {
      label: t('webui.admin.remote_accounts.tile_reported'),
      value: compactNumber(s.reported),
      filter: 'reported' as const,
      dark: false,
    },
    {
      label: t('webui.admin.remote_accounts.with_profile_rules'),
      value: compactNumber(s.rules),
      filter: 'rules' as const,
      dark: false,
    },
    {
      label: t('webui.admin.remote_accounts.filtered_from_feeds'),
      value: compactNumber(s.filtered),
      filter: 'filtered' as const,
      dark: false,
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

function pickFilter(key: RemoteAccountFilter) {
  setQuery({ filter: key === 'all' ? null : key, page: null })
}

function pickSort(value: UserSort) {
  setQuery({ sort: value === 'newest' ? null : value, page: null })
}

function sortBy(column: UserSortColumn) {
  pickSort(nextUserSort(sort.value, column))
}

function flags(row: RemoteAccountRow): Flag[] {
  const out: Flag[] = []
  if (row.sensitive_profile) {
    out.push({ kind: 'sensitive', label: t('webui.admin.remote_accounts.sensitive_profile') })
  } else if (row.rule?.sensitive) {
    out.push({ kind: 'sensitive', label: t('webui.common.sensitive') })
  }
  if (row.rule?.unlisted) {
    out.push({ kind: 'hidden', label: t('webui.admin.remote_accounts.hidden_from_feeds') })
  }
  if (row.feed_hidden) {
    out.push({ kind: 'filtered', label: t('webui.admin.remote_accounts.filtered') })
  }
  if (row.open_reports) {
    out.push({
      kind: 'reports',
      label: t('webui.admin.remote_accounts.report_count', { count: formatCount(row.open_reports) }, row.open_reports),
    })
  }
  return out
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => setQuery({ q: value.trim() || null, page: null }), 400)
})

watch(q, (value) => {
  if (value !== search.value.trim()) {
    search.value = value
  }
})

onBeforeUnmount(() => clearTimeout(searchTimer))
</script>

<template>
  <div class="flex flex-col gap-6">
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fit,minmax(180px,1fr))]" :aria-busy="!stats">
      <template v-if="stats">
        <button
          v-for="tile in tiles"
          :key="tile.label"
          type="button"
          class="flex flex-col gap-1.5 rounded-[28px] px-[22px] py-5 text-left"
          :class="tile.dark ? 'bg-ink text-bg' : 'bg-tile hover:bg-screen'"
          @click="pickFilter(tile.filter)"
        >
          <span class="text-small font-semibold opacity-75">{{ tile.label }}</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ tile.value }}
          </span>
        </button>
      </template>
      <template v-else>
        <div v-for="n in 5" :key="n" class="h-[92px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
      <label
        class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[360px]"
      >
        <AppIcon name="search-outline" :size="18" />
        <span class="sr-only">{{ t('webui.admin.remote_accounts.search_label') }}</span>
        <input
          v-model="search"
          type="text"
          autocomplete="off"
          spellcheck="false"
          :placeholder="t('webui.admin.remote_accounts.search_placeholder')"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <div
        role="group"
        :aria-label="t('webui.admin.remote_accounts.filter_label')"
        class="flex flex-1 flex-wrap gap-1.5"
      >
        <button
          v-for="f in FILTERS"
          :key="f.key"
          type="button"
          :aria-pressed="filter === f.key"
          class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
          :class="filter === f.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="pickFilter(f.key)"
        >
          {{ f.label }}
        </button>
      </div>
      <UserSortMenu :model-value="sort" @update:model-value="pickSort" />
    </div>

    <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.remote_accounts.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
      <table class="w-full min-w-[860px] border-collapse text-body">
        <thead>
          <tr class="text-left text-caption font-semibold text-mute">
            <th class="border-b border-line px-2 py-3">{{ t('webui.common.account') }}</th>
            <th class="border-b border-line px-2 py-3">{{ t('webui.common.server') }}</th>
            <SortHeader
              :label="t('webui.admin.remote_accounts.posts_here')"
              align="right"
              :direction="userSortDirection(sort, 'posts')"
              @sort="sortBy('posts')"
            />
            <SortHeader
              :label="t('webui.common.followers')"
              align="right"
              :direction="userSortDirection(sort, 'followers')"
              @sort="sortBy('followers')"
            />
            <SortHeader
              :label="t('webui.admin.remote_accounts.first_seen')"
              :direction="userSortDirection(sort, 'joined')"
              @sort="sortBy('joined')"
            />
            <th class="border-b border-line px-2 py-3">{{ t('webui.admin.remote_accounts.moderation') }}</th>
          </tr>
        </thead>
        <tbody v-if="!list.isPending.value">
          <tr v-for="row in rows" :key="row.id">
            <td class="border-b border-line px-2 py-2.5">
              <RouterLink :to="{ name: 'adminRemoteAccount', params: { id: row.id } }" class="flex items-center gap-3">
                <Avatar :src="row.avatar" :name="row.acct" :size="36" />
                <span class="flex min-w-0 flex-col leading-tight">
                  <span class="max-w-[260px] truncate font-semibold">
                    <EmojiText v-if="row.display_name" :text="row.display_name" :emojis="row.emojis" />
                    <template v-else>{{ row.acct }}</template>
                  </span>
                  <span class="max-w-[260px] truncate text-small text-mute">@{{ row.acct }}</span>
                </span>
              </RouterLink>
            </td>
            <td class="border-b border-line px-2 py-2.5 text-ink-soft">
              <RouterLink
                :to="{ name: 'adminServer', params: { domain: row.domain } }"
                class="hover:underline"
                :aria-label="t('webui.admin.remote_accounts.server_label', { domain: row.domain })"
              >
                {{ row.domain }}
              </RouterLink>
            </td>
            <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ compactNumber(row.posts) }}</td>
            <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ compactNumber(row.followers) }}</td>
            <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
              {{ timeAgo(row.first_seen_at) }}
            </td>
            <td class="border-b border-line px-2 py-2.5">
              <span v-if="flags(row).length" class="flex flex-wrap gap-1">
                <span
                  v-for="flag in flags(row)"
                  :key="flag.kind"
                  class="rounded-full bg-tile px-2 text-caption leading-6 font-semibold whitespace-nowrap"
                  :class="flag.kind === 'reports' ? 'text-like' : 'text-ink-soft'"
                >
                  {{ flag.label }}
                </span>
              </span>
              <span v-else class="text-mute">{{ t('webui.common.none') }}</span>
            </td>
          </tr>
        </tbody>
      </table>
      <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
        <div v-for="n in 8" :key="n" class="h-[58px] rounded-[16px] bg-tile" />
      </div>
      <div v-else-if="!rows.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
        <span class="font-display text-title">{{ t('webui.admin.remote_accounts.empty_title') }}</span>
        <span class="text-body text-mute">
          {{ q ? t('webui.admin.remote_accounts.empty_search') : t('webui.admin.remote_accounts.empty_filter') }}
        </span>
      </div>
    </div>

    <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
      <span class="flex-1 text-small text-mute">
        {{ t('webui.admin.remote_accounts.page', { page: formatCount(page) }) }}
      </span>
      <button
        type="button"
        :class="secondaryButton"
        :disabled="page <= 1"
        @click="setQuery({ page: page > 2 ? String(page - 1) : null })"
      >
        {{ t('webui.common.previous') }}
      </button>
      <button
        type="button"
        :class="secondaryButton"
        :disabled="!meta?.has_more"
        @click="setQuery({ page: String(page + 1) })"
      >
        {{ t('webui.common.next') }}
      </button>
    </div>
  </div>
</template>
