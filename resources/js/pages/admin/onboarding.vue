<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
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
  useCloseExpiredApplications,
  useOnboardingTemplates,
  usePrefetchApplication,
  useRejectApplication,
} from '@/composables/useAdminSignups'
import { openModalCount } from '@/composables/useModalStack'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { Application, ApplicationDetail, ApplicationState, ApplicationStatus } from '@/types/admin'
import { applicationInTab, compactNumber, formatWait } from '@/utils/admin'
import { textareaClass, textButton } from '@/utils/form'
import { formatCount, pluralize, timeAgo } from '@/utils/format'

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
const DECIDED: Partial<Record<ApplicationState, string>> = {
  approved: 'Approved',
  rejected: 'Rejected',
  closed: 'Closed',
}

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
const closeExpired = useCloseExpiredApplications()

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
const closingExpired = ref(false)
const closeExpiredError = ref('')
const goTo = ref('')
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

const closable = computed(() => current.value?.state === 'unverified')

const pending = computed(
  () => approve.isPending.value || reject.isPending.value || ask.isPending.value || closeExpired.isPending.value,
)

const shortcuts = computed(() => {
  if (actionable.value) {
    return [
      { keys: 'A', label: 'approve' },
      { keys: 'Q', label: 'ask' },
      { keys: 'R', label: 'reject' },
      { keys: 'Shift R', label: 'reject without email' },
    ]
  }
  return closable.value ? [{ keys: 'R', label: 'close' }] : []
})

const expiredLine = computed(() => {
  const count = stats.value?.expired ?? 0
  return `${pluralize(count, 'confirmation link', 'confirmation links')} expired without being used. These close by themselves each night, or you can close them now.`
})

const detailError = computed(() => {
  const error = detail.error.value
  if (isAxiosError(error) && error.response?.status === 404) {
    return `There is no application #${selectedId.value}.`
  }
  return getErrorMessage(error)
})

const tabs = computed(() => {
  const s = stats.value
  return [
    { key: 'open' as const, label: s ? `Waiting ${compactNumber(s.open)}` : 'Waiting' },
    { key: 'asked' as const, label: s?.asked ? `Asked ${compactNumber(s.asked)}` : 'Asked' },
    { key: 'decided' as const, label: 'Decided' },
    { key: 'unverified' as const, label: s?.unverified ? `Unverified ${compactNumber(s.unverified)}` : 'Unverified' },
  ]
})

const summary = computed(() => {
  const s = stats.value
  if (!s) {
    return `People who want to join ${appConfig.domain}`
  }
  if (!s.open) {
    return 'Nobody is waiting right now'
  }
  return `${pluralize(s.open, 'person is', 'people are')} waiting to join ${appConfig.domain}`
})

const kicker = computed(() => {
  const app = current.value
  if (!app) {
    return ''
  }
  if (DECIDED[app.state]) {
    return DECIDED[app.state] ?? ''
  }
  if (app.state === 'unverified') {
    return 'Email not confirmed'
  }
  if (index.value >= 0 && status.value !== 'decided') {
    const label = status.value === 'asked' ? 'Waiting on their reply' : 'Application'
    return `${label} ${formatCount(index.value + 1)} of ${formatCount(Math.max(tabTotal.value, index.value + 1))}`
  }
  return app.state === 'asked' ? 'Waiting on their reply' : app.state === 'replied' ? 'They replied' : 'Application'
})

const facts = computed(() => {
  const app = full.value
  const loading = !app
  const out = [
    { label: 'Country', value: loading ? '' : app.country || 'Unknown' },
    { label: 'Network', value: loading ? '' : app.network || 'Unknown' },
    {
      label: 'Email',
      value: current.value?.email_verified
        ? 'Verified'
        : current.value?.state === 'closed'
          ? 'Never confirmed'
          : 'Not yet',
    },
  ]
  if (app?.invited_by) {
    out.push({ label: 'Invited by', value: `@${app.invited_by}` })
  }
  return out
})

const decidedLine = computed(() => {
  const app = full.value
  const verb = app ? DECIDED[app.state] : undefined
  if (!app || !verb) {
    return ''
  }
  const when = app.decided_at ? timeAgo(app.decided_at) : ''
  return [app.decided_by ? `${verb} by @${app.decided_by}` : verb, when].filter(Boolean).join(' ')
})

const upNext = computed(() => rows.value.filter((row) => row.id !== selectedId.value))
const visibleNext = computed(() => (showAllNext.value ? upNext.value : upNext.value.slice(0, NEXT_LIMIT)))

const nextTitle = computed(
  () =>
    ({
      open: 'Up next',
      asked: 'Also waiting on a reply',
      decided: 'Recently decided',
      unverified: 'Also unconfirmed',
    })[status.value],
)

const emptyCopy = computed(() => {
  const { approved, rejected } = tally.value
  switch (status.value) {
    case 'open':
      return {
        title: 'All caught up',
        body:
          approved + rejected > 0
            ? `You approved ${formatCount(approved)} and rejected ${formatCount(rejected)} this session.`
            : 'New applications show up here once people confirm their email.',
      }
    case 'asked':
      return { title: 'No open questions', body: 'Applications you ask about wait here until the person replies.' }
    case 'decided':
      return { title: 'Nothing decided yet', body: 'Applications you approve, reject or close show up here.' }
    default:
      return { title: 'Everyone confirmed', body: 'Nobody is waiting to confirm their email address.' }
  }
})

const month = computed(() => {
  const s = stats.value
  return [
    { label: 'approved', value: s ? compactNumber(s.approved_month) : '' },
    { label: 'rejected', value: s ? compactNumber(s.rejected_month) : '' },
    { label: 'average wait', value: s ? formatWait(s.average_wait) : '' },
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

function handle(name: string | null, fallback = 'this applicant'): string {
  return name ? `@${name}` : fallback
}

function rowLine(row: Application): string {
  const verb = DECIDED[row.state]
  if (verb) {
    return `${verb} ${timeAgo(row.decided_at)}`
  }
  return row.answer || `Applied ${timeAgo(row.created_at)}`
}

function openNumber() {
  const id = goTo.value.trim().replace(/^#/, '')
  if (!/^\d+$/.test(id)) {
    return
  }
  goTo.value = ''
  select(id)
}

async function copyEmail() {
  const email = full.value?.email
  if (!email) {
    return
  }
  try {
    await navigator.clipboard.writeText(email)
    showNotice(`Copied ${email}`)
  } catch {
    showNotice("Couldn't copy the email address")
  }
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
      showNotice(`Approved ${handle(result.username)}. They got an email saying they can sign in.`)
      advance(result, next)
    },
    onError: (error) => {
      actionError.value = getErrorMessage(error, 'The application could not be approved.')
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
  const emailed = notify.value
  reject.mutate(
    { id: app.id, notify: emailed },
    {
      onSuccess: (result) => {
        tally.value.rejected++
        rejecting.value = false
        asking.value = false
        showNotice(rejectedNotice(result, emailed))
        advance(result, next)
      },
      onError: (error) => {
        rejectError.value = getErrorMessage(error, 'The application could not be rejected.')
      },
    },
  )
}

function rejectedNotice(result: ApplicationDetail, emailed: boolean): string {
  if (result.state === 'closed') {
    return `Closed the application from ${handle(result.username, 'this person')}. No email was sent.`
  }
  return emailed
    ? `Rejected ${handle(result.username)} and emailed them.`
    : `Rejected ${handle(result.username)} without an email.`
}

function rejectNow(emailThem: boolean) {
  const app = current.value
  if (!app || pending.value || (!actionable.value && !closable.value)) {
    return
  }
  actionError.value = ''
  const unconfirmed = app.state === 'unverified'
  const emailed = emailThem && !unconfirmed
  const next = neighbour(app.id)
  reject.mutate(
    { id: app.id, notify: emailed },
    {
      onSuccess: (result) => {
        if (!unconfirmed) {
          tally.value.rejected++
        }
        asking.value = false
        showNotice(rejectedNotice(result, emailed))
        advance(result, next)
      },
      onError: (error) => {
        actionError.value = getErrorMessage(
          error,
          unconfirmed ? 'The application could not be closed.' : 'The application could not be rejected.',
        )
      },
    },
  )
}

function runCloseExpired() {
  closeExpiredError.value = ''
  closeExpired.mutate(undefined, {
    onSuccess: (result) => {
      closingExpired.value = false
      showNotice(
        result.closed
          ? `Closed ${pluralize(result.closed, 'application', 'applications')}. Nobody was emailed.`
          : 'Nothing needed closing.',
      )
    },
    onError: (error) => {
      closeExpiredError.value = getErrorMessage(error, 'The applications could not be closed.')
    },
  })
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
        showNotice(`Sent your question to ${handle(result.username)}. It waits under Asked until they reply.`)
        advance(result, next)
      },
      onError: (error) => {
        actionError.value = getErrorMessage(error, 'Your question could not be sent.')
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
  if (asking.value) {
    return
  }
  const key = event.key.toLowerCase()
  if (closable.value) {
    if (key === 'r') {
      event.preventDefault()
      rejectNow(false)
    }
    return
  }
  if (!actionable.value) {
    return
  }
  if (key === 'a') {
    event.preventDefault()
    runApprove()
  } else if (key === 'q') {
    event.preventDefault()
    startAsk()
  } else if (key === 'r') {
    event.preventDefault()
    rejectNow(!event.shiftKey)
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
          Onboarding
        </h1>
        <p class="text-body-lg text-ink-soft">{{ summary }}</p>
      </div>
      <p v-if="shortcuts.length" class="hidden items-center gap-2 text-small text-mute lg:flex">
        Keys
        <template v-for="shortcut in shortcuts" :key="shortcut.keys">
          <kbd
            class="inline-flex h-[26px] min-w-[26px] items-center justify-center rounded-[7px] bg-tile px-1.5 font-bold text-ink"
          >
            {{ shortcut.keys }}
          </kbd>
          {{ shortcut.label }}
        </template>
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-3">
      <div class="relative max-w-full overflow-x-auto [&_[role=tab]]:shrink-0 [&_[role=tab]]:whitespace-nowrap">
        <SegmentedTabs v-model="status" :options="tabs" label="Application status" variant="pill" />
      </div>
      <p
        v-if="notice"
        role="status"
        class="inline-flex min-h-10 items-center rounded-full bg-tile px-4 py-2 text-body font-semibold"
      >
        {{ notice }}
      </p>
      <form role="search" class="ml-auto flex items-center" @submit.prevent="openNumber">
        <label for="onboarding-goto" class="sr-only">Go to application number</label>
        <input
          id="onboarding-goto"
          v-model="goTo"
          type="text"
          inputmode="numeric"
          autocomplete="off"
          placeholder="Go to #"
          class="h-11 w-[140px] rounded-full bg-tile px-4 text-body placeholder:text-mute"
          data-onboarding-goto
        />
      </form>
    </div>

    <div
      v-if="status === 'unverified' && stats?.expired"
      class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-[24px] bg-tile px-5 py-4"
    >
      <p class="m-0 min-w-[min(100%,320px)] flex-1 text-body">{{ expiredLine }}</p>
      <button
        type="button"
        class="inline-flex h-11 items-center rounded-full bg-primary px-5 font-semibold text-on-primary disabled:opacity-40"
        :disabled="pending"
        data-close-expired
        @click="closingExpired = true"
      >
        Close {{ pluralize(stats.expired, 'application', 'applications') }}
      </button>
    </div>

    <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Applications could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div
        v-if="list.isPending.value || (requestedId && !current && detail.isPending.value)"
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
          <span>
            <span class="font-semibold text-ink tabular-nums" data-application-number>#{{ current.id }}</span>
            · Applied {{ timeAgo(current.created_at) }}
          </span>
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
              {{ current.username ?? 'No username' }}
            </h2>
            <span class="flex min-w-0 items-center gap-2 text-ink-soft">
              <a
                v-if="full?.email"
                :href="`mailto:${full.email}`"
                class="truncate hover:underline"
                data-application-email
              >
                {{ full.email }}
              </a>
              <span v-else class="truncate">{{ current.email }}</span>
              <button
                v-if="full?.email"
                type="button"
                class="inline-flex h-8 shrink-0 items-center rounded-full bg-surface px-3 text-small font-semibold text-ink hover:bg-screen"
                :aria-label="`Copy ${full.email}`"
                @click="copyEmail"
              >
                Copy
              </button>
            </span>
          </div>
        </div>

        <div class="flex flex-col gap-2">
          <span class="text-label text-mute">Why do you want to join?</span>
          <p
            v-if="current.answer"
            class="m-0 font-display text-[22px] leading-[1.25] font-semibold tracking-[-0.02em] break-words whitespace-pre-line sm:text-[28px]"
          >
            {{ current.answer }}
          </p>
          <p v-else class="m-0 text-body-lg text-mute">They did not write anything.</p>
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

        <section v-if="full?.thread.length" aria-label="Questions and replies" class="flex flex-col gap-2">
          <div
            v-for="entry in full.thread"
            :key="entry.id"
            class="flex flex-col gap-1 rounded-[18px] px-[18px] py-3.5"
            :class="entry.from === 'staff' ? 'bg-surface' : 'border border-edge'"
          >
            <span class="text-small font-semibold text-mute">
              {{
                entry.from === 'staff'
                  ? `${entry.author ? `@${entry.author}` : 'Staff'} asked`
                  : `${handle(current.username, 'Applicant')} replied`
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
          They have not confirmed their email address yet, so they cannot be approved. Close the application if you do
          not expect them to.
        </p>

        <form v-if="asking" class="flex flex-col gap-2.5" @submit.prevent="runAsk">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <label for="onboarding-question" class="text-body font-semibold">
              Ask {{ handle(current.username) }} a question
            </label>
            <DropdownMenu v-if="templates.data.value?.length" label="Message templates" title="Templates" :width="280">
              <template #trigger="{ toggle, expanded }">
                <button
                  type="button"
                  :class="textButton"
                  aria-haspopup="menu"
                  :aria-expanded="expanded"
                  @click="toggle"
                >
                  Use a template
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
            placeholder="What would you like to know?"
            :class="textareaClass"
            class="resize-y bg-surface"
            @keydown.esc.stop="asking = false"
          />
          <p class="m-0 text-small text-mute">
            They get an email with a link to reply. The application moves to Asked until they answer.
          </p>
          <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <button
              type="submit"
              class="inline-flex h-12 items-center rounded-full bg-primary px-[22px] font-semibold text-on-primary disabled:opacity-40"
              :disabled="question.trim().length < 5 || remaining < 0 || pending"
            >
              {{ ask.isPending.value ? 'Sending' : 'Send question' }}
            </button>
            <button type="button" class="h-12 px-3 font-semibold text-accent" @click="asking = false">Cancel</button>
            <span class="flex-1" />
            <span class="text-small tabular-nums" :class="remaining < 0 ? 'text-like' : 'text-mute'">
              {{
                remaining < 0
                  ? `${formatCount(-remaining)} over`
                  : pluralize(remaining, 'character left', 'characters left')
              }}
            </span>
          </div>
        </form>

        <div v-else-if="actionable" class="flex flex-wrap gap-2.5">
          <button
            type="button"
            class="inline-flex h-14 items-center rounded-full bg-primary px-[30px] text-[17px] font-semibold text-on-primary disabled:opacity-40"
            :disabled="pending || !approvable"
            aria-keyshortcuts="A"
            @click="runApprove"
          >
            {{ approve.isPending.value ? 'Approving' : 'Approve' }}
          </button>
          <button
            type="button"
            class="inline-flex h-14 items-center rounded-full bg-surface px-[26px] text-[17px] font-semibold hover:bg-screen disabled:opacity-40"
            :disabled="pending"
            aria-keyshortcuts="Q"
            @click="startAsk"
          >
            Ask a question
          </button>
          <button
            type="button"
            class="inline-flex h-14 items-center px-5 text-[17px] font-semibold text-accent disabled:opacity-40"
            :disabled="pending"
            @click="startReject"
          >
            Reject
          </button>
        </div>
        <div v-else-if="closable" class="flex flex-wrap gap-2.5">
          <button
            type="button"
            class="inline-flex h-14 items-center rounded-full bg-surface px-[26px] text-[17px] font-semibold hover:bg-screen disabled:opacity-40"
            :disabled="pending"
            aria-keyshortcuts="R"
            @click="rejectNow(false)"
          >
            {{ reject.isPending.value ? 'Closing' : 'Close application' }}
          </button>
        </div>
        <p v-if="actionable && !current.username" class="-mt-3 text-small text-mute">
          No username was saved with this application, so it cannot be approved. Reject it and ask them to apply again.
        </p>
        <p v-if="actionError" class="-mt-3 text-small text-like" role="alert">{{ actionError }}</p>
      </article>

      <div
        v-else-if="detail.isError.value"
        class="flex min-w-0 flex-[2_1_560px] flex-col gap-1 rounded-[36px] bg-tile p-9"
      >
        <p class="text-body-lg font-semibold">This application could not be loaded.</p>
        <p class="text-body text-mute">{{ detailError }}</p>
        <button type="button" :class="textButton" class="self-start" @click="select(null)">Back to the list</button>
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
                  {{ row.username ?? 'No username' }}
                </span>
                <span class="truncate text-small text-mute">
                  <span class="tabular-nums">#{{ row.id }}</span>
                  · {{ rowLine(row) }}
                </span>
              </span>
              <span
                v-if="row.state === 'replied'"
                class="shrink-0 rounded-full bg-surface px-2.5 py-1 text-caption font-semibold"
              >
                Replied
              </span>
            </button>
            <p v-if="!upNext.length" class="border-t border-line py-2.5 text-mute">Nobody else is waiting</p>
            <button
              v-if="upNext.length > NEXT_LIMIT && !showAllNext"
              type="button"
              :class="textButton"
              class="self-start"
              @click="showAllNext = true"
            >
              Show {{ formatCount(upNext.length - NEXT_LIMIT) }} more
            </button>
            <button
              v-else-if="showAllNext && list.hasNextPage.value"
              type="button"
              :class="textButton"
              class="self-start"
              :disabled="list.isFetchingNextPage.value"
              @click="list.fetchNextPage()"
            >
              {{ list.isFetchingNextPage.value ? 'Loading' : 'Load more' }}
            </button>
          </template>
          <div v-else class="flex flex-col gap-2" aria-busy="true">
            <div v-for="n in 4" :key="n" class="h-[52px] rounded-[16px] bg-screen" />
          </div>
        </section>

        <section aria-label="Last 30 days" class="grid grid-cols-3 gap-3 rounded-[28px] bg-tile p-[22px]">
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
          Edit message templates
        </button>
      </aside>
    </div>

    <ConfirmModal
      v-if="rejecting && current"
      :title="`Reject ${handle(current.username)}`"
      body="Their application is closed and no account is created."
      confirm-label="Reject"
      pending-label="Rejecting"
      tone="danger"
      :pending="reject.isPending.value"
      :error="rejectError"
      @confirm="runReject"
      @close="rejecting = false"
    >
      <SwitchRow v-model="notify" label="Email them" hint="Let them know their application was not approved." />
    </ConfirmModal>
    <ConfirmModal
      v-if="closingExpired"
      :title="`Close ${pluralize(stats?.expired ?? 0, 'application', 'applications')}`"
      body="Their confirmation links expired, so they can no longer finish signing up with them. Nobody gets an email, and they can apply again with the same address."
      confirm-label="Close them"
      pending-label="Closing"
      :pending="closeExpired.isPending.value"
      :error="closeExpiredError"
      @confirm="runCloseExpired"
      @close="closingExpired = false"
    />
    <OnboardingTemplatesModal v-if="templatesOpen" @close="closeTemplates" />
  </div>
</template>
