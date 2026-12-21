<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import OnboardingTemplatesModal from '@/components/admin/OnboardingTemplatesModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import {
  useApplication,
  useApplications,
  useApproveApplication,
  useAskApplicant,
  useOnboardingTemplates,
  usePrefetchApplication,
  useRejectApplication,
} from '@/composables/useAdminSignups'
import { openModalCount } from '@/composables/useModalStack'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { Application, ApplicationDetail, ApplicationStatus } from '@/types/admin'
import { applicationInTab, compactNumber, formatWait } from '@/utils/admin'
import { textareaClass, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const STATUSES: ApplicationStatus[] = ['open', 'asked', 'decided', 'unverified']
const TONES = [
  'bg-[#b8c4bb]',
  'bg-[#d6dde3]',
  'bg-[#9fb4c7]',
  'bg-[#e8c9a0]',
  'bg-[#f0e6d8]',
  'bg-[#c9d3cf]',
  'bg-[#e3d5c2]',
]
const ASK_MAX = 3000
const NEXT_LIMIT = 5

const route = useRoute()
const router = useRouter()
const templatesOpen = ref(route.query.templates === '1')

function closeTemplates() {
  templatesOpen.value = false
  if (route.query.templates) {
    const url = new URL(window.location.href)
    url.searchParams.delete('templates')
    window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
  }
}
const { session } = useAdminSession()

const status = computed<ApplicationStatus>({
  get: () => {
    const value = route.query.status
    return typeof value === 'string' && STATUSES.includes(value as ApplicationStatus)
      ? (value as ApplicationStatus)
      : 'open'
  },
  set: (value) => router.replace({ query: value === 'open' ? {} : { status: value } }),
})

const list = useApplications(status)
const approve = useApproveApplication()
const reject = useRejectApplication()
const ask = useAskApplicant()
const prefetch = usePrefetchApplication()

const rows = computed<Application[]>(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const stats = computed(() => list.data.value?.pages[0]?.stats ?? null)
const requestedId = computed(() => (typeof route.query.id === 'string' ? route.query.id : null))
const selectedId = computed(() => requestedId.value ?? rows.value[0]?.id ?? null)
const detail = useApplication(selectedId)

const asking = ref(false)
const question = ref('')
const askEl = ref<HTMLTextAreaElement | null>(null)
const rejecting = ref(false)
const notify = ref(true)
const actionError = ref('')
const rejectError = ref('')
const notice = ref('')
const showAllNext = ref(false)
const tally = ref({ approved: 0, rejected: 0 })
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const templates = useOnboardingTemplates(asking)

const current = computed<Application | ApplicationDetail | null>(() => {
  const id = selectedId.value
  if (!id) {
    return null
  }
  if (detail.data.value?.id === id) {
    return detail.data.value
  }
  return rows.value.find((row) => row.id === id) ?? null
})

const full = computed<ApplicationDetail | null>(() =>
  detail.data.value && detail.data.value.id === selectedId.value ? detail.data.value : null,
)

const index = computed(() => rows.value.findIndex((row) => row.id === selectedId.value))

const tabTotal = computed(() => {
  const s = stats.value
  if (!s) {
    return rows.value.length
  }
  return status.value === 'open'
    ? s.open
    : status.value === 'asked'
      ? s.asked
      : status.value === 'unverified'
        ? s.unverified
        : rows.value.length
})

const actionable = computed(() => {
  const app = current.value
  return !!app && app.email_verified && ['waiting', 'replied', 'asked'].includes(app.state)
})

const approvable = computed(() => actionable.value && !!current.value?.username)

const pending = computed(() => approve.isPending.value || reject.isPending.value || ask.isPending.value)

const tabs = computed(() => {
  const s = stats.value
  return [
    {
      key: 'open' as const,
      label: s
        ? t('webui.admin.onboarding.tab_waiting_count', { count: compactNumber(s.open) })
        : t('webui.admin.onboarding.tab_waiting'),
    },
    {
      key: 'asked' as const,
      label: s?.asked
        ? t('webui.admin.onboarding.tab_asked_count', { count: compactNumber(s.asked) })
        : t('webui.admin.onboarding.tab_asked'),
    },
    { key: 'decided' as const, label: t('webui.admin.onboarding.tab_decided') },
    {
      key: 'unverified' as const,
      label: s?.unverified
        ? t('webui.admin.onboarding.tab_unverified_count', { count: compactNumber(s.unverified) })
        : t('webui.admin.onboarding.tab_unverified'),
    },
  ]
})

const summary = computed(() => {
  const s = stats.value
  if (!s) {
    return t('webui.admin.onboarding.summary_none', { domain: appConfig.domain })
  }
  if (!s.open) {
    return t('webui.admin.onboarding.summary_empty')
  }
  return t('webui.admin.onboarding.summary_waiting', { count: formatCount(s.open), domain: appConfig.domain }, s.open)
})

const kicker = computed(() => {
  const app = current.value
  if (!app) {
    return ''
  }
  if (app.state === 'approved' || app.state === 'rejected') {
    return app.state === 'approved' ? t('webui.admin.onboarding.approved') : t('webui.admin.onboarding.rejected')
  }
  if (app.state === 'unverified') {
    return t('webui.admin.onboarding.kicker_unverified')
  }
  if (index.value >= 0 && status.value !== 'decided') {
    return t(
      status.value === 'asked'
        ? 'webui.admin.onboarding.kicker_asked_of'
        : 'webui.admin.onboarding.kicker_application_of',
      { index: formatCount(index.value + 1), total: formatCount(Math.max(tabTotal.value, index.value + 1)) },
    )
  }
  return app.state === 'asked'
    ? t('webui.admin.onboarding.kicker_asked')
    : app.state === 'replied'
      ? t('webui.admin.onboarding.kicker_replied')
      : t('webui.admin.onboarding.kicker_application')
})

const facts = computed(() => {
  const app = full.value
  const loading = !app
  const out = [
    { label: t('webui.common.country'), value: loading ? '' : app.country || t('webui.admin.onboarding.unknown') },
    {
      label: t('webui.admin.onboarding.fact_network'),
      value: loading ? '' : app.network || t('webui.admin.onboarding.unknown'),
    },
    {
      label: t('webui.common.email'),
      value: current.value?.email_verified ? t('webui.common.verified') : t('webui.admin.onboarding.fact_not_yet'),
    },
  ]
  if (app?.invited_by) {
    out.push({ label: t('webui.admin.onboarding.fact_invited_by'), value: `@${app.invited_by}` })
  }
  return out
})

const decidedLine = computed(() => {
  const app = full.value
  if (!app || (app.state !== 'approved' && app.state !== 'rejected')) {
    return ''
  }
  const when = app.decided_at ? timeAgo(app.decided_at) : ''
  const approved = app.state === 'approved'
  if (app.decided_by && when) {
    return t(approved ? 'webui.admin.onboarding.approved_by_time' : 'webui.admin.onboarding.rejected_by_time', {
      name: app.decided_by,
      time: when,
    })
  }
  if (app.decided_by) {
    return t(approved ? 'webui.admin.onboarding.approved_by' : 'webui.admin.onboarding.rejected_by', {
      name: app.decided_by,
    })
  }
  if (when) {
    return t(approved ? 'webui.admin.onboarding.approved_time' : 'webui.admin.onboarding.rejected_time', {
      time: when,
    })
  }
  return approved ? t('webui.admin.onboarding.approved') : t('webui.admin.onboarding.rejected')
})

const upNext = computed(() => rows.value.filter((row) => row.id !== selectedId.value))
const visibleNext = computed(() => (showAllNext.value ? upNext.value : upNext.value.slice(0, NEXT_LIMIT)))

const nextTitle = computed(
  () =>
    ({
      open: t('webui.admin.onboarding.next_open'),
      asked: t('webui.admin.onboarding.next_asked'),
      decided: t('webui.admin.onboarding.next_decided'),
      unverified: t('webui.admin.onboarding.next_unverified'),
    })[status.value],
)

const emptyCopy = computed(() => {
  const { approved, rejected } = tally.value
  switch (status.value) {
    case 'open':
      return {
        title: t('webui.admin.onboarding.empty_open_title'),
        body:
          approved + rejected > 0
            ? t('webui.admin.onboarding.empty_open_tally', {
                approved: formatCount(approved),
                rejected: formatCount(rejected),
              })
            : t('webui.admin.onboarding.empty_open_body'),
      }
    case 'asked':
      return {
        title: t('webui.admin.onboarding.empty_asked_title'),
        body: t('webui.admin.onboarding.empty_asked_body'),
      }
    case 'decided':
      return {
        title: t('webui.admin.onboarding.empty_decided_title'),
        body: t('webui.admin.onboarding.empty_decided_body'),
      }
    default:
      return {
        title: t('webui.admin.onboarding.empty_unverified_title'),
        body: t('webui.admin.onboarding.empty_unverified_body'),
      }
  }
})

const month = computed(() => {
  const s = stats.value
  return [
    { label: t('webui.admin.onboarding.month_approved'), value: s ? compactNumber(s.approved_month) : '' },
    { label: t('webui.admin.onboarding.month_rejected'), value: s ? compactNumber(s.rejected_month) : '' },
    { label: t('webui.admin.onboarding.month_wait'), value: s ? formatWait(s.average_wait) : '' },
  ]
})

const remaining = computed(() => ASK_MAX - question.value.length)

function tone(name: string): string {
  let hash = 0
  for (const char of name) {
    hash = (hash * 31 + char.charCodeAt(0)) >>> 0
  }
  return TONES[hash % TONES.length]
}

function initial(name: string | null): string {
  return ((name ?? '').replace(/[^a-z0-9]/gi, '')[0] ?? '?').toUpperCase()
}

function handle(name: string | null, fallback = t('webui.admin.onboarding.handle_fallback')): string {
  return name ? `@${name}` : fallback
}

function rowLine(row: Application): string {
  if (row.state === 'approved' || row.state === 'rejected') {
    return `${row.state === 'approved' ? t('webui.admin.onboarding.approved') : t('webui.admin.onboarding.rejected')} ${timeAgo(row.decided_at)}`
  }
  return row.answer || t('webui.admin.onboarding.applied_ago', { time: timeAgo(row.created_at) })
}

function select(id: string | null) {
  const query = { ...route.query }
  if (id) {
    query.id = id
  } else {
    delete query.id
  }
  router.replace({ query })
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function neighbour(id: string): string | null {
  const at = rows.value.findIndex((row) => row.id === id)
  if (at < 0) {
    return null
  }
  return rows.value[at + 1]?.id ?? rows.value[at - 1]?.id ?? null
}

function advance(result: ApplicationDetail, next: string | null) {
  if (applicationInTab(status.value, result)) {
    return
  }
  if (requestedId.value) {
    select(next)
  }
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

function runApprove() {
  const app = current.value
  if (!app || !approvable.value || pending.value) {
    return
  }
  actionError.value = ''
  const next = neighbour(app.id)
  approve.mutate(app.id, {
    onSuccess: (result) => {
      tally.value.approved++
      asking.value = false
      showNotice(t('webui.admin.onboarding.notice_approved', { who: handle(result.username) }))
      advance(result, next)
    },
    onError: (error) => {
      actionError.value = getErrorMessage(error, t('webui.admin.onboarding.approve_failed'))
    },
  })
}

function startReject() {
  if (!actionable.value || pending.value) {
    return
  }
  notify.value = true
  rejectError.value = ''
  rejecting.value = true
}

function runReject() {
  const app = current.value
  if (!app) {
    return
  }
  rejectError.value = ''
  const next = neighbour(app.id)
  reject.mutate(
    { id: app.id, notify: notify.value },
    {
      onSuccess: (result) => {
        tally.value.rejected++
        rejecting.value = false
        asking.value = false
        showNotice(t('webui.admin.onboarding.notice_rejected', { who: handle(result.username) }))
        advance(result, next)
      },
      onError: (error) => {
        rejectError.value = getErrorMessage(error, t('webui.admin.onboarding.reject_failed'))
      },
    },
  )
}

function startAsk() {
  if (!actionable.value || pending.value) {
    return
  }
  actionError.value = ''
  asking.value = true
  nextTick(() => askEl.value?.focus())
}

function runAsk() {
  const app = current.value
  const text = question.value.trim()
  if (!app || text.length < 5 || remaining.value < 0 || pending.value) {
    return
  }
  actionError.value = ''
  const next = neighbour(app.id)
  ask.mutate(
    { id: app.id, message: text },
    {
      onSuccess: (result) => {
        asking.value = false
        question.value = ''
        showNotice(t('webui.admin.onboarding.notice_asked', { who: handle(result.username) }))
        advance(result, next)
      },
      onError: (error) => {
        actionError.value = getErrorMessage(error, t('webui.admin.onboarding.ask_failed'))
      },
    },
  )
}

function applyTemplate(content: string) {
  question.value = content
  nextTick(() => askEl.value?.focus())
}

function onKeydown(event: KeyboardEvent) {
  if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.altKey || openModalCount.value > 0) {
    return
  }
  const target = event.target instanceof HTMLElement ? event.target : null
  if (target?.closest('input, textarea, select, [contenteditable="true"], [role="menu"], [role="dialog"]')) {
    return
  }
  if (!actionable.value || asking.value) {
    return
  }
  const key = event.key.toLowerCase()
  if (key === 'a') {
    event.preventDefault()
    runApprove()
  } else if (key === 'q') {
    event.preventDefault()
    startAsk()
  } else if (key === 'r') {
    event.preventDefault()
    startReject()
  }
}

watch(selectedId, () => {
  asking.value = false
  question.value = ''
  actionError.value = ''
})

watch(status, () => {
  showAllNext.value = false
})

watch(
  [selectedId, rows],
  () => {
    const next = upNext.value[0]
    if (next) {
      void prefetch(next.id)
    }
  },
  { immediate: true },
)

onMounted(() => window.addEventListener('keydown', onKeydown))

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.onboarding.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ summary }}</p>
      </div>
      <I18nT
        v-if="actionable"
        keypath="webui.admin.onboarding.keys_hint"
        tag="p"
        scope="global"
        class="hidden items-center gap-2 text-small text-mute lg:flex"
      >
        <template #approve>
          <kbd
            class="inline-flex h-[26px] min-w-[26px] items-center justify-center rounded-[7px] bg-tile px-1.5 font-bold text-ink"
          >
            A
          </kbd>
        </template>
        <template #ask>
          <kbd
            class="inline-flex h-[26px] min-w-[26px] items-center justify-center rounded-[7px] bg-tile px-1.5 font-bold text-ink"
          >
            Q
          </kbd>
        </template>
        <template #reject>
          <kbd
            class="inline-flex h-[26px] min-w-[26px] items-center justify-center rounded-[7px] bg-tile px-1.5 font-bold text-ink"
          >
            R
          </kbd>
        </template>
      </I18nT>
    </div>

    <div class="flex flex-wrap items-center gap-3">
      <div class="relative max-w-full overflow-x-auto [&_[role=tab]]:shrink-0 [&_[role=tab]]:whitespace-nowrap">
        <SegmentedTabs
          v-model="status"
          :options="tabs"
          :label="t('webui.admin.onboarding.status_label')"
          variant="pill"
        />
      </div>
      <p
        v-if="notice"
        role="status"
        class="inline-flex min-h-10 items-center rounded-full bg-tile px-4 py-2 text-body font-semibold"
      >
        {{ notice }}
      </p>
    </div>

    <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.onboarding.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div
        v-if="list.isPending.value"
        class="h-[560px] min-w-0 flex-[2_1_560px] rounded-[36px] bg-tile"
        aria-busy="true"
      />

      <article
        v-else-if="current"
        aria-labelledby="onboarding-name"
        class="flex min-w-0 flex-[2_1_560px] flex-col gap-6 rounded-[36px] bg-tile p-6 sm:p-9"
        :aria-busy="pending"
      >
        <div class="flex flex-wrap justify-between gap-3 text-label text-mute">
          <span>{{ kicker }}</span>
          <span>{{ t('webui.admin.onboarding.applied_ago', { time: timeAgo(current.created_at) }) }}</span>
        </div>

        <div class="flex items-center gap-4 sm:gap-[18px]">
          <span
            class="flex size-16 shrink-0 items-center justify-center rounded-full bg-gray-300 font-display text-[28px] font-extrabold text-[#111113] sm:size-20 sm:text-[34px] dark:bg-gray-700 dark:text-gray-200"
            aria-hidden="true"
          >
            {{ initial(current.username) }}
          </span>
          <div class="flex min-w-0 flex-col gap-1">
            <h2
              id="onboarding-name"
              class="m-0 font-display text-[34px] leading-none font-extrabold tracking-[-0.05em] break-words sm:text-[48px]"
              :class="current.username ? '' : 'text-mute'"
            >
              {{ current.username ?? t('webui.admin.onboarding.no_username') }}
            </h2>
            <span class="truncate text-ink-soft">{{ current.email }}</span>
          </div>
        </div>

        <div class="flex flex-col gap-2">
          <span class="text-label text-mute">{{ t('webui.admin.onboarding.why_label') }}</span>
          <p
            v-if="current.answer"
            class="m-0 font-display text-[22px] leading-[1.25] font-semibold tracking-[-0.02em] break-words whitespace-pre-line sm:text-[28px]"
          >
            {{ current.answer }}
          </p>
          <p v-else class="m-0 text-body-lg text-mute">{{ t('webui.admin.onboarding.no_answer') }}</p>
        </div>

        <dl class="m-0 grid grid-cols-[repeat(auto-fit,minmax(160px,1fr))] gap-2.5">
          <div
            v-for="fact in facts"
            :key="fact.label"
            class="flex flex-col gap-0.5 rounded-[18px] bg-surface px-4 py-3.5"
          >
            <dt class="text-small text-mute">{{ fact.label }}</dt>
            <dd class="m-0 min-h-6 truncate font-semibold">
              <span v-if="fact.value">{{ fact.value }}</span>
              <span v-else class="block h-5 w-24 rounded bg-tile" aria-hidden="true" />
            </dd>
          </div>
        </dl>

        <section
          v-if="full?.thread.length"
          :aria-label="t('webui.admin.onboarding.thread_label')"
          class="flex flex-col gap-2"
        >
          <div
            v-for="entry in full.thread"
            :key="entry.id"
            class="flex flex-col gap-1 rounded-[18px] px-[18px] py-3.5"
            :class="entry.from === 'staff' ? 'bg-surface' : 'border border-edge'"
          >
            <span class="text-small font-semibold text-mute">
              {{
                entry.from === 'staff'
                  ? entry.author
                    ? t('webui.admin.onboarding.thread_asked', { name: entry.author })
                    : t('webui.admin.onboarding.thread_staff_asked')
                  : t('webui.admin.onboarding.thread_replied', {
                      name: handle(current.username, t('webui.admin.onboarding.applicant_fallback')),
                    })
              }}
              · {{ timeAgo(entry.created_at) }}
            </span>
            <p class="m-0 break-words whitespace-pre-line">{{ entry.message }}</p>
          </div>
        </section>

        <p v-if="decidedLine" class="m-0 rounded-[18px] bg-surface px-[18px] py-3.5 font-semibold">{{ decidedLine }}</p>
        <p
          v-else-if="current.state === 'unverified'"
          class="m-0 rounded-[18px] bg-surface px-[18px] py-3.5 text-ink-soft"
        >
          {{ t('webui.admin.onboarding.unverified_note') }}
        </p>

        <form v-if="asking" class="flex flex-col gap-2.5" @submit.prevent="runAsk">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <label for="onboarding-question" class="text-body font-semibold">
              {{ t('webui.admin.onboarding.ask_label', { who: handle(current.username) }) }}
            </label>
            <DropdownMenu
              v-if="templates.data.value?.length"
              :label="t('webui.admin.onboarding.templates_label')"
              :title="t('webui.admin.onboarding.templates_title')"
              :width="280"
            >
              <template #trigger="{ toggle, expanded }">
                <button
                  type="button"
                  :class="textButton"
                  aria-haspopup="menu"
                  :aria-expanded="expanded"
                  @click="toggle"
                >
                  {{ t('webui.admin.onboarding.use_template') }}
                </button>
              </template>
              <DropdownItem
                v-for="template in templates.data.value"
                :key="template.id"
                @select="applyTemplate(template.content)"
              >
                {{ template.name }}
              </DropdownItem>
            </DropdownMenu>
          </div>
          <textarea
            id="onboarding-question"
            ref="askEl"
            v-model="question"
            rows="4"
            :maxlength="ASK_MAX + 100"
            :placeholder="t('webui.admin.onboarding.question_placeholder')"
            :class="textareaClass"
            class="resize-y bg-surface"
            @keydown.esc.stop="asking = false"
          />
          <p class="m-0 text-small text-mute">
            {{ t('webui.admin.onboarding.ask_hint') }}
          </p>
          <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <button
              type="submit"
              class="inline-flex h-12 items-center rounded-full bg-ink px-[22px] font-semibold text-bg disabled:opacity-40"
              :disabled="question.trim().length < 5 || remaining < 0 || pending"
            >
              {{ ask.isPending.value ? t('webui.common.sending') : t('webui.admin.onboarding.send_question') }}
            </button>
            <button type="button" class="h-12 px-3 font-semibold text-accent" @click="asking = false">
              {{ t('webui.common.cancel') }}
            </button>
            <span class="flex-1" />
            <span class="text-small tabular-nums" :class="remaining < 0 ? 'text-like' : 'text-mute'">
              {{
                remaining < 0
                  ? t('webui.admin.onboarding.over', { count: formatCount(-remaining) })
                  : t('webui.admin.onboarding.characters_left', { count: formatCount(remaining) }, remaining)
              }}
            </span>
          </div>
        </form>

        <div v-else-if="actionable" class="flex flex-wrap gap-2.5">
          <button
            type="button"
            class="inline-flex h-14 items-center rounded-full bg-ink px-[30px] text-[17px] font-semibold text-bg disabled:opacity-40"
            :disabled="pending || !approvable"
            aria-keyshortcuts="A"
            @click="runApprove"
          >
            {{ approve.isPending.value ? t('webui.admin.onboarding.approving') : t('webui.common.approve') }}
          </button>
          <button
            type="button"
            class="inline-flex h-14 items-center rounded-full bg-surface px-[26px] text-[17px] font-semibold hover:bg-screen disabled:opacity-40"
            :disabled="pending"
            aria-keyshortcuts="Q"
            @click="startAsk"
          >
            {{ t('webui.admin.onboarding.ask_question') }}
          </button>
          <button
            type="button"
            class="inline-flex h-14 items-center px-5 text-[17px] font-semibold text-accent disabled:opacity-40"
            :disabled="pending"
            aria-keyshortcuts="R"
            @click="startReject"
          >
            {{ t('webui.admin.onboarding.reject') }}
          </button>
        </div>
        <p v-if="actionable && !current.username" class="-mt-3 text-small text-mute">
          {{ t('webui.admin.onboarding.no_username_note') }}
        </p>
        <p v-if="actionError" class="-mt-3 text-small text-like" role="alert">{{ actionError }}</p>
      </article>

      <div
        v-else-if="detail.isError.value"
        class="flex min-w-0 flex-[2_1_560px] flex-col gap-1 rounded-[36px] bg-tile p-9"
      >
        <p class="text-body-lg font-semibold">{{ t('webui.admin.onboarding.detail_failed') }}</p>
        <p class="text-body text-mute">{{ getErrorMessage(detail.error.value) }}</p>
        <button type="button" :class="textButton" class="self-start" @click="select(null)">
          {{ t('webui.admin.onboarding.back_to_list') }}
        </button>
      </div>

      <article
        v-else
        class="flex min-w-0 flex-[2_1_560px] flex-col items-center gap-2.5 rounded-[36px] bg-tile px-9 py-16 text-center"
      >
        <h2 class="m-0 font-display text-[40px] leading-none font-extrabold tracking-[-0.05em] sm:text-[48px]">
          {{ emptyCopy.title }}
        </h2>
        <p class="m-0 text-ink-soft">{{ emptyCopy.body }}</p>
      </article>

      <aside class="flex min-w-0 flex-[1_1_300px] flex-col gap-3.5">
        <section aria-labelledby="onboarding-next" class="flex flex-col rounded-[28px] bg-tile p-[22px]">
          <h2 id="onboarding-next" class="mb-2 text-title">{{ nextTitle }}</h2>
          <template v-if="!list.isPending.value">
            <button
              v-for="row in visibleNext"
              :key="row.id"
              type="button"
              class="-mx-2 flex items-center gap-3 rounded-[16px] border-t border-line px-2 py-2.5 text-left first-of-type:border-t-0 hover:bg-screen"
              @click="select(row.id)"
            >
              <span
                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gray-300 font-bold text-[#111113] dark:bg-gray-700 dark:text-gray-200"
                aria-hidden="true"
              >
                {{ initial(row.username) }}
              </span>
              <span class="flex min-w-0 flex-1 flex-col">
                <span class="truncate font-semibold" :class="row.username ? '' : 'text-mute'">
                  {{ row.username ?? t('webui.admin.onboarding.no_username') }}
                </span>
                <span class="truncate text-small text-mute">{{ rowLine(row) }}</span>
              </span>
              <span
                v-if="row.state === 'replied'"
                class="shrink-0 rounded-full bg-surface px-2.5 py-1 text-caption font-semibold"
              >
                {{ t('webui.admin.onboarding.row_replied') }}
              </span>
            </button>
            <p v-if="!upNext.length" class="border-t border-line py-2.5 text-mute">
              {{ t('webui.admin.onboarding.next_empty') }}
            </p>
            <button
              v-if="upNext.length > NEXT_LIMIT && !showAllNext"
              type="button"
              :class="textButton"
              class="self-start"
              @click="showAllNext = true"
            >
              {{ t('webui.admin.onboarding.show_more_count', { count: formatCount(upNext.length - NEXT_LIMIT) }) }}
            </button>
            <button
              v-else-if="showAllNext && list.hasNextPage.value"
              type="button"
              :class="textButton"
              class="self-start"
              :disabled="list.isFetchingNextPage.value"
              @click="list.fetchNextPage()"
            >
              {{ list.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.load_more') }}
            </button>
          </template>
          <div v-else class="flex flex-col gap-2" aria-busy="true">
            <div v-for="n in 4" :key="n" class="h-[52px] rounded-[16px] bg-screen" />
          </div>
        </section>

        <section
          :aria-label="t('webui.admin.onboarding.month_label')"
          class="grid grid-cols-3 gap-3 rounded-[28px] bg-tile p-[22px]"
        >
          <div v-for="item in month" :key="item.label" class="flex min-w-0 flex-col gap-1">
            <span
              v-if="item.value"
              class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums"
            >
              {{ item.value }}
            </span>
            <span v-else class="block h-[34px] w-12 rounded-lg bg-screen" aria-hidden="true" />
            <span class="text-small text-mute">{{ item.label }}</span>
          </div>
        </section>

        <button type="button" :class="textButton" class="self-start px-1" @click="templatesOpen = true">
          {{ t('webui.admin.onboarding.edit_templates') }}
        </button>
      </aside>
    </div>

    <ConfirmModal
      v-if="rejecting && current"
      :title="t('webui.admin.onboarding.reject_title', { who: handle(current.username) })"
      :body="t('webui.admin.onboarding.reject_body')"
      :confirm-label="t('webui.admin.onboarding.reject')"
      :pending-label="t('webui.admin.onboarding.rejecting')"
      tone="danger"
      :pending="reject.isPending.value"
      :error="rejectError"
      @confirm="runReject"
      @close="rejecting = false"
    >
      <SwitchRow
        v-model="notify"
        :label="t('webui.admin.onboarding.notify_label')"
        :hint="t('webui.admin.onboarding.notify_hint')"
      />
    </ConfirmModal>
    <OnboardingTemplatesModal v-if="templatesOpen" @close="closeTemplates" />
  </div>
</template>
