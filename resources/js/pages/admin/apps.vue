<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import AppIcon from '@/components/AppIcon.vue'
import { useAppAction, useApps, useSaveAppSettings } from '@/composables/useAdminServer'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminApp, AdminAppAction, AdminAppFilter, AdminAppSettings } from '@/types/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'

const FILTERS: { key: AdminAppFilter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'week', label: 'Used this week' },
  { key: 'unused', label: 'Unused for 90 days' },
  { key: 'pending', label: 'Waiting for review' },
  { key: 'revoked', label: 'Revoked' },
]

const SCOPE_LABELS: Record<string, string> = {
  read: 'Read',
  write: 'Write',
  follow: 'Follow',
  push: 'Push',
  admin: 'Admin',
}

const route = useRoute()
const initialFilter = FILTERS.some((f) => f.key === route.query.filter) ? (route.query.filter as AdminAppFilter) : 'all'
const filter = ref<AdminAppFilter>(initialFilter)
const q = ref(typeof route.query.q === 'string' ? route.query.q : '')
const search = ref(q.value)
const page = ref(Math.max(1, Number(route.query.page) || 1))

const list = useApps(filter, q, page)
const act = useAppAction()
const saveSettings = useSaveAppSettings()

const notice = ref('')
const confirming = ref<{ app: AdminApp; action: AdminAppAction } | null>(null)
const actionError = ref('')
let noticeTimer: ReturnType<typeof setTimeout> | undefined
let searchTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => list.data.value)
const rows = computed(() => data.value?.data ?? [])
const stats = computed(() => data.value?.stats)
const settings = computed(() => data.value?.settings)
const topMax = computed(() => Math.max(1, ...(stats.value?.top ?? []).map((t) => t.share)))
const showPending = computed(
  () => !!settings.value?.review || (stats.value?.pending ?? 0) > 0 || filter.value === 'pending',
)
const filters = computed(() => FILTERS.filter((f) => f.key !== 'pending' || showPending.value))

const monthYear = new Intl.DateTimeFormat(undefined, { month: 'long', year: 'numeric' })

function syncUrl() {
  const url = new URL(window.location.href)
  const set = (key: string, value: string | null) =>
    value ? url.searchParams.set(key, value) : url.searchParams.delete(key)
  set('filter', filter.value === 'all' ? null : filter.value)
  set('q', q.value || null)
  set('page', page.value > 1 ? String(page.value) : null)
  window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
}

function pickFilter(key: AdminAppFilter) {
  filter.value = key
  page.value = 1
  syncUrl()
}

function setPage(next: number) {
  page.value = Math.max(1, next)
  syncUrl()
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function registered(value: string | null): string {
  if (!value) {
    return ''
  }
  const date = new Date(value)
  return Number.isFinite(date.getTime()) ? monthYear.format(date) : ''
}

function subline(app: AdminApp): string {
  const parts: string[] = []
  if (app.website) {
    parts.push(app.website)
  }
  if (app.redirects.length && (app.status === 'pending' || !app.website)) {
    parts.push(app.redirects.join(', '))
  }
  return parts.join(' · ')
}

function run(app: AdminApp, action: AdminAppAction) {
  actionError.value = ''
  act.mutate(
    { id: app.id, action },
    {
      onSuccess: (result) => {
        confirming.value = null
        showNotice(
          action === 'approve'
            ? `${result.name} can sign people in now.`
            : action === 'restore'
              ? `${result.name} is restored. People sign in again to use it.`
              : app.status === 'pending'
                ? `${result.name} is rejected.`
                : `${result.name} is revoked and everyone using it is signed out.`,
        )
      },
      onError: (failure) => {
        const message = getErrorMessage(failure, 'That did not work.')
        if (confirming.value) {
          actionError.value = message
        } else {
          showNotice(message)
        }
      },
    },
  )
}

function ask(app: AdminApp, action: AdminAppAction) {
  if (action === 'revoke') {
    actionError.value = ''
    confirming.value = { app, action }
    return
  }
  run(app, action)
}

function toggleSetting(key: keyof AdminAppSettings) {
  const current = settings.value
  if (!current || saveSettings.isPending.value) {
    return
  }
  const next = { ...current, [key]: !current[key] }
  saveSettings.mutate(next, {
    onSuccess: (result) => {
      if (key === 'open') {
        showNotice(
          result.open ? 'Anyone can register an app again.' : 'New apps are refused. Apps already here keep working.',
        )
      } else {
        showNotice(result.review ? 'New apps now wait for review.' : 'New apps can sign people in right away.')
      }
    },
    onError: (failure) => showNotice(getErrorMessage(failure, 'The setting could not be saved.')),
  })
}

const confirmTitle = computed(() => {
  const c = confirming.value
  if (!c) {
    return ''
  }
  return c.app.status === 'pending' ? `Reject ${c.app.name}` : `Revoke ${c.app.name}`
})

const confirmBody = computed(() => {
  const c = confirming.value
  if (!c) {
    return ''
  }
  if (c.app.status === 'pending') {
    return `${c.app.name} can't sign anyone in and new installs are refused. You can restore it later.`
  }
  const people = c.app.people
  const signedOut = people
    ? `${formatCount(people)} ${people === 1 ? 'person is' : 'people are'} signed out of ${c.app.name}.`
    : `Everyone using ${c.app.name} is signed out.`
  return `${signedOut} New installs are refused until you restore it.`
})

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    q.value = value.trim()
    page.value = 1
    syncUrl()
  }, 300)
})

onBeforeUnmount(() => {
  clearTimeout(noticeTimer)
  clearTimeout(searchTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Apps</h1>
      <p class="text-body-lg text-ink-soft">Apps people use to sign in to {{ appConfig.domain }}</p>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Apps could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>

    <div v-else class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!stats">
      <template v-if="stats && settings">
        <section
          aria-labelledby="ap-top"
          class="col-span-2 flex min-w-0 flex-col gap-2.5 rounded-[28px] bg-ink p-[22px] text-bg sm:rounded-[32px] sm:p-7 lg:row-span-2"
        >
          <h2 id="ap-top" class="mb-1.5 text-small font-semibold opacity-75">Most used this week</h2>
          <div v-for="(top, index) in stats.top" :key="top.id" class="flex flex-col gap-1.5">
            <div class="flex items-baseline justify-between gap-3">
              <span
                class="min-w-0 truncate font-display font-extrabold tracking-[-0.035em]"
                :class="
                  ['text-[26px] sm:text-[30px]', 'text-[22px] sm:text-[26px]', 'text-[20px] sm:text-[22px]'][index] ??
                  'text-[18px] sm:text-[20px]'
                "
              >
                {{ top.name }}
              </span>
              <span class="text-body tabular-nums opacity-75">{{ Math.round(top.share) }}%</span>
            </div>
            <span class="h-1.5 rounded-full bg-bg/15" aria-hidden="true">
              <span class="block h-1.5 rounded-full bg-bg" :style="{ width: `${(top.share / topMax) * 100}%` }" />
            </span>
          </div>
          <p v-if="!stats.top.length" class="m-0 text-body opacity-75">
            Nobody has signed in with an app this week yet. Apps show up here as people use them.
          </p>
        </section>
        <section
          aria-label="Registered apps"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">Registered apps</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ formatCount(stats.registered) }}
          </span>
          <span class="text-small text-ink-soft">
            {{ stats.new_week ? `+${formatCount(stats.new_week)} this week` : 'None new this week' }}
          </span>
        </section>
        <section
          aria-label="Signed in"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">Signed in sessions</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ stats.sessions === null ? 'Counting' : formatCount(stats.sessions) }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              stats.sessions === null
                ? 'Ready in a few minutes'
                : `across ${formatCount(stats.active_week)} ${stats.active_week === 1 ? 'app' : 'apps'} this week`
            }}
          </span>
        </section>
        <section
          aria-labelledby="ap-rules"
          class="col-span-2 flex min-w-0 flex-col rounded-[28px] bg-tile px-[22px] pt-[22px] pb-2 sm:px-[26px] sm:pt-[26px]"
        >
          <h2 id="ap-rules" class="mb-2 text-small font-semibold text-mute">New apps</h2>
          <div class="flex items-center gap-3.5 border-t border-line py-3">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">Anyone can register an app</span>
              <span class="text-small text-mute">
                {{
                  settings.open
                    ? 'Needed for most third party apps'
                    : 'Off. Only apps already here can add new installs.'
                }}
              </span>
            </span>
            <AdminSwitch
              :checked="settings.open"
              label="Anyone can register an app"
              :disabled="saveSettings.isPending.value"
              @toggle="toggleSetting('open')"
            />
          </div>
          <div class="flex items-center gap-3.5 border-t border-line py-3">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">Review new apps first</span>
              <span class="text-small text-mute">New apps wait until staff approve them</span>
            </span>
            <AdminSwitch
              :checked="settings.review"
              label="Review new apps first"
              :disabled="saveSettings.isPending.value"
              @toggle="toggleSetting('review')"
            />
          </div>
        </section>
      </template>
      <template v-else>
        <div class="col-span-2 h-[300px] rounded-[32px] bg-tile lg:row-span-2" />
        <div v-for="n in 2" :key="n" class="h-[140px] rounded-[28px] bg-tile" />
        <div class="col-span-2 h-[140px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <div class="flex flex-wrap items-center gap-3">
      <label class="flex h-12 min-w-0 flex-[1_1_280px] items-center gap-2.5 rounded-full bg-tile px-4">
        <AppIcon name="search-outline" :size="18" class="shrink-0 text-mute" />
        <input
          v-model="search"
          type="search"
          aria-label="Search apps"
          placeholder="App name or website"
          class="min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute"
        />
      </label>
      <div role="group" aria-label="Filter apps" class="flex flex-wrap gap-2">
        <button
          v-for="f in filters"
          :key="f.key"
          type="button"
          :aria-pressed="filter === f.key"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-caption font-semibold"
          :class="filter === f.key ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft'"
          @click="pickFilter(f.key)"
        >
          {{ f.label }}
          <span
            v-if="f.key === 'pending' && stats?.pending"
            class="rounded-full px-1.5 text-[11px] tabular-nums"
            :class="filter === f.key ? 'bg-bg text-ink' : 'bg-accent text-on-accent'"
          >
            {{ formatCount(stats.pending) }}
          </span>
        </button>
      </div>
    </div>

    <div class="flex flex-col gap-2">
      <div v-if="list.isPending.value" class="flex flex-col gap-1" aria-busy="true">
        <div v-for="n in 8" :key="n" class="h-[64px] rounded-[16px] bg-tile" />
      </div>
      <div v-else-if="!rows.length" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
        <span class="font-display text-title">
          {{ filter === 'pending' ? 'Nothing to review' : 'No apps' }}
        </span>
        <span class="text-body text-mute">
          {{
            q
              ? 'Nothing matches this search.'
              : filter === 'pending'
                ? 'New apps show up here while review is on.'
                : filter === 'all'
                  ? 'Apps show up here once someone registers one.'
                  : 'Nothing in this filter right now.'
          }}
        </span>
      </div>
      <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
        <table class="w-full min-w-[880px] border-collapse text-[14px]">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">App</th>
              <th class="border-b border-line px-2 py-3 text-right">People</th>
              <th class="border-b border-line px-2 py-3">Last used</th>
              <th class="border-b border-line px-2 py-3">Can</th>
              <th class="border-b border-line px-2 py-3">Registered</th>
              <th
                class="sticky right-0 w-[170px] border-b border-line bg-bg px-2 py-3 shadow-[-12px_0_12px_-12px_rgba(0,0,0,0.3)] xl:shadow-none"
              >
                <span class="sr-only">Manage</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="app in rows" :key="app.id" :class="app.status === 'revoked' ? 'opacity-50' : ''">
              <td class="max-w-[380px] border-b border-line px-2 py-2.5">
                <span class="flex items-center gap-3">
                  <span class="flex min-w-0 flex-col leading-tight">
                    <span class="flex items-center gap-2">
                      <span class="truncate font-semibold">{{ app.name }}</span>
                      <span
                        v-if="app.status === 'pending'"
                        class="shrink-0 rounded-full bg-accent px-2 py-0.5 text-[11px] font-semibold text-on-accent"
                      >
                        Waiting
                      </span>
                    </span>
                    <span v-if="subline(app)" class="truncate text-caption text-mute">{{ subline(app) }}</span>
                    <span v-if="app.owner" class="truncate text-caption text-mute">
                      Made by
                      <RouterLink
                        :to="{ name: 'adminUser', params: { id: app.owner.id } }"
                        class="font-semibold text-ink-soft"
                      >
                        @{{ app.owner.username }}
                      </RouterLink>
                    </span>
                  </span>
                </span>
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right whitespace-nowrap tabular-nums">
                {{ formatCount(app.people) }}
              </td>
              <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                {{
                  app.status === 'revoked' && app.reviewed_at
                    ? `Revoked ${timeAgo(app.reviewed_at)}`
                    : app.last_used_at
                      ? timeAgo(app.last_used_at)
                      : 'Never'
                }}
              </td>
              <td class="border-b border-line px-2 py-2.5">
                <span v-if="app.scopes.length" class="flex flex-wrap gap-1">
                  <span
                    v-for="scope in app.scopes"
                    :key="scope"
                    class="inline-flex h-6 items-center rounded-full px-2.5 text-[12px] font-semibold"
                    :class="scope === 'admin' ? 'bg-like/15 text-like' : 'bg-tile'"
                  >
                    {{ SCOPE_LABELS[scope] ?? scope }}
                  </span>
                </span>
                <span v-else class="text-caption text-mute">Not known yet</span>
              </td>
              <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                {{ app.status === 'builtin' ? 'Built in' : registered(app.created_at) }}
              </td>
              <td
                class="sticky right-0 border-b border-line bg-bg px-2 py-2.5 text-right whitespace-nowrap shadow-[-12px_0_12px_-12px_rgba(0,0,0,0.3)] xl:shadow-none"
              >
                <span v-if="app.status === 'builtin'" class="text-caption text-mute">Can't be revoked</span>
                <span v-else-if="app.status === 'pending'" class="inline-flex items-center gap-1">
                  <button
                    type="button"
                    class="h-9 rounded-full bg-primary px-4 text-caption font-semibold text-on-primary disabled:opacity-40"
                    :aria-label="`Approve ${app.name}`"
                    :disabled="act.isPending.value"
                    @click="ask(app, 'approve')"
                  >
                    Approve
                  </button>
                  <button
                    type="button"
                    class="h-9 rounded-full px-3 text-caption font-semibold text-like disabled:opacity-40"
                    :aria-label="`Reject ${app.name}`"
                    :disabled="act.isPending.value"
                    @click="ask(app, 'revoke')"
                  >
                    Reject
                  </button>
                </span>
                <button
                  v-else-if="app.status === 'revoked'"
                  type="button"
                  class="h-9 rounded-full px-3 text-caption font-semibold text-accent disabled:opacity-40"
                  :aria-label="`Restore ${app.name}`"
                  :disabled="act.isPending.value"
                  @click="ask(app, 'restore')"
                >
                  Restore
                </button>
                <button
                  v-else
                  type="button"
                  class="h-9 rounded-full px-3 text-caption font-semibold text-like disabled:opacity-40"
                  :aria-label="`Revoke ${app.name}`"
                  :disabled="act.isPending.value"
                  @click="ask(app, 'revoke')"
                >
                  Revoke
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="page > 1 || data?.meta.has_more" class="flex flex-wrap items-center gap-2.5 pt-2">
        <span class="flex-1 text-small text-mute">Page {{ formatCount(page) }}</span>
        <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="setPage(page - 1)">
          Previous
        </button>
        <button type="button" :class="secondaryButton" :disabled="!data?.meta.has_more" @click="setPage(page + 1)">
          Next
        </button>
      </div>
    </div>

    <ConfirmModal
      v-if="confirming"
      :title="confirmTitle"
      :body="confirmBody"
      :confirm-label="confirming.app.status === 'pending' ? 'Reject' : 'Revoke'"
      pending-label="Working"
      tone="danger"
      :pending="act.isPending.value"
      :error="actionError"
      @confirm="run(confirming.app, confirming.action)"
      @close="confirming = null"
    />
  </div>
</template>
