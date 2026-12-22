<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useClearFailedJobs, useQueues, useRetryAllFailedJobs, useRetryFailedJob } from '@/composables/useAdminSystem'
import { getErrorMessage } from '@/lib/http'
import type { AdminFailedJob, AdminQueue } from '@/types/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const { session } = useAdminSession()
const page = ref(1)
const queueFilter = ref<string | null>(null)
const list = useQueues(page, queueFilter)
const retryOne = useRetryFailedJob()
const retryAll = useRetryAllFailedJobs()
const clearAll = useClearFailedJobs()

const notice = ref('')
const open = ref<Set<string>>(new Set())
const confirming = ref<'retry' | 'clear' | null>(null)
const confirmError = ref('')
const retrying = ref<string | null>(null)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => list.data.value)
const series = computed(() => data.value?.series ?? [])
const failed = computed(() => data.value?.failed.data ?? [])
const failedQueues = computed(() =>
  Object.entries(data.value?.failed_queues ?? {})
    .toSorted((a, b) => b[1] - a[1])
    .map(([name, count]) => ({ name, count })),
)
const busy = computed(() => retryOne.isPending.value || retryAll.isPending.value || clearAll.isPending.value)

const bars = computed(() => {
  const max = Math.max(1, ...series.value.map((m) => m.done + m.failed))
  return series.value.map((m, i) => ({
    key: m.at,
    done: m.done ? Math.max(3, Math.round((m.done / max) * 100)) : 0,
    failed: m.failed ? Math.max(3, Math.round((m.failed / max) * 100)) : 0,
    last: i === series.value.length - 1,
  }))
})

const failedLine = computed(() => {
  const d = data.value
  if (!d || !d.failed_hour) {
    return t('webui.admin.queues.failed_none')
  }
  const queues = failedQueues.value
  if (queues.length === 1) {
    return t('webui.admin.queues.failed_one_queue', { queue: queues[0].name })
  }
  return t('webui.admin.queues.failed_across', { count: queues.length })
})

const workersLine = computed(() => {
  const w = data.value?.workers
  if (!w) {
    return ''
  }
  if (!w.horizon) {
    return t('webui.admin.queues.workers_missing')
  }
  switch (w.status) {
    case 'stopped':
      return t('webui.admin.queues.workers_stopped')
    case 'paused':
      return t('webui.admin.queues.workers_paused')
    case 'running':
      return w.paused
        ? t(
            'webui.admin.queues.workers_supervisors_paused',
            { count: formatCount(w.supervisors), paused: w.paused },
            w.supervisors,
          )
        : t('webui.admin.queues.workers_supervisors', { count: formatCount(w.supervisors) }, w.supervisors)
    default:
      return t('webui.admin.queues.workers_unreachable')
  }
})

const workersBad = computed(() => {
  const w = data.value?.workers
  return !!w && w.horizon && w.status !== 'running'
})

const maxWait = computed(() => Math.max(60, ...(data.value?.queues ?? []).map((q) => q.wait ?? 0)))

function waitLabel(queue: AdminQueue): string {
  if (queue.state === 'failing') {
    return t('webui.admin.queues.wait_failing')
  }
  if (queue.wait === null) {
    return queue.waiting ? t('webui.admin.queues.wait_unknown') : t('webui.common.none')
  }
  const seconds = queue.wait
  if (seconds < 60) {
    return `${seconds}s`
  }
  const minutes = Math.floor(seconds / 60)
  if (minutes < 60) {
    return `${minutes}m ${seconds % 60}s`
  }
  return `${Math.floor(minutes / 60)}h ${minutes % 60}m`
}

function load(queue: AdminQueue): number {
  if (queue.state === 'failing') {
    return 100
  }
  return Math.min(100, Math.round(((queue.wait ?? 0) / maxWait.value) * 100))
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function toggle(job: AdminFailedJob) {
  const next = new Set(open.value)
  if (next.has(job.id)) {
    next.delete(job.id)
  } else {
    next.add(job.id)
  }
  open.value = next
}

function retry(job: AdminFailedJob) {
  if (!job.uuid) {
    return
  }
  retrying.value = job.id
  retryOne.mutate(job.uuid, {
    onSuccess: () => showNotice(t('webui.admin.queues.notice_retried', { job: shortName(job.job), queue: job.queue })),
    onError: (failure) => showNotice(getErrorMessage(failure, t('webui.admin.queues.retry_failed'))),
    onSettled: () => (retrying.value = null),
  })
}

function confirm() {
  confirmError.value = ''
  if (confirming.value === 'retry') {
    retryAll.mutate(queueFilter.value, {
      onSuccess: (result) => {
        confirming.value = null
        showNotice(
          result.queued
            ? t('webui.admin.queues.notice_retry_background', { count: formatCount(result.retried) })
            : t('webui.admin.queues.notice_retried_all', { count: formatCount(result.retried) }, result.retried),
        )
      },
      onError: (failure) => (confirmError.value = getErrorMessage(failure, t('webui.admin.queues.retry_all_failed'))),
    })
  } else if (confirming.value === 'clear') {
    clearAll.mutate(queueFilter.value, {
      onSuccess: (result) => {
        confirming.value = null
        page.value = 1
        showNotice(t('webui.admin.queues.notice_cleared', { count: formatCount(result.deleted) }, result.deleted))
      },
      onError: (failure) => (confirmError.value = getErrorMessage(failure, t('webui.admin.queues.clear_failed'))),
    })
  }
}

function filterQueue(name: string | null) {
  queueFilter.value = queueFilter.value === name ? null : name
  page.value = 1
}

function shortName(name: string): string {
  return name.split('\\').pop() ?? name
}

const totalInScope = computed(() =>
  queueFilter.value
    ? (data.value?.failed_queues[queueFilter.value] ?? failed.value.length)
    : (data.value?.failed_total ?? 0),
)

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-4">
      <div class="flex flex-[1_1_420px] flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.queues.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.queues.subtitle') }}</p>
      </div>
      <template v-if="session?.is_admin">
        <a :href="session.links.horizon" :class="secondaryButton">{{ t('webui.admin.queues.open_horizon') }}</a>
        <a :href="session.links.pulse" :class="secondaryButton">{{ t('webui.admin.queues.open_pulse') }}</a>
      </template>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.queues.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!data">
      <template v-if="data">
        <section
          :aria-label="t('webui.admin.queues.throughput_label')"
          class="col-span-2 flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-ink p-[22px] text-bg sm:rounded-[32px] sm:p-7"
        >
          <span class="text-small font-semibold opacity-75">{{ t('webui.admin.queues.throughput_title') }}</span>
          <span
            class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[56px]"
          >
            {{ data.per_minute === null ? t('webui.common.off') : formatCount(data.per_minute) }}
          </span>
          <div class="mt-3 flex h-[80px] items-end gap-[3px]" aria-hidden="true">
            <span v-for="bar in bars" :key="bar.key" class="flex h-full flex-1 flex-col justify-end gap-[2px]">
              <span v-if="bar.failed" class="w-full rounded-[2px] bg-like" :style="{ height: `${bar.failed}%` }" />
              <span
                class="w-full rounded-[2px]"
                :class="bar.last ? 'bg-bg' : 'bg-bg/35'"
                :style="{ height: `${bar.done}%` }"
              />
            </span>
          </div>
          <div class="flex justify-between text-caption opacity-60">
            <span>{{ t('webui.admin.queues.throughput_start') }}</span>
            <span>{{ t('webui.admin.queues.throughput_now') }}</span>
          </div>
        </section>
        <section
          :aria-label="t('webui.admin.queues.failed_title')"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.queues.failed_title') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            :class="data.failed_hour ? 'text-like' : ''"
          >
            {{ formatCount(data.failed_hour) }}
          </span>
          <span class="text-small text-ink-soft">{{ failedLine }}</span>
        </section>
        <section
          :aria-label="t('webui.admin.queues.workers_title')"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.queues.workers_title') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            :class="workersBad ? 'text-like' : ''"
          >
            {{
              data.workers.status === 'running'
                ? formatCount(data.workers.processes)
                : data.workers.horizon
                  ? t('webui.common.off')
                  : t('webui.common.none')
            }}
          </span>
          <span class="text-small" :class="workersBad ? 'font-semibold text-like' : 'text-ink-soft'">
            {{ workersLine }}
          </span>
        </section>
      </template>
      <template v-else>
        <div class="col-span-2 h-[230px] rounded-[32px] bg-tile" />
        <div v-for="n in 2" :key="n" class="h-[230px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <section aria-labelledby="qu-list" class="flex flex-col gap-2">
      <h2 id="qu-list" class="text-title">{{ t('webui.admin.queues.title') }}</h2>
      <div v-if="!data" class="flex flex-col gap-1" aria-busy="true">
        <div v-for="n in 6" :key="n" class="h-[48px] rounded-[16px] bg-tile" />
      </div>
      <div v-else class="relative overflow-x-auto">
        <table class="w-full min-w-[640px] border-collapse text-[14px]">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.queues.column_queue') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.queues.column_waiting') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.queues.column_per_minute') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.queues.column_wait') }}</th>
              <th class="w-[30%] border-b border-line px-2 py-3">{{ t('webui.admin.queues.column_load') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="queue in data.queues" :key="queue.name">
              <td class="border-b border-line px-2 py-2.5">
                <span class="inline-flex items-center gap-2 font-semibold">
                  <span
                    class="size-2 rounded-full"
                    :class="queue.state === 'ok' ? 'bg-faint' : queue.state === 'failing' ? 'bg-like' : 'bg-accent'"
                    aria-hidden="true"
                  />
                  {{ queue.name }}
                </span>
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ formatCount(queue.waiting) }}</td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                {{ formatCount(queue.per_minute) }}
              </td>
              <td
                class="border-b border-line px-2 py-2.5 whitespace-nowrap"
                :class="
                  queue.state === 'failing'
                    ? 'font-semibold text-like'
                    : queue.state === 'slow'
                      ? 'font-semibold'
                      : 'text-ink-soft'
                "
              >
                {{ waitLabel(queue) }}
              </td>
              <td class="border-b border-line px-2 py-2.5">
                <span class="block h-2 overflow-hidden rounded-full bg-tile" aria-hidden="true">
                  <span
                    class="block h-full rounded-full"
                    :class="queue.state === 'failing' ? 'bg-like' : queue.state === 'slow' ? 'bg-ink' : 'bg-mute'"
                    :style="{ width: `${Math.max(queue.waiting ? 2 : 0, load(queue))}%` }"
                  />
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section aria-labelledby="qu-failed" class="flex flex-col gap-3">
      <div class="flex flex-wrap items-center gap-2.5">
        <h2 id="qu-failed" class="flex-1 text-title">
          {{ t('webui.admin.queues.failed_jobs') }}
          <span v-if="data?.failed_total" class="text-mute tabular-nums">{{ formatCount(data.failed_total) }}</span>
        </h2>
        <button type="button" :class="secondaryButton" :disabled="busy || !failed.length" @click="confirming = 'retry'">
          {{ t('webui.admin.queues.retry_all') }}
        </button>
        <button
          type="button"
          class="h-touch rounded-full px-3 text-[15px] font-semibold text-like disabled:opacity-40"
          :disabled="busy || !failed.length"
          @click="confirming = 'clear'"
        >
          {{ t('webui.admin.queues.clear_all') }}
        </button>
      </div>

      <div
        v-if="failedQueues.length > 1 || queueFilter"
        role="group"
        :aria-label="t('webui.admin.queues.filter_label')"
        class="flex flex-wrap gap-2"
      >
        <button
          type="button"
          :aria-pressed="!queueFilter"
          class="inline-flex h-9 items-center rounded-full px-3.5 text-caption font-semibold"
          :class="!queueFilter ? 'bg-ink text-bg' : 'border border-edge text-ink-soft'"
          @click="filterQueue(null)"
        >
          {{ t('webui.admin.queues.all_queues') }}
        </button>
        <button
          v-for="q in failedQueues"
          :key="q.name"
          type="button"
          :aria-pressed="queueFilter === q.name"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-caption font-semibold"
          :class="queueFilter === q.name ? 'bg-ink text-bg' : 'border border-edge text-ink-soft'"
          @click="filterQueue(q.name)"
        >
          {{ q.name }}
          <span class="tabular-nums opacity-70">{{ formatCount(q.count) }}</span>
        </button>
      </div>

      <ul
        v-if="failed.length"
        class="m-0 flex list-none flex-col gap-2 p-0"
        :aria-label="t('webui.admin.queues.failed_jobs')"
      >
        <li v-for="job in failed" :key="job.id" class="flex flex-col gap-2 rounded-[20px] bg-tile px-4 py-3.5">
          <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5">
            <span class="flex min-w-0 flex-[1_1_320px] flex-col gap-0.5">
              <code class="truncate font-mono text-[13px] font-semibold">{{ job.job }}</code>
              <span class="text-small break-words text-ink-soft">{{ job.error }}</span>
            </span>
            <span class="text-caption whitespace-nowrap text-mute">
              {{ job.queue }}
              <template v-if="job.attempts">
                · {{ t('webui.admin.queues.try_count', { count: formatCount(job.attempts) }, job.attempts) }}
              </template>
              · {{ timeAgo(job.failed_at) }}
            </span>
            <button
              type="button"
              class="h-9 rounded-full px-3 text-caption font-semibold text-ink-soft"
              :aria-expanded="open.has(job.id)"
              :aria-label="
                open.has(job.id)
                  ? t('webui.admin.queues.hide_details_for', { job: job.job })
                  : t('webui.admin.queues.show_details_for', { job: job.job })
              "
              @click="toggle(job)"
            >
              {{ open.has(job.id) ? t('webui.common.hide') : t('webui.admin.queues.details') }}
            </button>
            <button
              type="button"
              class="h-9 rounded-full bg-surface px-4 text-caption font-semibold disabled:opacity-40"
              :aria-label="t('webui.admin.queues.retry_job', { job: job.job })"
              :disabled="busy || !job.uuid"
              @click="retry(job)"
            >
              {{ retrying === job.id ? t('webui.admin.queues.retrying') : t('webui.admin.queues.retry') }}
            </button>
          </div>
          <pre
            v-if="open.has(job.id)"
            class="m-0 max-h-[320px] overflow-auto rounded-[12px] bg-surface p-3 font-mono text-[12px] leading-[1.5] whitespace-pre-wrap text-ink-soft"
            >{{ job.trace }}</pre>
        </li>
      </ul>
      <p v-else-if="data" class="m-0 rounded-[24px] bg-tile px-5 py-6 text-body text-mute">
        {{
          queueFilter
            ? t('webui.admin.queues.empty_failed_queue', { queue: queueFilter })
            : t('webui.admin.queues.empty_failed')
        }}
      </p>

      <div v-if="page > 1 || data?.failed.meta.has_more" class="flex flex-wrap items-center gap-2.5">
        <span class="flex-1 text-small text-mute">{{ t('webui.admin.queues.page', { page: formatCount(page) }) }}</span>
        <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="page -= 1">
          {{ t('webui.common.previous') }}
        </button>
        <button type="button" :class="secondaryButton" :disabled="!data?.failed.meta.has_more" @click="page += 1">
          {{ t('webui.common.next') }}
        </button>
      </div>
    </section>

    <ConfirmModal
      v-if="confirming"
      :title="confirming === 'retry' ? t('webui.admin.queues.retry_title') : t('webui.admin.queues.clear_title')"
      :body="
        confirming === 'retry'
          ? queueFilter
            ? t(
                'webui.admin.queues.retry_body_queue',
                { count: formatCount(totalInScope), queue: queueFilter },
                totalInScope,
              )
            : t('webui.admin.queues.retry_body', { count: formatCount(totalInScope) }, totalInScope)
          : queueFilter
            ? t(
                'webui.admin.queues.clear_body_queue',
                { count: formatCount(totalInScope), queue: queueFilter },
                totalInScope,
              )
            : t('webui.admin.queues.clear_body', { count: formatCount(totalInScope) }, totalInScope)
      "
      :confirm-label="confirming === 'retry' ? t('webui.admin.queues.retry_all') : t('webui.admin.queues.clear_all')"
      :pending-label="t('webui.admin.queues.working')"
      :tone="confirming === 'clear' ? 'danger' : 'default'"
      :pending="retryAll.isPending.value || clearAll.isPending.value"
      :error="confirmError"
      @confirm="confirm"
      @close="confirming = null"
    />
  </div>
</template>
