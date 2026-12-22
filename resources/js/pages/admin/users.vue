<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { usersExportUrl } from '@/api/admin'
import EmailChecksModal from '@/components/admin/EmailChecksModal.vue'
import FeedFiltersModal from '@/components/admin/FeedFiltersModal.vue'
import RemoteAccounts from '@/components/admin/RemoteAccounts.vue'
import SortHeader from '@/components/admin/SortHeader.vue'
import UserFilterPicker from '@/components/admin/UserFilterPicker.vue'
import UserSortMenu from '@/components/admin/UserSortMenu.vue'
import { useAdminCounts, useAdminSession } from '@/composables/useAdmin'
import { useAdminUsers, useBulkUsers, useUserAction } from '@/composables/useAdminPeople'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminUserRow, UserAction, UserBulkAction, UserFilter, UserSort, UserSortColumn } from '@/types/admin'
import {
  compactNumber,
  nextUserSort,
  parseUserSort,
  USER_STATUS,
  userActionCopy,
  userSortDirection,
} from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const FILTERS = computed<{ key: UserFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'new', label: t('webui.admin.users.filter_new') },
  { key: 'staff', label: t('webui.admin.users.filter_staff') },
  { key: 'limited', label: t('webui.admin.users.filter_limited') },
  { key: 'suspended', label: t('webui.admin.users.filter_suspended') },
  { key: 'unverified', label: t('webui.admin.users.filter_unverified') },
])

const BULK_BUTTONS = computed<{ key: UserBulkAction; label: string; danger?: boolean }[]>(() => [
  { key: 'verify_email', label: t('webui.admin.users.bulk_verify') },
  { key: 'limit', label: t('webui.admin.users.bulk_limit') },
  { key: 'suspend', label: t('webui.admin.users.bulk_suspend') },
])

const DELETE_BUTTONS = computed<{ key: UserBulkAction; label: string; danger?: boolean }[]>(() => [
  { key: 'delete', label: t('webui.common.delete'), danger: true },
  { key: 'block_delete', label: t('webui.admin.users.bulk_block_delete'), danger: true },
])

const CONFIRMED_BULK: UserBulkAction[] = ['suspend', 'limit', 'delete', 'block_delete']

const BULK_CHUNK = 100

const PER_PAGE_OPTIONS = [25, 50, 100] as const

const PER_PAGE_KEY = 'pf:admin:users:per-page'

const SCOPES = computed<{ key: 'local' | 'remote'; label: string }[]>(() => [
  { key: 'local', label: t('webui.admin.users.scope_local') },
  { key: 'remote', label: t('webui.admin.users.scope_remote') },
])

const route = useRoute()
const router = useRouter()
const counts = useAdminCounts()
const scope = computed<'local' | 'remote'>({
  get: () => (route.query.scope === 'remote' ? 'remote' : 'local'),
  set: (value) => {
    selected.value = []
    router.replace({ query: value === 'remote' ? { scope: 'remote' } : {} })
  },
})
const emailChecksOpen = ref(route.query.email_checks === '1')
const feedFiltersOpen = ref(route.query.hidden === '1')

function closeEmailChecks() {
  emailChecksOpen.value = false
  clearOpenFlags()
}

function closeFeedFilters() {
  feedFiltersOpen.value = false
  clearOpenFlags()
}

function clearOpenFlags() {
  const url = new URL(window.location.href)
  if (url.searchParams.has('email_checks') || url.searchParams.has('hidden')) {
    url.searchParams.delete('email_checks')
    url.searchParams.delete('hidden')
    window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
  }
}

const { session, can } = useAdminSession()

const filter = computed<UserFilter>(() => {
  const value = route.query.filter
  return typeof value === 'string' && FILTERS.value.some((f) => f.key === value) ? (value as UserFilter) : 'all'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))
const savedPerPage = ref(readPerPage())
const perPage = computed(() => {
  const value = Number(route.query.per_page)
  return isPerPage(value) ? value : savedPerPage.value
})
const sort = computed(() => parseUserSort(route.query.sort))
const network = computed(() =>
  typeof route.query.network === 'string' && /^\d{1,10}$/.test(route.query.network) ? route.query.network : '',
)
const country = computed(() =>
  typeof route.query.country === 'string' && /^[a-z]{2}$/i.test(route.query.country)
    ? route.query.country.toUpperCase()
    : '',
)

const list = useAdminUsers(
  () => ({
    filter: filter.value,
    q: q.value,
    page: page.value,
    perPage: perPage.value,
    network: network.value,
    country: country.value,
    sort: sort.value,
  }),
  () => scope.value === 'local',
)
const picking = ref<'network' | 'country' | null>(null)
const bulk = useBulkUsers()
const act = useUserAction()

const search = ref(q.value)
const selected = ref<string[]>([])
const notice = ref('')
const confirming = ref<{ user: AdminUserRow; action: UserAction } | { bulk: UserBulkAction } | null>(null)
const confirmError = ref('')
const bulkRunning = ref(false)
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const rows = computed(() => list.data.value?.data ?? [])
const meta = computed(() => list.data.value?.meta ?? null)
const stats = computed(() => list.data.value?.stats ?? null)
const canAct = computed(() => can('users.act'))
const bulkButtons = computed(() =>
  list.data.value?.can?.delete ? [...BULK_BUTTONS.value, ...DELETE_BUTTONS.value] : BULK_BUTTONS.value,
)
const chips = computed<Record<'network' | 'country', string>>(() => {
  const filters = list.data.value?.filters
  const label = filters?.network?.asn === Number(network.value) ? filters.network.label : null
  const name = filters?.country?.code === country.value ? filters.country.name : null
  return {
    network: network.value ? (label ? `AS${network.value} ${label}` : `AS${network.value}`) : '',
    country: country.value ? (name ? `${name} (${country.value})` : country.value) : '',
  }
})
const domain = appConfig.domain

const tiles = computed(() => {
  const s = stats.value
  if (!s) {
    return []
  }
  const out: { label: string; value: string; dark?: boolean; filter?: UserFilter; to?: string }[] = [
    { label: t('webui.admin.users.tile_new'), value: compactNumber(s.new_today), dark: true, filter: 'new' },
    { label: t('webui.admin.users.tile_active'), value: compactNumber(s.active_month) },
  ]
  if (s.waiting !== undefined) {
    out.push({
      label: t('webui.common.waiting_for_approval'),
      value: compactNumber(s.waiting),
      to: can('onboarding') ? '/i/admin/onboarding' : undefined,
    })
  }
  out.push({ label: t('webui.admin.users.filter_limited'), value: compactNumber(s.limited), filter: 'limited' })
  out.push({ label: t('webui.admin.users.filter_suspended'), value: compactNumber(s.suspended), filter: 'suspended' })
  return out
})

const footer = computed(() => {
  const m = meta.value
  if (!m || !m.total) {
    return ''
  }
  const start = (m.page - 1) * m.per_page + 1
  const end = Math.min(m.total, start + rows.value.length - 1)
  return t('webui.admin.users.footer', {
    start: formatCount(start),
    end: formatCount(end),
    total: formatCount(m.total),
  })
})

const selectable = computed(() => rows.value.filter((row) => !row.is_admin))
const selectedOnPage = computed(() => selectable.value.filter((row) => selected.value.includes(row.id)))
const allChecked = computed(
  () => selectable.value.length > 0 && selectedOnPage.value.length === selectable.value.length,
)
const someChecked = computed(() => selectedOnPage.value.length > 0 && !allChecked.value)

const confirmCopy = computed(() => {
  const target = confirming.value
  if (!target) {
    return null
  }
  if ('bulk' in target) {
    const count = formatCount(selected.value.length)
    const size = selected.value.length
    switch (target.bulk) {
      case 'suspend':
        return {
          title: t('webui.admin.users.suspend_title', { count }, size),
          body: t('webui.admin.users.suspend_body'),
          confirm: t('webui.admin.users.bulk_suspend'),
          danger: false,
        }
      case 'delete':
        return {
          title: t('webui.admin.users.delete_title', { count }, size),
          body: t('webui.admin.users.delete_body'),
          confirm: t('webui.admin.users.delete_title', { count }, size),
          danger: true,
        }
      case 'block_delete':
        return {
          title: t('webui.admin.users.block_delete_title', { count }, size),
          body: t('webui.admin.users.block_delete_body'),
          confirm: t('webui.admin.users.block_delete_title', { count }, size),
          danger: true,
        }
      default:
        return {
          title: t('webui.admin.users.limit_title', { count }, size),
          body: t('webui.admin.users.limit_body'),
          confirm: t('webui.admin.users.bulk_limit'),
          danger: false,
        }
    }
  }
  const copy = userActionCopy(target.action, target.user.username)
  return {
    title: copy.confirm ?? copy.label,
    body: copy.body ?? '',
    confirm: copy.confirm ?? copy.label,
    danger: false,
  }
})

function isPerPage(value: number): value is (typeof PER_PAGE_OPTIONS)[number] {
  return (PER_PAGE_OPTIONS as readonly number[]).includes(value)
}

function readPerPage(): number {
  try {
    const value = Number(localStorage.getItem(PER_PAGE_KEY))
    return isPerPage(value) ? value : PER_PAGE_OPTIONS[0]
  } catch {
    return PER_PAGE_OPTIONS[0]
  }
}

function pickPerPage(value: number) {
  if (value === perPage.value) {
    return
  }
  const next = Math.floor(((page.value - 1) * perPage.value) / value) + 1
  savedPerPage.value = value
  try {
    if (value === PER_PAGE_OPTIONS[0]) {
      localStorage.removeItem(PER_PAGE_KEY)
    } else {
      localStorage.setItem(PER_PAGE_KEY, String(value))
    }
  } catch {}
  update({ per_page: value === PER_PAGE_OPTIONS[0] ? null : String(value), page: next > 1 ? String(next) : null })
}

function update(patch: Record<string, string | null>) {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    if (typeof value === 'string' && value !== '') {
      query[key] = value
    }
  }
  router.replace({ query })
}

function pickFilter(key: UserFilter) {
  selected.value = []
  update({ filter: key === 'all' ? null : key, page: null })
}

function pickSort(value: UserSort) {
  update({ sort: value === 'newest' ? null : value, page: null })
}

function sortBy(column: UserSortColumn) {
  pickSort(nextUserSort(sort.value, column))
}

function setNetworkFilter(key: 'network' | 'country', value: string | null) {
  selected.value = []
  picking.value = null
  update({ [key]: value, page: null })
}

function goPage(next: number) {
  update({ page: next > 1 ? String(next) : null })
  window.scrollTo({ top: 0 })
}

function toggle(row: AdminUserRow) {
  selected.value = selected.value.includes(row.id)
    ? selected.value.filter((id) => id !== row.id)
    : [...selected.value, row.id]
}

function toggleAll() {
  const ids = selectable.value.map((row) => row.id)
  selected.value = allChecked.value
    ? selected.value.filter((id) => !ids.includes(id))
    : [...new Set([...selected.value, ...ids])]
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function runBulk(action: UserBulkAction) {
  if (CONFIRMED_BULK.includes(action)) {
    confirmError.value = ''
    confirming.value = { bulk: action }
    return
  }
  void performBulk(action)
}

function bulkSummary(action: UserBulkAction, done: number, skipped: number, unblocked: number): string {
  const deleting = action === 'delete' || action === 'block_delete'
  const parts = [
    deleting
      ? t('webui.admin.users.summary_deleting', { count: formatCount(done) }, done)
      : t('webui.admin.users.summary_updated', { count: formatCount(done) }, done),
  ]
  if (unblocked) {
    parts.push(t('webui.admin.users.summary_unblocked', { count: formatCount(unblocked) }, unblocked))
  }
  if (skipped) {
    parts.push(t('webui.admin.users.summary_skipped', { count: formatCount(skipped) }, skipped))
  }
  return parts.join(' ')
}

async function performBulk(action: UserBulkAction) {
  if (bulkRunning.value) {
    return
  }
  const ids = [...selected.value]
  const processed = new Set<string>()
  let done = 0
  let skipped = 0
  let unblocked = 0
  bulkRunning.value = true
  try {
    for (let start = 0; start < ids.length; start += BULK_CHUNK) {
      const chunk = ids.slice(start, start + BULK_CHUNK)
      const result = await bulk.mutateAsync({ ids: chunk, action })
      chunk.forEach((id) => processed.add(id))
      done += result.done
      skipped += result.skipped.length
      unblocked += result.unblocked ?? 0
    }
    confirming.value = null
    selected.value = []
    showNotice(bulkSummary(action, done, skipped, unblocked))
  } catch (error) {
    selected.value = selected.value.filter((id) => !processed.has(id))
    const message = getErrorMessage(error, t('webui.admin.users.action_failed'))
    const full = processed.size ? `${bulkSummary(action, done, skipped, unblocked)} ${message}` : message
    if (confirming.value) {
      confirmError.value = full
    } else {
      showNotice(full)
    }
  } finally {
    bulkRunning.value = false
  }
}

function rowAction(row: AdminUserRow, action: UserAction) {
  if (action === 'suspend' || action === 'limit') {
    confirmError.value = ''
    confirming.value = { user: row, action }
    return
  }
  performRow(row, action)
}

function performRow(row: AdminUserRow, action: UserAction) {
  act.mutate(
    { id: row.id, action },
    {
      onSuccess: () => {
        confirming.value = null
        showNotice(`${userActionCopy(action, row.username).done}.`)
      },
      onError: (error) => {
        const message = getErrorMessage(error, t('webui.admin.users.action_failed'))
        if (confirming.value) {
          confirmError.value = message
        } else {
          showNotice(message)
        }
      },
    },
  )
}

function confirmRun() {
  const target = confirming.value
  if (!target) {
    return
  }
  if ('bulk' in target) {
    performBulk(target.bulk)
  } else {
    performRow(target.user, target.action)
  }
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    selected.value = []
    update({ q: value.trim() || null, page: null })
  }, 300)
})

watch(q, (value) => {
  if (value !== search.value.trim()) {
    search.value = value
  }
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.users.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">
          {{
            scope === 'remote'
              ? t('webui.admin.users.subtitle_remote')
              : stats
                ? t('webui.admin.users.subtitle_local', { count: formatCount(stats.total), domain }, stats.total)
                : t('webui.admin.users.subtitle_fallback')
          }}
        </p>
      </div>
      <template v-if="can('users.act')">
        <button
          v-if="scope === 'local'"
          type="button"
          :class="secondaryButton"
          class="gap-2"
          @click="emailChecksOpen = true"
        >
          {{ t('webui.admin.users.email_checks') }}
          <span
            v-if="counts.data.value?.email"
            class="rounded-full bg-accent px-2 text-caption leading-5 text-on-accent tabular-nums"
          >
            {{ formatCount(counts.data.value.email) }}
          </span>
        </button>
        <button type="button" :class="secondaryButton" @click="feedFiltersOpen = true">
          {{ t('webui.admin.users.feed_filters') }}
        </button>
      </template>
      <a
        v-if="session?.is_admin && scope === 'local'"
        :href="usersExportUrl({ filter, q, network, country })"
        :class="secondaryButton"
        download
      >
        {{ t('webui.admin.users.export') }}
      </a>
    </div>

    <SegmentedTabs v-model="scope" :options="SCOPES" :label="t('webui.admin.users.scope_label')" />

    <RemoteAccounts v-if="scope === 'remote'" />

    <template v-else>
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-[repeat(auto-fit,minmax(180px,1fr))]" :aria-busy="!stats">
        <template v-if="stats">
          <component
            :is="tile.filter ? 'button' : tile.to ? RouterLink : 'div'"
            v-for="tile in tiles"
            :key="tile.label"
            v-bind="tile.filter ? { type: 'button' } : tile.to ? { to: tile.to } : {}"
            class="flex flex-col gap-1.5 rounded-[28px] px-[22px] py-5 text-left"
            :class="[
              tile.dark ? 'bg-ink text-bg' : 'bg-tile',
              tile.filter || tile.to ? (tile.dark ? '' : 'hover:bg-screen') : '',
            ]"
            @click="tile.filter ? pickFilter(tile.filter) : undefined"
          >
            <span class="text-small font-semibold opacity-75">{{ tile.label }}</span>
            <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
              {{ tile.value }}
            </span>
          </component>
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
          <span class="sr-only">{{ t('webui.admin.users.search_label') }}</span>
          <input
            v-model="search"
            type="text"
            autocomplete="off"
            spellcheck="false"
            :placeholder="t('webui.admin.users.search_placeholder')"
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
          />
        </label>
        <div role="group" :aria-label="t('webui.admin.users.filter_label')" class="flex flex-1 flex-wrap gap-1.5">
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
      <div
        role="group"
        :aria-label="t('webui.admin.users.network_label')"
        class="-mt-3 flex flex-wrap items-center gap-1.5"
      >
        <span class="mr-1 text-small text-mute">{{ t('webui.admin.users.signed_up_from') }}</span>
        <template v-for="kind in ['network', 'country'] as const" :key="kind">
          <span
            v-if="chips[kind]"
            class="inline-flex h-9 max-w-[360px] items-center gap-1 rounded-full bg-ink pr-1 pl-3.5 text-small font-semibold text-bg"
          >
            <button type="button" class="min-w-0 truncate" @click="picking = kind">
              {{ chips[kind] }}
            </button>
            <button
              type="button"
              class="flex size-7 shrink-0 items-center justify-center rounded-full hover:bg-bg/15"
              :aria-label="
                kind === 'network' ? t('webui.admin.users.remove_network') : t('webui.admin.users.remove_country')
              "
              @click="setNetworkFilter(kind, null)"
            >
              <AppIcon name="close-outline" :size="16" />
            </button>
          </span>
          <button
            v-else
            type="button"
            class="inline-flex h-9 items-center gap-1.5 rounded-full border border-dashed border-edge px-3.5 text-small font-semibold text-ink-soft hover:bg-tile"
            @click="picking = kind"
          >
            <AppIcon name="add-outline" :size="16" />
            {{ kind === 'network' ? t('webui.admin.users.add_network') : t('webui.common.country') }}
          </button>
        </template>
        <RouterLink
          v-if="network"
          :to="{ name: 'adminNetwork', params: { asn: network } }"
          class="inline-flex h-9 items-center px-2 text-small font-semibold text-accent"
        >
          {{ t('webui.admin.users.network_page') }}
        </RouterLink>
      </div>

      <p
        v-if="notice"
        role="status"
        class="inline-flex h-10 items-center self-start rounded-full bg-tile px-4 text-body font-semibold"
      >
        {{ notice }}
      </p>

      <div
        v-if="selected.length && canAct"
        role="region"
        :aria-label="t('webui.admin.users.bulk_actions')"
        class="flex flex-wrap items-center gap-2 rounded-[28px] bg-ink py-2 pr-2 pl-[22px] text-bg sm:rounded-full"
      >
        <span class="flex-1 font-semibold">
          {{ t('webui.admin.users.selected_count', { count: formatCount(selected.length) }) }}
        </span>
        <button
          v-for="action in bulkButtons"
          :key="action.key"
          type="button"
          class="h-10 rounded-full px-[18px] text-body font-semibold disabled:opacity-40"
          :class="action.danger ? 'bg-like text-white' : 'bg-white/15'"
          :disabled="bulkRunning"
          @click="runBulk(action.key)"
        >
          {{ action.label }}
        </button>
        <button type="button" class="h-10 px-4 text-body font-semibold text-accent" @click="selected = []">
          {{ t('webui.common.clear') }}
        </button>
      </div>

      <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
        <p class="text-body-lg font-semibold">{{ t('webui.admin.users.load_failed') }}</p>
        <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
        <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
      </div>

      <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
        <table class="w-full min-w-[920px] border-collapse text-body">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="w-9 border-b border-line px-2 py-3">
                <button
                  v-if="canAct"
                  type="button"
                  role="checkbox"
                  :aria-checked="allChecked ? 'true' : someChecked ? 'mixed' : 'false'"
                  :aria-label="t('webui.admin.users.select_all')"
                  class="flex size-[22px] items-center justify-center rounded-[7px]"
                  :class="allChecked || someChecked ? 'bg-ink text-bg' : 'border-[1.5px] border-faint'"
                  @click="toggleAll"
                >
                  <AppIcon v-if="allChecked" name="checkmark-outline" :size="14" />
                  <span v-else-if="someChecked" class="block h-0.5 w-2.5 rounded bg-bg" />
                </button>
              </th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.common.account') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.users.column_role') }}</th>
              <SortHeader
                :label="t('webui.common.posts')"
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
                :label="t('webui.common.joined')"
                :direction="userSortDirection(sort, 'joined')"
                @sort="sortBy('joined')"
              />
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.users.signed_up_from') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.users.column_status') }}</th>
              <th class="border-b border-line px-2 py-3">
                <span class="sr-only">{{ t('webui.admin.users.column_actions') }}</span>
              </th>
            </tr>
          </thead>
          <tbody v-if="!list.isPending.value">
            <tr v-for="row in rows" :key="row.id" :class="selected.includes(row.id) ? 'bg-tile' : ''">
              <td class="border-b border-line px-2 py-2.5">
                <button
                  v-if="canAct && !row.is_admin"
                  type="button"
                  role="checkbox"
                  :aria-checked="selected.includes(row.id)"
                  :aria-label="t('webui.admin.users.select_user', { name: row.username })"
                  class="flex size-[22px] items-center justify-center rounded-[7px]"
                  :class="selected.includes(row.id) ? 'bg-ink text-bg' : 'border-[1.5px] border-faint'"
                  @click="toggle(row)"
                >
                  <AppIcon v-if="selected.includes(row.id)" name="checkmark-outline" :size="14" />
                </button>
              </td>
              <td class="border-b border-line px-2 py-2.5">
                <RouterLink :to="{ name: 'adminUser', params: { id: row.id } }" class="flex items-center gap-3">
                  <Avatar :src="row.avatar" :name="row.username" :size="36" />
                  <span class="flex min-w-0 flex-col leading-tight">
                    <span class="max-w-[220px] truncate font-semibold">
                      <EmojiText v-if="row.display_name" :text="row.display_name" :emojis="row.emojis" />
                      <template v-else>{{ row.username }}</template>
                    </span>
                    <span class="text-small text-mute">@{{ row.username }}</span>
                  </span>
                </RouterLink>
              </td>
              <td class="border-b border-line px-2 py-2.5 text-ink-soft">{{ row.role }}</td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ compactNumber(row.posts) }}</td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                {{ compactNumber(row.followers) }}
              </td>
              <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                {{ timeAgo(row.created_at) }}
              </td>
              <td class="border-b border-line px-2 py-2.5 text-ink-soft">
                <span
                  v-if="row.network && (row.network.country || row.network.asn)"
                  class="inline-flex items-center gap-1.5"
                >
                  <button
                    v-if="row.network.country"
                    type="button"
                    class="hover:text-ink hover:underline"
                    :title="t('webui.admin.users.filter_country', { country: row.network.country })"
                    :disabled="!row.network.country_code"
                    @click="row.network.country_code && setNetworkFilter('country', row.network.country_code)"
                  >
                    {{ row.network.country }}
                  </button>
                  <span v-if="row.network.country && row.network.asn" aria-hidden="true">·</span>
                  <button
                    v-if="row.network.asn"
                    type="button"
                    class="tabular-nums hover:text-ink hover:underline"
                    :title="
                      row.network.asn_name
                        ? t('webui.admin.users.filter_network_named', {
                            asn: `AS${row.network.asn}`,
                            name: row.network.asn_name,
                          })
                        : t('webui.admin.users.filter_network', { asn: `AS${row.network.asn}` })
                    "
                    @click="setNetworkFilter('network', String(row.network.asn))"
                  >
                    AS{{ row.network.asn }}
                  </button>
                </span>
                <template v-else>{{ t('webui.admin.users.network_unknown') }}</template>
              </td>
              <td class="border-b border-line px-2 py-2.5">
                <span class="inline-flex items-center gap-2 font-semibold whitespace-nowrap">
                  <span class="size-2 rounded-full" :class="USER_STATUS[row.status].dot" aria-hidden="true" />
                  {{ USER_STATUS[row.status].label }}
                </span>
              </td>
              <td class="border-b border-line px-2 py-1 text-right">
                <DropdownMenu :label="t('webui.admin.users.account_actions')" :width="260" :title="`@${row.username}`">
                  <template #trigger="{ toggle: open, expanded }">
                    <IconButton
                      icon="ellipsis-horizontal"
                      :label="t('webui.admin.users.more_actions', { name: row.username })"
                      :size="20"
                      aria-haspopup="menu"
                      :aria-expanded="expanded"
                      @click="open"
                    />
                  </template>
                  <DropdownItem :to="{ name: 'adminUser', params: { id: row.id } }">
                    {{ t('webui.admin.users.open_account') }}
                  </DropdownItem>
                  <template v-if="canAct && !row.is_admin">
                    <DropdownItem v-if="!row.email_verified" @select="rowAction(row, 'verify_email')">
                      {{ t('webui.admin.users.mark_verified') }}
                    </DropdownItem>
                    <DropdownItem
                      v-if="row.member_role !== 'parental'"
                      @select="rowAction(row, row.member_role === 'limited' ? 'unlimit' : 'limit')"
                    >
                      {{
                        row.member_role === 'limited'
                          ? t('webui.admin.users.remove_limit')
                          : t('webui.admin.users.bulk_limit')
                      }}
                    </DropdownItem>
                    <DropdownItem
                      v-if="row.status !== 'deleting'"
                      :tone="row.status === 'suspended' ? 'default' : 'danger'"
                      @select="rowAction(row, row.status === 'suspended' ? 'unsuspend' : 'suspend')"
                    >
                      {{
                        row.status === 'suspended'
                          ? t('webui.admin.users.lift_suspension')
                          : t('webui.admin.users.bulk_suspend')
                      }}
                    </DropdownItem>
                  </template>
                </DropdownMenu>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
          <div v-for="n in 8" :key="n" class="h-[58px] rounded-[16px] bg-tile" />
        </div>
        <div v-else-if="!rows.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
          <span class="font-display text-title">{{ t('webui.admin.users.empty_title') }}</span>
          <span class="text-body text-mute">{{ t('webui.admin.users.empty_body') }}</span>
          <button
            v-if="network || country"
            type="button"
            :class="textButton"
            class="self-center"
            @click="update({ network: null, country: null, page: null })"
          >
            {{ t('webui.admin.users.clear_network') }}
          </button>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <span class="flex-1 text-small text-mute">{{ footer }}</span>
        <div role="group" :aria-label="t('webui.admin.users.per_page_label')" class="flex items-center gap-1.5">
          <span class="mr-1 text-small text-mute">{{ t('webui.common.show') }}</span>
          <button
            v-for="size in PER_PAGE_OPTIONS"
            :key="size"
            type="button"
            :aria-pressed="perPage === size"
            class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold tabular-nums"
            :class="perPage === size ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
            @click="pickPerPage(size)"
          >
            {{ size }}
          </button>
        </div>
        <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="goPage(page - 1)">
          {{ t('webui.common.previous') }}
        </button>
        <button type="button" :class="secondaryButton" :disabled="!meta?.has_more" @click="goPage(page + 1)">
          {{ t('webui.common.next') }}
        </button>
      </div>
    </template>

    <ConfirmModal
      v-if="confirming && confirmCopy"
      :title="confirmCopy.title"
      :body="confirmCopy.body"
      :confirm-label="confirmCopy.confirm"
      :tone="confirmCopy.danger ? 'danger' : 'default'"
      :pending-label="t('webui.admin.users.working')"
      :pending="bulkRunning || act.isPending.value"
      :error="confirmError"
      @confirm="confirmRun"
      @close="confirming = null"
    />
    <UserFilterPicker
      v-if="picking"
      :kind="picking"
      @pick="(value) => picking && setNetworkFilter(picking, value)"
      @close="picking = null"
    />
    <EmailChecksModal v-if="emailChecksOpen" @close="closeEmailChecks" />
    <FeedFiltersModal v-if="feedFiltersOpen" @close="closeFeedFilters" />
  </div>
</template>
