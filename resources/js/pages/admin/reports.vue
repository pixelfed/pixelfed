<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ReportDetailPanel from '@/components/admin/ReportDetailPanel.vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import {
  useAdminReport,
  useAdminReports,
  useReportCleanup,
  useRunReportCleanup,
} from '@/composables/useAdminModeration'
import { getErrorMessage } from '@/lib/http'
import type { ReportFilters, ReportRow, ReportSource, ReportStatusFilter } from '@/types/admin'
import { reasonLabel, REPORT_KIND_LABELS } from '@/utils/admin'
import { textButton } from '@/utils/form'
import { formatCount, pluralize, timeAgo } from '@/utils/format'
import type { IconName } from '@/utils/ionicons'

const STATUSES: ReportStatusFilter[] = ['open', 'closed', 'all']

const route = useRoute()
const router = useRouter()

function queryString(key: string): string | null {
  const value = route.query[key]
  return typeof value === 'string' && value !== '' ? value : null
}

const filters = computed<ReportFilters>(() => {
  const status = queryString('status') as ReportStatusFilter | null
  const source: ReportSource = queryString('source') === 'remote' ? 'remote' : 'local'
  return {
    status: status && STATUSES.includes(status) ? status : 'open',
    source,
    reason: source === 'local' ? queryString('reason') : null,
  }
})

const list = useAdminReports(filters)
const cleanup = useReportCleanup(() => filters.value.status === 'open' && filters.value.source === 'local')
const runCleanup = useRunReportCleanup()

const rows = computed<ReportRow[]>(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const summary = computed(() => list.data.value?.pages[0]?.summary ?? null)
const requestedId = computed(() => queryString('id'))
const selectedId = computed(() => requestedId.value ?? rows.value[0]?.id ?? null)
const detail = useAdminReport(() => filters.value.source, selectedId)
const notice = ref('')
const detailEl = ref<HTMLElement | null>(null)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const statusModel = computed<ReportStatusFilter>({
  get: () => filters.value.status,
  set: (status) => update({ status: status === 'open' ? null : status, id: null }),
})

const tabs = computed(() => [
  { key: 'open' as const, label: summary.value ? `Open ${formatCount(summary.value.open_items)}` : 'Open' },
  { key: 'closed' as const, label: 'Resolved' },
  { key: 'all' as const, label: 'All' },
])

const subtitle = computed(() => {
  const s = summary.value
  if (!s) {
    return 'Reports from people here and from other servers'
  }
  if (filters.value.status !== 'open') {
    return filters.value.status === 'closed' ? 'Reports that have been handled' : 'Every report, open and closed'
  }
  if (!s.open_reports && !s.remote_open) {
    return 'Nothing waiting. New reports show up here as soon as they come in.'
  }
  const parts = [`${pluralize(s.open_reports, 'report', 'reports')} on ${pluralize(s.open_items, 'item', 'items')}`]
  if (s.oldest_at) {
    parts.push(`the oldest came in ${timeAgo(s.oldest_at)}`)
  }
  if (s.remote_open) {
    parts.push(`${formatCount(s.remote_open)} from other servers`)
  }
  return parts.join(' · ')
})

const chips = computed(() => {
  const s = summary.value
  const reasons = s?.reasons ?? {}
  const total = Object.values(reasons).reduce((sum, count) => sum + count, 0)
  const local = filters.value.source === 'local'
  const items: { key: string; label: string; count: number; on: boolean }[] = [
    { key: 'all', label: 'All reasons', count: total, on: local && !filters.value.reason },
  ]
  for (const [key, count] of Object.entries(reasons)) {
    if (count > 0) {
      items.push({ key, label: reasonLabel(key), count, on: local && filters.value.reason === key })
    }
  }
  if ((s?.remote ?? 0) > 0 || !local) {
    items.push({ key: 'remote', label: 'From other servers', count: s?.remote ?? 0, on: !local })
  }
  return items
})

function update(patch: Record<string, string | null>) {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    if (typeof value === 'string' && value !== '') {
      query[key] = value
    }
  }
  router.replace({ query })
}

function pickChip(key: string) {
  if (key === 'remote') {
    update({ source: 'remote', reason: null, id: null })
  } else {
    update({ source: null, reason: key === 'all' ? null : key, id: null })
  }
}

function select(row: ReportRow) {
  update({ id: row.id })
  if (window.matchMedia('(max-width: 899px)').matches) {
    nextTick(() => detailEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
  }
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function onDone(message: string) {
  showNotice(message)
  const index = rows.value.findIndex((row) => row.id === selectedId.value)
  const next = filters.value.status === 'open' ? (rows.value[index + 1] ?? rows.value[index - 1] ?? null) : null
  if (filters.value.status === 'open') {
    update({ id: next?.id ?? null })
  }
}

function cleanUp() {
  runCleanup.mutate(undefined, {
    onSuccess: (result) => showNotice(`Closed ${pluralize(result.closed, 'report', 'reports')} on deleted items.`),
    onError: (error) => showNotice(getErrorMessage(error, 'Those reports could not be closed.')),
  })
}

function thumbIcon(row: ReportRow): IconName {
  switch (row.kind) {
    case 'comment':
      return 'chatbubble-outline'
    case 'message':
      return 'mail-outline'
    case 'story':
      return 'aperture-outline'
    case 'account':
      return 'person-outline'
    default:
      return 'image-outline'
  }
}

function rowSecondLine(row: ReportRow): string {
  const kind = REPORT_KIND_LABELS[row.kind]
  return row.source === 'remote'
    ? `${kind} · ${row.instance ?? 'Another server'}`
    : `${kind} · ${reasonLabel(row.reason)}`
}

watch(
  () => filters.value.source,
  () => {
    notice.value = ''
  },
)

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Reports</h1>
        <p class="text-body-lg text-ink-soft">{{ subtitle }}</p>
      </div>
      <SegmentedTabs v-model="statusModel" :options="tabs" label="Report status" variant="pill" />
    </div>

    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
      <div role="group" aria-label="Filter reports" class="flex flex-1 flex-wrap gap-1.5">
        <button
          v-for="chip in chips"
          :key="chip.key"
          type="button"
          :aria-pressed="chip.on"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
          :class="chip.on ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="pickChip(chip.key)"
        >
          {{ chip.label }}
          <span class="opacity-60">{{ formatCount(chip.count) }}</span>
        </button>
      </div>
      <p
        v-if="notice"
        role="status"
        class="inline-flex h-10 items-center rounded-full bg-tile px-4 text-body font-semibold"
      >
        {{ notice }}
      </p>
    </div>

    <p
      v-if="cleanup.data.value?.count && filters.status === 'open' && filters.source === 'local'"
      class="flex flex-wrap items-center gap-x-3 rounded-[18px] bg-tile px-[18px] py-1 text-body text-ink-soft"
    >
      {{ pluralize(cleanup.data.value.count, 'open report is', 'open reports are') }} about posts or accounts that are
      gone.
      <button type="button" :class="textButton" :disabled="runCleanup.isPending.value" @click="cleanUp">
        {{ runCleanup.isPending.value ? 'Closing' : 'Close them' }}
      </button>
    </p>

    <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Reports could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>

    <div v-else-if="list.isPending.value" class="flex flex-wrap items-start gap-5" aria-busy="true">
      <div class="flex w-full flex-col gap-1 md:max-w-[440px] md:flex-[1_1_360px]">
        <div v-for="n in 6" :key="n" class="h-[80px] rounded-[20px] bg-tile" />
      </div>
      <div class="h-[560px] min-w-0 flex-[2_1_520px] rounded-[32px] bg-tile" />
    </div>

    <div v-else-if="!rows.length && !requestedId" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
      <span class="font-display text-title">{{ filters.status === 'open' ? 'All clear' : 'Nothing here' }}</span>
      <span class="text-body text-mute">
        {{
          filters.status === 'open'
            ? 'There are no open reports. New ones show up here as soon as they come in.'
            : 'No reports match this filter.'
        }}
      </span>
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div class="flex w-full min-w-0 flex-col gap-2 md:max-w-[440px] md:flex-[1_1_360px]">
        <ul aria-label="Reported items" class="m-0 flex list-none flex-col gap-1 p-0">
          <li v-for="row in rows" :key="`${row.source}-${row.id}`">
            <button
              type="button"
              class="flex w-full items-center gap-3.5 rounded-[20px] p-3 text-left"
              :class="row.id === selectedId ? 'bg-tile' : 'hover:bg-tile/60'"
              :aria-current="row.id === selectedId ? 'true' : undefined"
              @click="select(row)"
            >
              <img
                v-if="row.preview.image"
                :src="row.preview.image"
                alt=""
                loading="lazy"
                class="size-14 shrink-0 rounded-[14px] object-cover"
                :class="row.preview.sensitive ? 'blur-sm' : ''"
              />
              <Avatar
                v-else-if="row.kind === 'account' && row.account"
                :src="row.account.avatar"
                :name="row.account.acct"
                :size="56"
              />
              <span
                v-else
                class="flex size-14 shrink-0 items-center justify-center rounded-[14px] bg-tile text-mute"
                :class="row.id === selectedId ? 'bg-surface' : ''"
              >
                <AppIcon :name="thumbIcon(row)" :size="24" />
              </span>
              <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="flex items-baseline gap-2">
                  <span class="min-w-0 flex-1 truncate font-semibold">
                    {{ row.account ? `@${row.account.acct}` : 'Deleted account' }}
                  </span>
                  <span class="shrink-0 text-caption text-mute">{{ timeAgo(row.first_at, 'short') }}</span>
                </span>
                <span class="truncate text-small font-semibold text-ink-soft">{{ rowSecondLine(row) }}</span>
                <span class="truncate text-small text-mute">
                  <template v-if="row.gone">Gone</template>
                  <EmojiText v-else-if="row.preview.text" :text="row.preview.text" :emojis="row.preview.emojis" />
                  <template v-else>{{ row.message || 'No text' }}</template>
                </span>
              </span>
              <span
                v-if="row.source === 'local'"
                class="inline-flex h-6 min-w-6 shrink-0 items-center justify-center rounded-full border border-edge bg-surface px-2 text-caption font-bold"
                :aria-label="pluralize(row.reports, 'report', 'reports')"
              >
                {{ formatCount(row.reports) }}
              </span>
            </button>
          </li>
        </ul>
        <button
          v-if="list.hasNextPage.value"
          type="button"
          :class="textButton"
          class="self-center"
          :disabled="list.isFetchingNextPage.value"
          @click="list.fetchNextPage()"
        >
          {{ list.isFetchingNextPage.value ? 'Loading' : 'Show more' }}
        </button>
      </div>

      <div ref="detailEl" class="w-full min-w-0 scroll-mt-4 md:flex-[2_1_520px]">
        <ReportDetailPanel v-if="detail.data.value" :detail="detail.data.value" @done="onDone" />
        <div v-else-if="detail.isError.value" class="rounded-[32px] bg-tile p-8">
          <p class="text-body-lg font-semibold">This report could not be loaded.</p>
          <p class="mt-1 text-body text-mute">{{ getErrorMessage(detail.error.value) }}</p>
          <button type="button" :class="textButton" @click="detail.refetch()">Try again</button>
        </div>
        <div v-else class="h-[560px] rounded-[32px] bg-tile" aria-busy="true" />
      </div>
    </div>
  </div>
</template>
