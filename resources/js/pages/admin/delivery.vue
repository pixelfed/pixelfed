<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { useAdminSession } from '@/composables/useAdmin'
import {
  useDelivery,
  useDeliverySettings,
  useRetryAllDelivery,
  useRetryDelivery,
} from '@/composables/useAdminFederation'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { DeliveryReason, PausedServer } from '@/types/admin'
import { clockTime, compactNumber, formatSpan } from '@/utils/admin'
import { primaryButton, secondaryButton, selectClass, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const REASONS = computed<Record<DeliveryReason, string>>(() => ({
  timeout: t('webui.admin.delivery.reason_timeout'),
  refused: t('webui.admin.delivery.reason_refused'),
  dns: t('webui.admin.delivery.reason_dns'),
  tls: t('webui.admin.delivery.reason_tls'),
  gone: t('webui.admin.delivery.reason_gone'),
  server: t('webui.admin.delivery.reason_server'),
  rejected: t('webui.admin.delivery.reason_rejected'),
  other: t('webui.common.other'),
}))

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()

const page = computed(() => Math.max(1, Number(route.query.page) || 1))
const delivery = useDelivery(page)
const saveSettings = useDeliverySettings()
const retryOne = useRetryDelivery()
const retryAll = useRetryAllDelivery()

const form = ref({ threshold: 5, max_backoff: 86400, fail_after_days: 7 })
const settingsError = ref('')
const settingsSaved = ref(false)
const notice = ref('')
const retried = ref<string[]>([])
const pendingDomain = ref('')
const now = ref(Date.now())
let noticeTimer: ReturnType<typeof setTimeout> | undefined
const clock = setInterval(() => (now.value = Date.now()), 15_000)

const data = computed(() => delivery.data.value ?? null)
const hour = computed(() => data.value?.hour ?? null)
const settings = computed(() => data.value?.settings ?? null)
const backlog = computed(() => data.value?.backlog ?? null)
const paused = computed(() => data.value?.paused ?? [])
const meta = computed(() => data.value?.meta ?? null)

const bars = computed(() => {
  const steps = hour.value?.steps ?? []
  const max = Math.max(1, ...steps.map((step) => step.delivered + step.failed))
  return steps.map((step, index) => ({
    key: step.at,
    ok: step.delivered ? Math.max(2, Math.round((step.delivered / max) * 100)) : 0,
    failed: step.failed ? Math.max(3, Math.round((step.failed / max) * 100)) : 0,
    last: index === steps.length - 1,
  }))
})

const failRate = computed(() => {
  const h = hour.value
  if (!h) {
    return null
  }
  const total = h.delivered + h.failed
  if (!total) {
    return null
  }
  const pct = (h.failed / total) * 100
  return pct > 0 && pct < 0.1 ? '<0.1%' : `${pct.toFixed(1).replace(/\.0$/, '')}%`
})

const reasons = computed(() => {
  const h = hour.value
  if (!h || !h.failed) {
    return []
  }
  const sorted = (Object.keys(REASONS) as DeliveryReason[])
    .filter((key) => key !== 'other' && h.reasons[key] > 0)
    .toSorted((a, b) => h.reasons[b] - h.reasons[a])
  const top = sorted.slice(0, 4)
  const rest = h.failed - top.reduce((sum, key) => sum + h.reasons[key], 0)
  const rows = top.map((key) => ({ label: REASONS.value[key], count: h.reasons[key] }))
  if (rest > 0) {
    rows.push({ label: t('webui.common.other'), count: rest })
  }
  const max = Math.max(...rows.map((row) => row.count))
  return rows.map((row) => ({
    ...row,
    pct: `${Math.round((row.count / h.failed) * 100)}%`,
    width: `${Math.max(2, (row.count / max) * 100)}%`,
  }))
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

const thresholdValid = computed(
  () => Number.isInteger(form.value.threshold) && form.value.threshold >= 1 && form.value.threshold <= 100,
)

const dirty = computed(() => {
  const s = settings.value
  return (
    !!s &&
    (form.value.threshold !== s.threshold ||
      form.value.max_backoff !== s.max_backoff ||
      form.value.fail_after_days !== s.fail_after_days)
  )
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

function nextTry(server: PausedServer): string {
  if (retried.value.includes(server.domain)) {
    return t('webui.admin.delivery.next_retrying')
  }
  if (server.state === 'failed') {
    return t('webui.admin.delivery.next_stopped')
  }
  if (server.state === 'half_open' || !server.next_attempt_at) {
    return t('webui.admin.delivery.next_now')
  }
  const givesUp = server.gives_up_at ? new Date(server.gives_up_at).getTime() : null
  if (givesUp && givesUp - now.value < 86_400_000) {
    return t('webui.admin.delivery.next_gives_up', { time: clockTime(server.next_attempt_at) })
  }
  return clockTime(server.next_attempt_at)
}

function nextDot(server: PausedServer): string {
  if (retried.value.includes(server.domain)) {
    return 'bg-accent'
  }
  return server.state === 'failed' ? 'bg-like' : 'bg-faint'
}

function retry(server: PausedServer) {
  if (retried.value.includes(server.domain) || retryOne.isPending.value) {
    return
  }
  pendingDomain.value = server.domain
  retryOne.mutate(server.domain, {
    onSuccess: () => {
      retried.value = [...retried.value, server.domain]
      showNotice(t('webui.admin.delivery.notice_retried', { domain: server.domain }))
    },
    onError: (error) => showNotice(getErrorMessage(error, t('webui.admin.delivery.retry_failed'))),
    onSettled: () => (pendingDomain.value = ''),
  })
}

function retryEverything() {
  if (retryAll.isPending.value) {
    return
  }
  retryAll.mutate(undefined, {
    onSuccess: (result) => {
      retried.value = []
      showNotice(
        result.retried
          ? t('webui.admin.delivery.notice_retried_all', { count: formatCount(result.retried) }, result.retried)
          : t('webui.admin.delivery.notice_none_paused'),
      )
    },
    onError: (error) => showNotice(getErrorMessage(error, t('webui.admin.delivery.retry_all_failed'))),
  })
}

function submitSettings() {
  if (!dirty.value || !thresholdValid.value || saveSettings.isPending.value) {
    return
  }
  settingsError.value = ''
  settingsSaved.value = false
  saveSettings.mutate(
    { ...form.value },
    {
      onSuccess: () => (settingsSaved.value = true),
      onError: (error) => (settingsError.value = getErrorMessage(error, t('webui.admin.delivery.settings_failed'))),
    },
  )
}

watch(
  settings,
  (value) => {
    if (value && !saveSettings.isPending.value) {
      form.value = {
        threshold: value.threshold,
        max_backoff: value.max_backoff,
        fail_after_days: value.fail_after_days,
      }
    }
  },
  { immediate: true },
)

watch(form, () => (settingsSaved.value = false), { deep: true })

onBeforeUnmount(() => {
  clearTimeout(noticeTimer)
  clearInterval(clock)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-4">
      <div class="flex flex-[1_1_420px] flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.delivery.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">
          {{ t('webui.admin.delivery.subtitle', { domain: appConfig.domain }) }}
        </p>
      </div>
      <button
        type="button"
        :class="primaryButton"
        :disabled="!data?.paused_total || retryAll.isPending.value"
        @click="retryEverything"
      >
        {{ retryAll.isPending.value ? t('webui.admin.delivery.retrying') : t('webui.admin.delivery.retry_all') }}
      </button>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="delivery.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.delivery.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(delivery.error.value) }}</p>
      <button type="button" :class="textButton" @click="delivery.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!data">
      <template v-if="hour && data">
        <section
          :aria-label="t('webui.admin.delivery.hour_label')"
          class="col-span-2 flex flex-col gap-1.5 rounded-[28px] bg-ink p-[22px] text-bg sm:p-[26px] lg:row-span-2"
        >
          <span class="text-small font-semibold opacity-75">{{ t('webui.admin.delivery.hour_title') }}</span>
          <span
            class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[56px]"
          >
            {{ formatCount(hour.delivered) }}
          </span>
          <div class="mt-auto flex h-[110px] items-end gap-1.5 pt-4" aria-hidden="true">
            <span v-for="bar in bars" :key="bar.key" class="flex h-full flex-1 flex-col justify-end gap-[3px]">
              <span v-if="bar.failed" class="w-full rounded-[3px] bg-like" :style="{ height: `${bar.failed}%` }" />
              <span
                class="w-full rounded-[3px]"
                :class="bar.last ? 'bg-bg' : 'bg-bg/35'"
                :style="{ height: bar.ok ? `${bar.ok}%` : '2px' }"
              />
            </span>
          </div>
          <div class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-2 text-caption opacity-75">
            <span class="inline-flex items-center gap-1.5">
              <span class="size-2 rounded-full bg-bg" aria-hidden="true" />
              {{ t('webui.admin.delivery.legend_delivered') }}
            </span>
            <span class="inline-flex items-center gap-1.5">
              <span class="size-2 rounded-full bg-like" aria-hidden="true" />
              {{ t('webui.admin.delivery.legend_failed') }}
            </span>
            <span class="ml-auto">{{ t('webui.admin.delivery.legend_steps') }}</span>
          </div>
        </section>
        <section
          :aria-label="t('webui.admin.delivery.rate_label')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.delivery.rate_title') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ failRate ?? '0%' }}
          </span>
          <span class="text-small text-ink-soft">
            {{ failRate ? t('webui.admin.delivery.rate_note') : t('webui.admin.delivery.rate_none') }}
          </span>
        </section>
        <section
          :aria-label="t('webui.admin.delivery.backlog_label')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.delivery.backlog_title') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ backlog?.size == null ? t('webui.admin.delivery.backlog_unknown') : compactNumber(backlog.size) }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              backlog?.size == null
                ? t('webui.admin.delivery.backlog_unavailable')
                : backlogAge
                  ? t('webui.admin.delivery.backlog_oldest', { age: backlogAge })
                  : t('webui.admin.delivery.backlog_empty')
            }}
          </span>
        </section>
        <section
          aria-labelledby="delivery-errors"
          class="col-span-2 flex flex-col gap-2.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="delivery-errors" class="text-title">{{ t('webui.admin.delivery.reasons_title') }}</h2>
          <template v-if="reasons.length">
            <div v-for="row in reasons" :key="row.label" class="grid grid-cols-[140px_1fr_44px] items-center gap-3">
              <span class="truncate text-small font-semibold">{{ row.label }}</span>
              <span class="h-2 overflow-hidden rounded-full bg-screen">
                <span class="block h-full rounded-full bg-ink" :style="{ width: row.width }" />
              </span>
              <span class="text-right text-small text-mute tabular-nums">{{ row.pct }}</span>
            </div>
          </template>
          <span v-else class="text-small text-mute">{{ t('webui.admin.delivery.reasons_none') }}</span>
        </section>
      </template>
      <template v-else>
        <div class="col-span-2 h-[280px] rounded-[28px] bg-tile lg:row-span-2" />
        <div v-for="n in 2" :key="n" class="h-[130px] rounded-[28px] bg-tile" />
        <div class="col-span-2 h-[130px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <section
      aria-labelledby="delivery-breaker"
      class="flex flex-wrap items-end gap-x-6 gap-y-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
    >
      <div class="flex min-w-0 flex-[1_1_260px] flex-col gap-1">
        <h2 id="delivery-breaker" class="text-title">{{ t('webui.admin.delivery.breaker_title') }}</h2>
        <span class="text-small text-mute">
          {{ t('webui.admin.delivery.breaker_body') }}
        </span>
      </div>
      <form v-if="settings" class="flex flex-[2_1_520px] flex-wrap items-end gap-3.5" @submit.prevent="submitSettings">
        <label class="flex flex-col gap-1.5 text-small font-semibold">
          {{ t('webui.admin.delivery.pause_after') }}
          <span class="flex items-center gap-2">
            <input
              v-model.number="form.threshold"
              type="number"
              min="1"
              max="100"
              inputmode="numeric"
              :aria-label="t('webui.admin.delivery.threshold_label')"
              class="h-12 w-[76px] rounded-xl border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums"
              :aria-invalid="!thresholdValid"
            />
            <span class="font-normal text-ink-soft">{{ t('webui.admin.delivery.threshold_suffix') }}</span>
          </span>
        </label>
        <label class="flex flex-col gap-1.5 text-small font-semibold">
          {{ t('webui.admin.delivery.max_backoff') }}
          <select v-model.number="form.max_backoff" :class="selectClass" class="w-[180px] bg-surface font-normal">
            <option v-for="option in settings.options.max_backoff" :key="option" :value="option">
              {{ formatSpan(option) }}
            </option>
          </select>
        </label>
        <label class="flex flex-col gap-1.5 text-small font-semibold">
          {{ t('webui.admin.delivery.give_up_after') }}
          <select v-model.number="form.fail_after_days" :class="selectClass" class="w-[150px] bg-surface font-normal">
            <option v-for="option in settings.options.fail_after_days" :key="option" :value="option">
              {{ t('webui.admin.delivery.day_count', { count: option }, option) }}
            </option>
          </select>
        </label>
        <button
          type="submit"
          :class="primaryButton"
          :disabled="!dirty || !thresholdValid || saveSettings.isPending.value"
        >
          {{ saveSettings.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
        </button>
        <span v-if="settingsError" class="basis-full text-small text-like" role="alert">{{ settingsError }}</span>
        <span v-else-if="settingsSaved" class="basis-full text-small text-ink-soft" role="status">
          {{ t('webui.admin.delivery.settings_saved') }}
        </span>
        <span v-else-if="!thresholdValid" class="basis-full text-small text-like">
          {{ t('webui.admin.delivery.threshold_invalid') }}
        </span>
      </form>
      <div v-else class="h-12 flex-[2_1_520px] rounded-[14px] bg-screen" aria-busy="true" />
    </section>

    <section aria-labelledby="delivery-paused" class="flex flex-col gap-3.5">
      <div class="flex flex-wrap items-center gap-3">
        <h2 id="delivery-paused" class="flex-1 text-title">{{ t('webui.admin.delivery.paused_title') }}</h2>
        <RouterLink
          v-if="can('servers') && data?.paused_total"
          :to="{ name: 'adminServers', query: { filter: 'paused' } }"
          :class="textButton"
        >
          {{ t('webui.admin.delivery.all_paused', { count: formatCount(data.paused_total) }) }}
        </RouterLink>
      </div>
      <div class="relative overflow-x-auto" :aria-busy="delivery.isFetching.value">
        <table class="w-full min-w-[820px] border-collapse text-[14px]">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">{{ t('webui.common.server') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.delivery.column_failures') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.delivery.column_last_error') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.delivery.column_paused') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.delivery.column_next_try') }}</th>
              <th class="w-32 border-b border-line px-2 py-3">
                <span class="sr-only">{{ t('webui.admin.delivery.column_retry') }}</span>
              </th>
            </tr>
          </thead>
          <tbody v-if="data">
            <tr v-for="server in paused" :key="server.id">
              <td class="border-b border-line px-2 py-2.5 font-semibold">
                <RouterLink
                  v-if="can('servers')"
                  :to="{ name: 'adminServer', params: { domain: server.domain } }"
                  class="truncate"
                >
                  {{ server.domain }}
                </RouterLink>
                <span v-else>{{ server.domain }}</span>
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                {{ formatCount(server.failures) }}
              </td>
              <td class="border-b border-line px-2 py-2.5">
                <code
                  v-if="server.last_error"
                  class="rounded-[8px] bg-tile px-2 py-1 font-mono text-[12.5px] whitespace-nowrap"
                >
                  {{ server.last_error }}
                </code>
                <span v-else class="text-mute">{{ t('webui.admin.delivery.not_recorded') }}</span>
              </td>
              <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                {{ server.down_since ? timeAgo(server.down_since, 'long', now) : t('webui.admin.delivery.just_now') }}
              </td>
              <td class="border-b border-line px-2 py-2.5">
                <span class="inline-flex items-center gap-2 font-semibold whitespace-nowrap">
                  <span class="size-2 rounded-full" :class="nextDot(server)" aria-hidden="true" />
                  {{ nextTry(server) }}
                </span>
              </td>
              <td class="border-b border-line px-2 py-1.5 text-right">
                <button
                  type="button"
                  class="inline-flex h-10 shrink-0 items-center justify-center rounded-full border-[1.5px] border-ink px-4 text-small font-semibold whitespace-nowrap disabled:border-edge disabled:text-mute"
                  :aria-label="t('webui.admin.delivery.retry_domain', { domain: server.domain })"
                  :disabled="retried.includes(server.domain) || pendingDomain === server.domain"
                  @click="retry(server)"
                >
                  {{
                    retried.includes(server.domain)
                      ? t('webui.admin.delivery.queued')
                      : t('webui.admin.delivery.retry_now')
                  }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="!data" class="flex flex-col gap-1 pt-2" aria-busy="true">
          <div v-for="n in 5" :key="n" class="h-[56px] rounded-[16px] bg-tile" />
        </div>
        <div v-else-if="!paused.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
          <span class="font-display text-title">{{ t('webui.admin.delivery.empty_title') }}</span>
          <span class="text-body text-mute">{{ t('webui.admin.delivery.empty_body') }}</span>
        </div>
      </div>
      <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
        <span class="flex-1 text-small text-mute">
          {{ t('webui.admin.delivery.page', { page: formatCount(page) }) }}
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
    </section>
  </div>
</template>
