<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import AllowServersModal from '@/components/admin/AllowServersModal.vue'
import BlocklistImportModal from '@/components/admin/BlocklistImportModal.vue'
import IslandPanel from '@/components/admin/IslandPanel.vue'
import ModeratedProfilesPanel from '@/components/admin/ModeratedProfilesPanel.vue'
import ServerBlockModal from '@/components/admin/ServerBlockModal.vue'
import { exportServers } from '@/api/admin'
import { useAdminSession } from '@/composables/useAdmin'
import { useRetryPaused, useServers } from '@/composables/useAdminFederation'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AllowServersResult, BlocklistImportResult, ServerDetail, ServerFilter } from '@/types/admin'
import { compactNumber, formatSpan, SERVER_STATE_DOTS, serverStateLabel, softwareLabel, toneFor } from '@/utils/admin'
import { saveText } from '@/utils/download'
import { primaryButton, secondaryButton, textButton } from '@/utils/form'
import { formatCount, pluralize, timeAgo } from '@/utils/format'

type Tab = 'servers' | 'profiles'

const TABS: { key: Tab; label: string }[] = [
  { key: 'servers', label: 'Servers' },
  { key: 'profiles', label: 'Profile rules' },
]

const FILTERS: { key: ServerFilter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'healthy', label: 'Healthy' },
  { key: 'paused', label: 'Paused' },
  { key: 'limited', label: 'Limited' },
  { key: 'blocked', label: 'Blocked' },
  { key: 'allowed', label: 'Allowed' },
]

const SOFTWARE_TONES = ['bg-ink', 'bg-ink-soft', 'bg-mute', 'bg-faint', 'bg-line']

const route = useRoute()
const router = useRouter()
const { session } = useAdminSession()

const tab = computed<Tab>({
  get: () => (route.query.tab === 'profiles' ? 'profiles' : 'servers'),
  set: (value) => setQuery({ tab: value === 'profiles' ? 'profiles' : null, filter: null, q: null, page: null }),
})
const filter = computed<ServerFilter>(() => {
  const value = route.query.filter
  return typeof value === 'string' && FILTERS.some((f) => f.key === value) ? (value as ServerFilter) : 'all'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const list = useServers(filter, q, page)
const retryPaused = useRetryPaused()

const search = ref(q.value)
const notice = ref('')
const blocking = ref(false)
const allowing = ref(false)
const importing = ref(false)
const exporting = ref(false)
const now = ref(Date.now())
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined
const clock = setInterval(() => (now.value = Date.now()), 15_000)

const rows = computed(() => list.data.value?.data ?? [])
const stats = computed(() => list.data.value?.stats ?? null)
const backlog = computed(() => list.data.value?.backlog ?? null)
const breaker = computed(() => list.data.value?.breaker ?? null)
const meta = computed(() => list.data.value?.meta ?? null)

const software = computed(() => {
  const s = stats.value
  if (!s || !s.software_total) {
    return []
  }
  const top = s.software.map((item) => ({ label: softwareLabel(item.name), count: item.count }))
  const other = s.software_total - top.reduce((sum, item) => sum + item.count, 0)
  const items = other > 0 ? [...top, { label: 'Other', count: other }] : top
  return items.map((item, index) => ({
    ...item,
    tone: SOFTWARE_TONES[index] ?? 'bg-line',
    pct: Math.round((item.count / s.software_total) * 100),
    width: `${(item.count / s.software_total) * 100}%`,
  }))
})

const pausedHint = computed(() => {
  const b = breaker.value
  if (!b) {
    return ''
  }
  return `Delivery pauses after ${b.threshold} failures in a row and tries again within ${formatSpan(b.max_backoff)}`
})

const backlogAge = computed(() => {
  const oldest = backlog.value?.oldest_at
  if (!oldest) {
    return ''
  }
  const seconds = Math.max(0, Math.floor((now.value - new Date(oldest).getTime()) / 1000))
  if (seconds < 60) {
    return `${seconds}s`
  }
  if (seconds < 3600) {
    return `${Math.floor(seconds / 60)}m ${seconds % 60}s`
  }
  return `${Math.floor(seconds / 3600)}h ${Math.floor((seconds % 3600) / 60)}m`
})

const horizon = computed(() => (session.value?.is_admin ? session.value.links.horizon : ''))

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

function count(key: ServerFilter): number | null {
  const s = stats.value
  if (!s) {
    return null
  }
  return key === 'all' ? s.known : s[key]
}

function retryAll() {
  if (retryPaused.isPending.value) {
    return
  }
  retryPaused.mutate(undefined, {
    onSuccess: (result) =>
      showNotice(
        result.retried
          ? `${pluralize(result.retried, 'server', 'servers')} will get deliveries again.`
          : 'No servers were paused.',
      ),
    onError: (error) => showNotice(getErrorMessage(error, 'Paused servers could not be retried.')),
  })
}

async function download() {
  if (exporting.value) {
    return
  }
  exporting.value = true
  try {
    const data = await exportServers()
    saveText(JSON.stringify(data, null, 4), 'pixelfed-instances-mod.json')
  } catch (error) {
    showNotice(getErrorMessage(error, 'The export could not be made.'))
  } finally {
    exporting.value = false
  }
}

function blocked(server: ServerDetail) {
  blocking.value = false
  showNotice(server.blocked ? `${server.domain} is blocked.` : `${server.domain} is limited.`)
}

function allowed(result: AllowServersResult) {
  allowing.value = false
  const changed = result.allowed.length + result.updated.length
  showNotice(
    changed
      ? `${pluralize(changed, 'server', 'servers')} allowed.`
      : result.already.length
        ? 'Those servers were already allowed.'
        : 'Nothing was allowed.',
  )
}

function imported(result: BlocklistImportResult) {
  importing.value = false
  const changed = result.created + result.updated
  showNotice(changed ? `Blocklist imported. ${pluralize(changed, 'server', 'servers')} changed.` : 'Nothing changed.')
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

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(noticeTimer)
  clearInterval(clock)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-4">
      <div class="flex flex-[1_1_420px] flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Servers</h1>
        <p class="text-body-lg text-ink-soft">Every server {{ appConfig.domain }} has talked to</p>
      </div>
      <div class="flex flex-wrap gap-2.5">
        <button type="button" :class="secondaryButton" @click="importing = true">Import blocklist</button>
        <button type="button" :class="secondaryButton" @click="allowing = true">Allow servers</button>
        <button type="button" :class="primaryButton" @click="blocking = true">Block a server</button>
      </div>
    </div>

    <SegmentedTabs v-model="tab" :options="TABS" label="Servers or profile rules" />

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <ModeratedProfilesPanel v-if="tab === 'profiles'" />

    <template v-else>
      <IslandPanel @notice="showNotice" @show-allowed="setQuery({ filter: 'allowed', q: null, page: null })" />

      <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!stats">
        <template v-if="stats">
          <section aria-label="Known servers" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
            <span class="text-small font-semibold text-mute">Known</span>
            <span
              class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            >
              {{ compactNumber(stats.known) }}
            </span>
            <span class="text-small text-ink-soft">+{{ formatCount(stats.week) }} this week</span>
          </section>
          <section
            aria-label="Active servers"
            class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <span class="text-small font-semibold text-mute">Active this month</span>
            <span
              class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            >
              {{ compactNumber(stats.active) }}
            </span>
            <span class="text-small text-ink-soft">Sent us something in the last 30 days</span>
          </section>
          <section
            aria-label="Paused servers"
            class="flex flex-col gap-1.5 rounded-[28px] bg-ink p-[22px] text-bg sm:p-[26px]"
          >
            <span class="text-small font-semibold opacity-75">Paused</span>
            <span
              class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            >
              {{ compactNumber(stats.paused) }}
            </span>
            <span class="text-small opacity-75">{{ pausedHint }}</span>
          </section>
          <section
            aria-label="Blocked servers"
            class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <span class="text-small font-semibold text-mute">Blocked</span>
            <span
              class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            >
              {{ compactNumber(stats.blocked) }}
            </span>
            <span class="text-small text-ink-soft">
              {{ stats.limited ? `${formatCount(stats.limited)} more are limited` : 'None are limited' }}
            </span>
          </section>
          <section
            aria-labelledby="servers-software"
            class="col-span-2 flex flex-col gap-3.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="servers-software" class="text-title">Software</h2>
            <template v-if="software.length">
              <span class="flex h-3 overflow-hidden rounded-full" aria-hidden="true">
                <span v-for="item in software" :key="item.label" :class="item.tone" :style="{ width: item.width }" />
              </span>
              <ul class="m-0 flex list-none flex-wrap gap-x-5 gap-y-2 p-0 text-small">
                <li v-for="item in software" :key="item.label" class="inline-flex items-center gap-2">
                  <span class="size-2.5 rounded-full" :class="item.tone" aria-hidden="true" />
                  <span class="font-semibold">{{ item.label }}</span>
                  <span class="text-mute tabular-nums">{{ item.pct }}%</span>
                </li>
              </ul>
            </template>
            <span v-else class="text-small text-mute">No server has told us its software yet.</span>
          </section>
          <section
            aria-labelledby="servers-backlog"
            class="col-span-2 flex flex-wrap items-end gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <div class="flex min-w-0 flex-[1_1_220px] flex-col gap-1.5">
              <h2 id="servers-backlog" class="text-title">Delivery backlog</h2>
              <span
                class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
              >
                {{ backlog?.size == null ? 'Unknown' : formatCount(backlog.size) }}
              </span>
              <span class="text-small text-ink-soft">
                <template v-if="backlog?.size == null">The queue size is not available here</template>
                <template v-else>
                  {{ backlog.size === 1 ? 'job waiting' : 'jobs waiting' }}
                  <template v-if="backlogAge">· oldest {{ backlogAge }}</template>
                </template>
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
              <button
                type="button"
                :class="secondaryButton"
                :disabled="!stats.paused || retryPaused.isPending.value"
                @click="retryAll"
              >
                {{ retryPaused.isPending.value ? 'Retrying' : 'Retry paused now' }}
              </button>
              <a v-if="horizon" :href="horizon" :class="textButton">Open queues</a>
            </div>
          </section>
        </template>
        <template v-else>
          <div v-for="n in 4" :key="n" class="h-[130px] rounded-[28px] bg-tile" />
          <div class="col-span-2 h-[130px] rounded-[28px] bg-tile" />
          <div class="col-span-2 h-[130px] rounded-[28px] bg-tile" />
        </template>
      </div>

      <div class="flex flex-col gap-3.5">
        <div class="flex flex-wrap items-center gap-2.5">
          <label
            class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[260px]"
          >
            <AppIcon name="search-outline" :size="18" />
            <span class="sr-only">Search servers</span>
            <input
              v-model="search"
              type="text"
              inputmode="url"
              autocomplete="off"
              autocapitalize="off"
              spellcheck="false"
              placeholder="Search by domain"
              class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
            />
          </label>
          <div role="group" aria-label="Filter servers" class="flex flex-1 flex-wrap gap-1.5">
            <button
              v-for="f in FILTERS"
              :key="f.key"
              type="button"
              :aria-pressed="filter === f.key"
              class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold whitespace-nowrap"
              :class="
                filter === f.key ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft hover:bg-tile'
              "
              @click="setQuery({ filter: f.key === 'all' ? null : f.key, page: null })"
            >
              {{ f.label }}
              <span v-if="count(f.key) != null" class="tabular-nums opacity-70">{{ compactNumber(count(f.key)) }}</span>
            </button>
          </div>
          <button type="button" :class="textButton" :disabled="exporting" @click="download">
            {{ exporting ? 'Exporting' : 'Export blocklist' }}
          </button>
        </div>

        <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
          <p class="text-body-lg font-semibold">Servers could not be loaded.</p>
          <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
          <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
        </div>

        <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
          <table class="w-full min-w-[820px] border-collapse text-[14px]">
            <thead>
              <tr class="text-left text-caption font-semibold text-mute">
                <th class="border-b border-line px-2 py-3">Server</th>
                <th class="border-b border-line px-2 py-3">Software</th>
                <th class="border-b border-line px-2 py-3 text-right">Followed here</th>
                <th class="border-b border-line px-2 py-3">Last activity</th>
                <th class="border-b border-line px-2 py-3">Delivery</th>
                <th class="w-20 border-b border-line px-2 py-3"><span class="sr-only">Manage</span></th>
              </tr>
            </thead>
            <tbody v-if="!list.isPending.value">
              <tr v-for="server in rows" :key="server.id">
                <td class="border-b border-line px-2 py-2.5">
                  <span class="flex min-w-0 items-center gap-3">
                    <RouterLink
                      :to="{ name: 'adminServer', params: { domain: server.domain } }"
                      class="truncate font-semibold"
                    >
                      {{ server.domain }}
                    </RouterLink>
                    <span
                      v-if="server.allowed"
                      class="shrink-0 rounded-full bg-tile px-2.5 py-0.5 text-caption font-semibold text-ink-soft"
                      data-allowed-pill
                    >
                      {{ server.allow_subdomains ? 'Allowed with subdomains' : 'Allowed' }}
                    </span>
                  </span>
                </td>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ softwareLabel(server.software) }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ formatCount(server.follows) }}
                </td>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ server.last_seen_at ? timeAgo(server.last_seen_at, 'long', now) : 'Not yet' }}
                </td>
                <td class="border-b border-line px-2 py-2.5">
                  <span class="inline-flex items-center gap-2 font-semibold whitespace-nowrap">
                    <span class="size-2 rounded-full" :class="SERVER_STATE_DOTS[server.state]" aria-hidden="true" />
                    {{ serverStateLabel(server.state, server.delivery) }}
                  </span>
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right">
                  <RouterLink
                    :to="{ name: 'adminServer', params: { domain: server.domain } }"
                    :aria-label="`Manage ${server.domain}`"
                    class="font-semibold"
                  >
                    Manage
                  </RouterLink>
                </td>
              </tr>
            </tbody>
          </table>
          <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
            <div v-for="n in 8" :key="n" class="h-[56px] rounded-[16px] bg-tile" />
          </div>
          <div v-else-if="!rows.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
            <span class="font-display text-title">No servers</span>
            <span class="text-body text-mute">
              {{
                filter === 'allowed' && !q
                  ? 'No servers are allowed yet. Island mode only federates with allowed servers.'
                  : q || filter !== 'all'
                    ? 'Nothing matches this search or filter.'
                    : 'Servers show up here once people here follow someone elsewhere.'
              }}
            </span>
            <button
              v-if="filter === 'allowed'"
              type="button"
              :class="textButton"
              class="self-center"
              @click="allowing = true"
            >
              {{ q ? `Allow ${q}` : 'Allow servers' }}
            </button>
            <button
              v-if="q && !rows.length && filter === 'all'"
              type="button"
              :class="textButton"
              class="self-center"
              @click="blocking = true"
            >
              Block {{ q }}
            </button>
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
      </div>
    </template>

    <ServerBlockModal v-if="blocking" :domain="tab === 'servers' ? q : ''" @saved="blocked" @close="blocking = false" />
    <AllowServersModal
      v-if="allowing"
      :domain="tab === 'servers' ? q : ''"
      @allowed="allowed"
      @close="allowing = false"
    />
    <BlocklistImportModal v-if="importing" @imported="imported" @close="importing = false" />
  </div>
</template>
