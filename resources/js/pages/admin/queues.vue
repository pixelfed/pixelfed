<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useClearFailedJobs, useQueues, useRetryAllFailedJobs, useRetryFailedJob } from '@/composables/useAdminSystem'
import { getErrorMessage } from '@/lib/http'
import type { AdminFailedJob, AdminQueue } from '@/types/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, pluralize, timeAgo } from '@/utils/format'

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
    return 'Nothing failed'
  }
  const queues = failedQueues.value
  if (queues.length === 1) {
    return `All in the ${queues[0].name} queue`
  }
  return `Across ${queues.length} queues`
})

const workersLine = computed(() => {
  const w = data.value?.workers
  if (!w) {
    return ''
  }
  if (!w.horizon) {
    return 'Horizon is not installed'
  }
  switch (w.status) {
    case 'stopped':
      return 'Horizon is not running'
    case 'paused':
      return 'Horizon is paused'
    case 'running':
      return `${pluralize(w.supervisors, 'supervisor', 'supervisors')} · ${w.paused ? `${w.paused} paused` : 'all running'}`
    default:
      return 'Could not reach Horizon'
  }
})

const workersBad = computed(() => {
  const w = data.value?.workers
  return !!w && w.horizon && w.status !== 'running'
})

const maxWait = computed(() => Math.max(60, ...(data.value?.queues ?? []).map((q) => q.wait ?? 0)))

function waitLabel(queue: AdminQueue): string {
  if (queue.state === 'failing') {
    return 'Failing'
  }
  if (queue.wait === null) {
    return queue.waiting ? 'Unknown' : 'None'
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
    onSuccess: () => showNotice(`${shortName(job.job)} is back in the ${job.queue} queue.`),
    onError: (failure) => showNotice(getErrorMessage(failure, 'The job could not be retried.')),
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
            ? `${formatCount(result.retried)} jobs are going back in their queues. This runs in the background.`
            : `${pluralize(result.retried, 'job is', 'jobs are')} back in their queues.`,
        )
      },
      onError: (failure) => (confirmError.value = getErrorMessage(failure, 'The jobs could not be retried.')),
    })
  } else if (confirming.value === 'clear') {
    clearAll.mutate(queueFilter.value, {
      onSuccess: (result) => {
        confirming.value = null
        page.value = 1
        showNotice(`${pluralize(result.deleted, 'failed job', 'failed jobs')} cleared.`)
      },
      onError: (failure) => (confirmError.value = getErrorMessage(failure, 'The jobs could not be cleared.')),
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

const scopeLabel = computed(() => (queueFilter.value ? `in the ${queueFilter.value} queue` : ''))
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
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Queues</h1>
        <p class="text-body-lg text-ink-soft">Background jobs, workers and anything that failed</p>
      </div>
      <template v-if="session?.is_admin">
        <a :href="session.links.horizon" :class="secondaryButton">Open Horizon</a>
        <a :href="session.links.pulse" :class="secondaryButton">Open Pulse</a>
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
      <p class="text-body-lg font-semibold">Queues could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>

    <div v-else class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!data">
      <template v-if="data">
        <section
          aria-label="Throughput"
          class="col-span-2 flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-ink p-[22px] text-bg sm:rounded-[32px] sm:p-7"
        >
          <span class="text-small font-semibold opacity-75">Jobs a minute</span>
          <span
            class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[56px]"
          >
            {{ data.per_minute === null ? 'Off' : formatCount(data.per_minute) }}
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
            <span>60 minutes ago</span>
            <span>Now</span>
          </div>
        </section>
        <section
          aria-label="Failed this hour"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">Failed this hour</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            :class="data.failed_hour ? 'text-like' : ''"
          >
            {{ formatCount(data.failed_hour) }}
          </span>
          <span class="text-small text-ink-soft">{{ failedLine }}</span>
        </section>
        <section aria-label="Workers" class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Workers</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            :class="workersBad ? 'text-like' : ''"
          >
            {{
              data.workers.status === 'running'
                ? formatCount(data.workers.processes)
                : data.workers.horizon
                  ? 'Off'
                  : 'None'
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
      <h2 id="qu-list" class="text-title">Queues</h2>
      <div v-if="!data" class="flex flex-col gap-1" aria-busy="true">
        <div v-for="n in 6" :key="n" class="h-[48px] rounded-[16px] bg-tile" />
      </div>
      <div v-else class="relative overflow-x-auto">
        <table class="w-full min-w-[640px] border-collapse text-[14px]">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">Queue</th>
              <th class="border-b border-line px-2 py-3 text-right">Waiting</th>
              <th class="border-b border-line px-2 py-3 text-right">A minute</th>
              <th class="border-b border-line px-2 py-3">Longest wait</th>
              <th class="w-[30%] border-b border-line px-2 py-3">Load</th>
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
          Failed jobs
          <span v-if="data?.failed_total" class="text-mute tabular-nums">{{ formatCount(data.failed_total) }}</span>
        </h2>
        <button type="button" :class="secondaryButton" :disabled="busy || !failed.length" @click="confirming = 'retry'">
          Retry all
        </button>
        <button
          type="button"
          class="h-touch rounded-full px-3 text-[15px] font-semibold text-like disabled:opacity-40"
          :disabled="busy || !failed.length"
          @click="confirming = 'clear'"
        >
          Clear all
        </button>
      </div>

      <div
        v-if="failedQueues.length > 1 || queueFilter"
        role="group"
        aria-label="Filter failed jobs"
        class="flex flex-wrap gap-2"
      >
        <button
          type="button"
          :aria-pressed="!queueFilter"
          class="inline-flex h-9 items-center rounded-full px-3.5 text-caption font-semibold"
          :class="!queueFilter ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft'"
          @click="filterQueue(null)"
        >
          All queues
        </button>
        <button
          v-for="q in failedQueues"
          :key="q.name"
          type="button"
          :aria-pressed="queueFilter === q.name"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-caption font-semibold"
          :class="queueFilter === q.name ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft'"
          @click="filterQueue(q.name)"
        >
          {{ q.name }}
          <span class="tabular-nums opacity-70">{{ formatCount(q.count) }}</span>
        </button>
      </div>

      <ul v-if="failed.length" class="m-0 flex list-none flex-col gap-2 p-0" aria-label="Failed jobs">
        <li v-for="job in failed" :key="job.id" class="flex flex-col gap-2 rounded-[20px] bg-tile px-4 py-3.5">
          <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5">
            <span class="flex min-w-0 flex-[1_1_320px] flex-col gap-0.5">
              <code class="truncate font-mono text-[13px] font-semibold">{{ job.job }}</code>
              <span class="text-small break-words text-ink-soft">{{ job.error }}</span>
            </span>
            <span class="text-caption whitespace-nowrap text-mute">
              {{ job.queue }}
              <template v-if="job.attempts">· {{ pluralize(job.attempts, 'try', 'tries') }}</template>
              · {{ timeAgo(job.failed_at) }}
            </span>
            <button
              type="button"
              class="h-9 rounded-full px-3 text-caption font-semibold text-ink-soft"
              :aria-expanded="open.has(job.id)"
              :aria-label="`${open.has(job.id) ? 'Hide' : 'Show'} details for ${job.job}`"
              @click="toggle(job)"
            >
              {{ open.has(job.id) ? 'Hide' : 'Details' }}
            </button>
            <button
              type="button"
              class="h-9 rounded-full bg-surface px-4 text-caption font-semibold disabled:opacity-40"
              :aria-label="`Retry ${job.job}`"
              :disabled="busy || !job.uuid"
              @click="retry(job)"
            >
              {{ retrying === job.id ? 'Retrying' : 'Retry' }}
            </button>
          </div>
          <pre
            v-if="open.has(job.id)"
            class="m-0 max-h-[320px] overflow-auto rounded-[12px] bg-surface p-3 font-mono text-[12px] leading-[1.5] whitespace-pre-wrap text-ink-soft"
            >{{ job.trace }}</pre>
        </li>
      </ul>
      <p v-else-if="data" class="m-0 rounded-[24px] bg-tile px-5 py-6 text-body text-mute">
        Nothing failed{{ queueFilter ? ` in the ${queueFilter} queue` : '' }}. Retried jobs are back in their queues.
      </p>

      <div v-if="page > 1 || data?.failed.meta.has_more" class="flex flex-wrap items-center gap-2.5">
        <span class="flex-1 text-small text-mute">Page {{ formatCount(page) }}</span>
        <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="page -= 1">Previous</button>
        <button type="button" :class="secondaryButton" :disabled="!data?.failed.meta.has_more" @click="page += 1">
          Next
        </button>
      </div>
    </section>

    <ConfirmModal
      v-if="confirming"
      :title="confirming === 'retry' ? 'Retry failed jobs' : 'Clear failed jobs'"
      :body="
        confirming === 'retry'
          ? `${pluralize(totalInScope, 'failed job goes', 'failed jobs go')} back ${scopeLabel || 'in their queues'}. If the problem is not fixed they fail again.`
          : `${pluralize(totalInScope, 'failed job is', 'failed jobs are')} deleted${queueFilter ? ` from the ${queueFilter} queue` : ''}. They can't be retried after this.`
      "
      :confirm-label="confirming === 'retry' ? 'Retry all' : 'Clear all'"
      pending-label="Working"
      :tone="confirming === 'clear' ? 'danger' : 'default'"
      :pending="retryAll.isPending.value || clearAll.isPending.value"
      :error="confirmError"
      @confirm="confirm"
      @close="confirming = null"
    />
  </div>
</template>
