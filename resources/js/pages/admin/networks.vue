<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useAdminNetworks } from '@/composables/useAdminPeople'
import { getErrorMessage } from '@/lib/http'
import type { AdminNetworkRow, NetworkRange } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, pluralize, timeAgo } from '@/utils/format'

const RANGES: { key: NetworkRange; label: string; span: string }[] = [
  { key: '7', label: '7 days', span: 'in the last 7 days' },
  { key: '30', label: '30 days', span: 'in the last 30 days' },
  { key: '90', label: '90 days', span: 'in the last 90 days' },
  { key: 'all', label: 'All time', span: 'all time' },
]

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()

const range = computed<NetworkRange>(() => {
  const value = route.query.range
  return typeof value === 'string' && RANGES.some((r) => r.key === value) ? (value as NetworkRange) : '30'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const list = useAdminNetworks(() => ({ range: range.value, q: q.value, page: page.value }))

const search = ref(q.value)
let searchTimer: ReturnType<typeof setTimeout> | undefined

const rows = computed(() => list.data.value?.data ?? [])
const meta = computed(() => list.data.value?.meta ?? null)
const summary = computed(() => list.data.value?.summary ?? null)
const span = computed(() => RANGES.find((r) => r.key === range.value)?.span ?? '')

const footer = computed(() => {
  const m = meta.value
  if (!m || !m.total) {
    return ''
  }
  const start = (m.page - 1) * m.per_page + 1
  const end = Math.min(m.total, start + rows.value.length - 1)
  return `Showing ${formatCount(start)} to ${formatCount(end)} of ${formatCount(m.total)}`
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

function pickRange(key: NetworkRange) {
  update({ range: key === '30' ? null : key, page: null })
}

function goPage(next: number) {
  update({ page: next > 1 ? String(next) : null })
  window.scrollTo({ top: 0 })
}

function removedShare(row: AdminNetworkRow): number {
  return row.total ? row.removed / row.total : 0
}

function ruleLabel(row: AdminNetworkRow): string {
  if (!row.rule) {
    return ''
  }
  if (row.rule.status === 'active') {
    return row.rule.block_logins ? 'Signups and sign ins blocked' : 'Signups blocked'
  }
  return row.rule.status === 'expired' ? 'Block expired' : 'Block paused'
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    update({ q: value.trim() || null, page: null })
  }, 300)
})

watch(q, (value) => {
  if (value !== search.value.trim()) {
    search.value = value
  }
})

onBeforeUnmount(() => clearTimeout(searchTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Networks</h1>
        <p class="text-body-lg text-ink-soft">Where new accounts sign up from, grouped by network (ASN)</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <RouterLink
          v-if="can('ip_data') && summary?.ip_data !== false"
          :to="{ name: 'adminIpData' }"
          :class="secondaryButton"
        >
          Update IP data
        </RouterLink>
        <RouterLink v-if="can('signups')" :to="{ name: 'adminSignups' }" :class="secondaryButton">
          Signup protection
        </RouterLink>
      </div>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3" :aria-busy="!summary">
      <template v-if="summary">
        <section
          aria-label="Signups"
          class="col-span-2 flex flex-col gap-1.5 rounded-[28px] bg-ink px-[22px] py-5 text-bg sm:col-span-1"
        >
          <span class="text-small font-semibold opacity-75">Signups {{ span }}</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ compactNumber(summary.signups) }}
          </span>
        </section>
        <section aria-label="Networks" class="flex flex-col gap-1.5 rounded-[28px] bg-tile px-[22px] py-5">
          <span class="text-small font-semibold text-mute">Networks</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ compactNumber(summary.networks) }}
          </span>
        </section>
        <section aria-label="Unknown network" class="flex flex-col gap-1.5 rounded-[28px] bg-tile px-[22px] py-5">
          <span class="text-small font-semibold text-mute">Unknown network</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ compactNumber(summary.unknown) }}
          </span>
        </section>
      </template>
      <template v-else>
        <div v-for="n in 3" :key="n" class="h-[92px] rounded-[28px] bg-tile first:col-span-2 sm:first:col-span-1" />
      </template>
    </div>

    <div
      v-if="summary && !summary.ip_data"
      class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[28px] bg-tile px-[22px] py-4"
      role="status"
    >
      <span class="min-w-[min(100%,280px)] flex-1 text-body text-ink-soft">
        Networks come from IP data. Load it to see where new accounts come from.
      </span>
      <RouterLink v-if="can('ip_data')" :to="{ name: 'adminIpData' }" :class="textButton">Load IP data</RouterLink>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
      <label
        class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[360px]"
      >
        <AppIcon name="search-outline" :size="18" />
        <span class="sr-only">Search networks</span>
        <input
          v-model="search"
          type="text"
          autocomplete="off"
          spellcheck="false"
          placeholder="AS number, organization or domain"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <div role="group" aria-label="Time range" class="flex flex-1 flex-wrap gap-1.5">
        <button
          v-for="r in RANGES"
          :key="r.key"
          type="button"
          :aria-pressed="range === r.key"
          class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
          :class="range === r.key ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="pickRange(r.key)"
        >
          {{ r.label }}
        </button>
      </div>
      <span class="text-small text-mute">Most signups first</span>
    </div>

    <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Networks could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>

    <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
      <table class="w-full min-w-[860px] border-collapse text-body">
        <thead>
          <tr class="text-left text-caption font-semibold text-mute">
            <th class="border-b border-line px-2 py-3">Network</th>
            <th class="border-b border-line px-2 py-3 text-right">Signups</th>
            <th class="border-b border-line px-2 py-3 text-right">Still active</th>
            <th class="w-[200px] border-b border-line px-2 py-3">Removed</th>
            <th class="border-b border-line px-2 py-3">Last signup</th>
            <th class="border-b border-line px-2 py-3"><span class="sr-only">Accounts</span></th>
          </tr>
        </thead>
        <tbody v-if="!list.isPending.value">
          <tr v-for="row in rows" :key="row.asn">
            <td class="border-b border-line px-2 py-2.5">
              <RouterLink
                :to="{ name: 'adminNetwork', params: { asn: String(row.asn) } }"
                class="flex min-w-0 flex-col leading-tight"
              >
                <span class="flex items-center gap-2">
                  <span class="font-semibold tabular-nums">AS{{ row.asn }}</span>
                  <span
                    v-if="row.rule"
                    class="rounded-full px-2 text-caption leading-5 font-semibold"
                    :class="row.rule.status === 'active' ? 'bg-like text-white' : 'bg-tile text-ink-soft'"
                  >
                    {{ ruleLabel(row) }}
                  </span>
                </span>
                <span class="max-w-[360px] truncate text-small text-mute">
                  {{ [row.label ?? 'Unknown organization', row.domain].filter(Boolean).join(' · ') }}
                </span>
              </RouterLink>
            </td>
            <td class="border-b border-line px-2 py-2.5 text-right font-semibold tabular-nums">
              {{ formatCount(row.total) }}
            </td>
            <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ formatCount(row.active) }}</td>
            <td class="border-b border-line px-2 py-2.5">
              <span class="flex items-center gap-2.5">
                <span class="h-1.5 w-[96px] shrink-0 overflow-hidden rounded-full bg-tile" aria-hidden="true">
                  <span
                    class="block h-full rounded-full"
                    :class="removedShare(row) > 0.5 ? 'bg-like' : 'bg-ink'"
                    :style="{ width: `${Math.max(row.removed ? 4 : 0, Math.round(removedShare(row) * 100))}%` }"
                  />
                </span>
                <span class="text-small whitespace-nowrap text-ink-soft tabular-nums">
                  {{ row.removed ? `${formatCount(row.removed)} (${Math.round(removedShare(row) * 100)}%)` : 'None' }}
                </span>
              </span>
            </td>
            <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
              {{ row.last_signup_at ? timeAgo(row.last_signup_at) : '' }}
            </td>
            <td class="border-b border-line px-2 py-2.5 text-right whitespace-nowrap">
              <RouterLink
                :to="{ name: 'adminUsers', query: { network: String(row.asn) } }"
                :class="textButton"
                :aria-label="`See ${pluralize(row.total, 'account', 'accounts')} from AS${row.asn}`"
              >
                See accounts
              </RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
      <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
        <div v-for="n in 8" :key="n" class="h-[58px] rounded-[16px] bg-tile" />
      </div>
      <div v-else-if="!rows.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
        <span class="font-display text-title">No networks</span>
        <span class="text-body text-mute">
          {{ q ? 'No network matches this search.' : `No signups with a known network ${span}.` }}
        </span>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
      <span class="flex-1 text-small text-mute">{{ footer }}</span>
      <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="goPage(page - 1)">Previous</button>
      <button type="button" :class="secondaryButton" :disabled="!meta?.has_more" @click="goPage(page + 1)">Next</button>
    </div>
  </div>
</template>
