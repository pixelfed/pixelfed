<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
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
const { t } = useI18n()

const FILTERS = computed<{ key: AdminAppFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'week', label: t('webui.admin.apps.filter_week') },
  { key: 'unused', label: t('webui.admin.apps.filter_unused') },
  { key: 'pending', label: t('webui.admin.apps.filter_pending') },
  { key: 'revoked', label: t('webui.admin.apps.filter_revoked') },
])

const SCOPE_LABELS = computed<Record<string, string>>(() => ({
  read: t('webui.admin.apps.scope_read'),
  write: t('webui.admin.apps.scope_write'),
  follow: t('webui.common.follow'),
  push: t('webui.admin.apps.scope_push'),
  admin: t('webui.common.admin'),
}))

const route = useRoute()
const initialFilter = FILTERS.value.some((f) => f.key === route.query.filter)
  ? (route.query.filter as AdminAppFilter)
  : 'all'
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
const filters = computed(() => FILTERS.value.filter((f) => f.key !== 'pending' || showPending.value))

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
            ? t('webui.admin.apps.notice_approved', { name: result.name })
            : action === 'restore'
              ? t('webui.admin.apps.notice_restored', { name: result.name })
              : app.status === 'pending'
                ? t('webui.admin.apps.notice_rejected', { name: result.name })
                : t('webui.admin.apps.notice_revoked', { name: result.name }),
        )
      },
      onError: (failure) => {
        const message = getErrorMessage(failure, t('webui.admin.apps.action_failed'))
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
        showNotice(result.open ? t('webui.admin.apps.notice_open_on') : t('webui.admin.apps.notice_open_off'))
      } else {
        showNotice(result.review ? t('webui.admin.apps.notice_review_on') : t('webui.admin.apps.notice_review_off'))
      }
    },
    onError: (failure) => showNotice(getErrorMessage(failure, t('webui.admin.apps.setting_failed'))),
  })
}

const confirmTitle = computed(() => {
  const c = confirming.value
  if (!c) {
    return ''
  }
  return c.app.status === 'pending'
    ? t('webui.admin.apps.reject_name', { name: c.app.name })
    : t('webui.admin.apps.revoke_name', { name: c.app.name })
})

const confirmBody = computed(() => {
  const c = confirming.value
  if (!c) {
    return ''
  }
  if (c.app.status === 'pending') {
    return t('webui.admin.apps.reject_body', { name: c.app.name })
  }
  const people = c.app.people
  return people
    ? t('webui.admin.apps.revoke_body_people', { count: formatCount(people), name: c.app.name }, people)
    : t('webui.admin.apps.revoke_body_all', { name: c.app.name })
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
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
        {{ t('webui.admin.apps.title') }}
      </h1>
      <p class="text-body-lg text-ink-soft">{{ t('webui.admin.apps.subtitle', { domain: appConfig.domain }) }}</p>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.apps.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!stats">
      <template v-if="stats && settings">
        <section
          aria-labelledby="ap-top"
          class="col-span-2 flex min-w-0 flex-col gap-2.5 rounded-[28px] bg-ink p-[22px] text-bg sm:rounded-[32px] sm:p-7 lg:row-span-2"
        >
          <h2 id="ap-top" class="mb-1.5 text-small font-semibold opacity-75">{{ t('webui.admin.apps.top_title') }}</h2>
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
            {{ t('webui.admin.apps.top_empty') }}
          </p>
        </section>
        <section
          :aria-label="t('webui.admin.apps.registered_apps')"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.apps.registered_apps') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ formatCount(stats.registered) }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              stats.new_week
                ? t('webui.admin.apps.new_week', { count: formatCount(stats.new_week) })
                : t('webui.admin.apps.new_week_none')
            }}
          </span>
        </section>
        <section
          :aria-label="t('webui.admin.apps.signed_in_label')"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.apps.sessions_label') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ stats.sessions === null ? t('webui.admin.apps.sessions_counting') : formatCount(stats.sessions) }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              stats.sessions === null
                ? t('webui.admin.apps.sessions_pending')
                : t('webui.admin.apps.sessions_across', { count: formatCount(stats.active_week) }, stats.active_week)
            }}
          </span>
        </section>
        <section
          aria-labelledby="ap-rules"
          class="col-span-2 flex min-w-0 flex-col rounded-[28px] bg-tile px-[22px] pt-[22px] pb-2 sm:px-[26px] sm:pt-[26px]"
        >
          <h2 id="ap-rules" class="mb-2 text-small font-semibold text-mute">
            {{ t('webui.admin.apps.new_apps_title') }}
          </h2>
          <div class="flex items-center gap-3.5 border-t border-line py-3">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.apps.open_label') }}</span>
              <span class="text-small text-mute">
                {{ settings.open ? t('webui.admin.apps.open_on_hint') : t('webui.admin.apps.open_off_hint') }}
              </span>
            </span>
            <AdminSwitch
              :checked="settings.open"
              :label="t('webui.admin.apps.open_label')"
              :disabled="saveSettings.isPending.value"
              @toggle="toggleSetting('open')"
            />
          </div>
          <div class="flex items-center gap-3.5 border-t border-line py-3">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.apps.review_label') }}</span>
              <span class="text-small text-mute">{{ t('webui.admin.apps.review_hint') }}</span>
            </span>
            <AdminSwitch
              :checked="settings.review"
              :label="t('webui.admin.apps.review_label')"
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
          :aria-label="t('webui.admin.apps.search_label')"
          :placeholder="t('webui.admin.apps.search_placeholder')"
          class="min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute"
        />
      </label>
      <div role="group" :aria-label="t('webui.admin.apps.filter_label')" class="flex flex-wrap gap-2">
        <button
          v-for="f in filters"
          :key="f.key"
          type="button"
          :aria-pressed="filter === f.key"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-caption font-semibold"
          :class="filter === f.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft'"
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
          {{ filter === 'pending' ? t('webui.admin.apps.empty_pending_title') : t('webui.admin.apps.empty_title') }}
        </span>
        <span class="text-body text-mute">
          {{
            q
              ? t('webui.admin.apps.empty_search')
              : filter === 'pending'
                ? t('webui.admin.apps.empty_pending_body')
                : filter === 'all'
                  ? t('webui.admin.apps.empty_all_body')
                  : t('webui.admin.apps.empty_filter_body')
          }}
        </span>
      </div>
      <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
        <table class="w-full min-w-[880px] border-collapse text-[14px]">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.apps.column_app') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.apps.column_people') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.apps.column_last_used') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.apps.column_can') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.apps.column_registered') }}</th>
              <th
                class="sticky right-0 w-[170px] border-b border-line bg-bg px-2 py-3 shadow-[-12px_0_12px_-12px_rgba(0,0,0,0.3)] xl:shadow-none"
              >
                <span class="sr-only">{{ t('webui.admin.apps.column_manage') }}</span>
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
                        {{ t('webui.admin.apps.status_waiting') }}
                      </span>
                    </span>
                    <span v-if="subline(app)" class="truncate text-caption text-mute">{{ subline(app) }}</span>
                    <span v-if="app.owner" class="truncate text-caption text-mute">
                      {{ t('webui.admin.apps.made_by') }}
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
                    ? t('webui.admin.apps.revoked_ago', { time: timeAgo(app.reviewed_at) })
                    : app.last_used_at
                      ? timeAgo(app.last_used_at)
                      : t('webui.common.never')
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
                <span v-else class="text-caption text-mute">{{ t('webui.admin.apps.scopes_unknown') }}</span>
              </td>
              <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                {{ app.status === 'builtin' ? t('webui.admin.apps.built_in') : registered(app.created_at) }}
              </td>
              <td
                class="sticky right-0 border-b border-line bg-bg px-2 py-2.5 text-right whitespace-nowrap shadow-[-12px_0_12px_-12px_rgba(0,0,0,0.3)] xl:shadow-none"
              >
                <span v-if="app.status === 'builtin'" class="text-caption text-mute">
                  {{ t('webui.admin.apps.cannot_revoke') }}
                </span>
                <span v-else-if="app.status === 'pending'" class="inline-flex items-center gap-1">
                  <button
                    type="button"
                    class="h-9 rounded-full bg-ink px-4 text-caption font-semibold text-bg disabled:opacity-40"
                    :aria-label="t('webui.admin.apps.approve_name', { name: app.name })"
                    :disabled="act.isPending.value"
                    @click="ask(app, 'approve')"
                  >
                    {{ t('webui.common.approve') }}
                  </button>
                  <button
                    type="button"
                    class="h-9 rounded-full px-3 text-caption font-semibold text-like disabled:opacity-40"
                    :aria-label="t('webui.admin.apps.reject_name', { name: app.name })"
                    :disabled="act.isPending.value"
                    @click="ask(app, 'revoke')"
                  >
                    {{ t('webui.admin.apps.reject') }}
                  </button>
                </span>
                <button
                  v-else-if="app.status === 'revoked'"
                  type="button"
                  class="h-9 rounded-full px-3 text-caption font-semibold text-accent disabled:opacity-40"
                  :aria-label="t('webui.admin.apps.restore_name', { name: app.name })"
                  :disabled="act.isPending.value"
                  @click="ask(app, 'restore')"
                >
                  {{ t('webui.admin.apps.restore') }}
                </button>
                <button
                  v-else
                  type="button"
                  class="h-9 rounded-full px-3 text-caption font-semibold text-like disabled:opacity-40"
                  :aria-label="t('webui.admin.apps.revoke_name', { name: app.name })"
                  :disabled="act.isPending.value"
                  @click="ask(app, 'revoke')"
                >
                  {{ t('webui.common.revoke') }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="page > 1 || data?.meta.has_more" class="flex flex-wrap items-center gap-2.5 pt-2">
        <span class="flex-1 text-small text-mute">{{ t('webui.admin.apps.page', { page: formatCount(page) }) }}</span>
        <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="setPage(page - 1)">
          {{ t('webui.common.previous') }}
        </button>
        <button type="button" :class="secondaryButton" :disabled="!data?.meta.has_more" @click="setPage(page + 1)">
          {{ t('webui.common.next') }}
        </button>
      </div>
    </div>

    <ConfirmModal
      v-if="confirming"
      :title="confirmTitle"
      :body="confirmBody"
      :confirm-label="confirming.app.status === 'pending' ? t('webui.admin.apps.reject') : t('webui.common.revoke')"
      :pending-label="t('webui.admin.apps.working')"
      tone="danger"
      :pending="act.isPending.value"
      :error="actionError"
      @confirm="run(confirming.app, confirming.action)"
      @close="confirming = null"
    />
  </div>
</template>
