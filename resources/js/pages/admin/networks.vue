<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useAdminNetworks } from '@/composables/useAdminPeople'
import { getErrorMessage } from '@/lib/http'
import type { AdminNetworkRow, NetworkRange } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const RANGES = computed<{ key: NetworkRange; label: string; span: string }[]>(() => [
  {
    key: '7',
    label: t('webui.admin.networks.range_days', { count: 7 }),
    span: t('webui.admin.networks.span_days', { count: 7 }),
  },
  {
    key: '30',
    label: t('webui.admin.networks.range_days', { count: 30 }),
    span: t('webui.admin.networks.span_days', { count: 30 }),
  },
  {
    key: '90',
    label: t('webui.admin.networks.range_days', { count: 90 }),
    span: t('webui.admin.networks.span_days', { count: 90 }),
  },
  { key: 'all', label: t('webui.admin.networks.range_all'), span: t('webui.admin.networks.span_all') },
])

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()

const range = computed<NetworkRange>(() => {
  const value = route.query.range
  return typeof value === 'string' && RANGES.value.some((r) => r.key === value) ? (value as NetworkRange) : '30'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const list = useAdminNetworks(() => ({ range: range.value, q: q.value, page: page.value }))

const search = ref(q.value)
let searchTimer: ReturnType<typeof setTimeout> | undefined

const rows = computed(() => list.data.value?.data ?? [])
const meta = computed(() => list.data.value?.meta ?? null)
const summary = computed(() => list.data.value?.summary ?? null)
const span = computed(() => RANGES.value.find((r) => r.key === range.value)?.span ?? '')

const footer = computed(() => {
  const m = meta.value
  if (!m || !m.total) {
    return ''
  }
  const start = (m.page - 1) * m.per_page + 1
  const end = Math.min(m.total, start + rows.value.length - 1)
  return t('webui.admin.networks.footer', {
    start: formatCount(start),
    end: formatCount(end),
    total: formatCount(m.total),
  })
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
    return row.rule.block_logins ? t('webui.admin.networks.rule_blocked_all') : t('webui.admin.networks.rule_blocked')
  }
  return row.rule.status === 'expired' ? t('webui.admin.networks.rule_expired') : t('webui.admin.networks.rule_paused')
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
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.networks.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.networks.subtitle') }}</p>
      </div>
      <RouterLink v-if="can('signups')" :to="{ name: 'adminSignups' }" :class="secondaryButton">
        {{ t('webui.admin.networks.signup_protection') }}
      </RouterLink>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3" :aria-busy="!summary">
      <template v-if="summary">
        <section
          :aria-label="t('webui.admin.networks.tile_signups_label')"
          class="col-span-2 flex flex-col gap-1.5 rounded-[28px] bg-ink px-[22px] py-5 text-bg sm:col-span-1"
        >
          <span class="text-small font-semibold opacity-75">
            {{ t('webui.admin.networks.tile_signups', { span }) }}
          </span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ compactNumber(summary.signups) }}
          </span>
        </section>
        <section
          :aria-label="t('webui.admin.networks.title')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile px-[22px] py-5"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.networks.title') }}</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ compactNumber(summary.networks) }}
          </span>
        </section>
        <section
          :aria-label="t('webui.admin.networks.tile_unknown')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile px-[22px] py-5"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.networks.tile_unknown') }}</span>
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
        {{ t('webui.admin.networks.ip_hint') }}
      </span>
      <RouterLink v-if="can('settings')" :to="{ name: 'adminIpData' }" :class="textButton">
        {{ t('webui.admin.networks.load_ip') }}
      </RouterLink>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
      <label
        class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[360px]"
      >
        <AppIcon name="search-outline" :size="18" />
        <span class="sr-only">{{ t('webui.admin.networks.search_label') }}</span>
        <input
          v-model="search"
          type="text"
          autocomplete="off"
          spellcheck="false"
          :placeholder="t('webui.admin.networks.search_placeholder')"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <div role="group" :aria-label="t('webui.admin.networks.range_label')" class="flex flex-1 flex-wrap gap-1.5">
        <button
          v-for="r in RANGES"
          :key="r.key"
          type="button"
          :aria-pressed="range === r.key"
          class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
          :class="range === r.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="pickRange(r.key)"
        >
          {{ r.label }}
        </button>
      </div>
      <span class="text-small text-mute">{{ t('webui.admin.networks.sort_note') }}</span>
    </div>

    <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.networks.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
      <table class="w-full min-w-[860px] border-collapse text-body">
        <thead>
          <tr class="text-left text-caption font-semibold text-mute">
            <th class="border-b border-line px-2 py-3">{{ t('webui.admin.networks.column_network') }}</th>
            <th class="border-b border-line px-2 py-3 text-right">
              {{ t('webui.admin.networks.tile_signups_label') }}
            </th>
            <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.networks.column_active') }}</th>
            <th class="w-[200px] border-b border-line px-2 py-3">{{ t('webui.admin.networks.column_removed') }}</th>
            <th class="border-b border-line px-2 py-3">{{ t('webui.admin.networks.column_last') }}</th>
            <th class="border-b border-line px-2 py-3">
              <span class="sr-only">{{ t('webui.common.accounts') }}</span>
            </th>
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
                  {{ [row.label ?? t('webui.admin.networks.unknown_org'), row.domain].filter(Boolean).join(' · ') }}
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
                  {{
                    row.removed
                      ? `${formatCount(row.removed)} (${Math.round(removedShare(row) * 100)}%)`
                      : t('webui.common.none')
                  }}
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
                :aria-label="
                  t(
                    'webui.admin.networks.see_accounts_label',
                    { count: formatCount(row.total), asn: `AS${row.asn}` },
                    row.total,
                  )
                "
              >
                {{ t('webui.admin.networks.see_accounts') }}
              </RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
      <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
        <div v-for="n in 8" :key="n" class="h-[58px] rounded-[16px] bg-tile" />
      </div>
      <div v-else-if="!rows.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
        <span class="font-display text-title">{{ t('webui.admin.networks.empty_title') }}</span>
        <span class="text-body text-mute">
          {{ q ? t('webui.admin.networks.empty_search') : t('webui.admin.networks.empty_none', { span }) }}
        </span>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
      <span class="flex-1 text-small text-mute">{{ footer }}</span>
      <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="goPage(page - 1)">
        {{ t('webui.common.previous') }}
      </button>
      <button type="button" :class="secondaryButton" :disabled="!meta?.has_more" @click="goPage(page + 1)">
        {{ t('webui.common.next') }}
      </button>
    </div>
  </div>
</template>
