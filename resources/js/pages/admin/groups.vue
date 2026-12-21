<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import IconButton from '@/components/IconButton.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import GroupSettingsPanel from '@/components/admin/GroupSettingsPanel.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useGroupAction, useGroups } from '@/composables/useAdminContent'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminGroup, GroupAction, GroupFilter, GroupScope, RemoteGroupFilter } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

type GroupTab = GroupScope | 'settings'

const TABS = computed<{ key: GroupTab; label: string }[]>(() => [
  { key: 'local', label: t('webui.admin.groups.tab_local') },
  { key: 'remote', label: t('webui.admin.groups.tab_remote') },
  { key: 'settings', label: t('webui.common.settings') },
])

const FILTERS = computed<{ key: GroupFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'public', label: t('webui.common.public') },
  { key: 'local', label: t('webui.admin.groups.server_only') },
  { key: 'private', label: t('webui.common.private') },
  { key: 'federated', label: t('webui.admin.groups.filter_federated') },
  { key: 'flagged', label: t('webui.admin.groups.filter_flagged') },
  { key: 'reported', label: t('webui.admin.groups.filter_reported') },
])

const REMOTE_FILTERS = computed<{ key: RemoteGroupFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'lemmy', label: 'Lemmy' },
  { key: 'piefed', label: 'PieFed' },
  { key: 'mbin', label: 'Mbin' },
  { key: 'other', label: t('webui.common.other') },
  { key: 'flagged', label: t('webui.admin.groups.filter_flagged') },
])

const MEMBERSHIP = computed<Record<AdminGroup['membership'], string>>(() => ({
  public: t('webui.admin.groups.membership_public'),
  local: t('webui.admin.groups.server_only'),
  private: t('webui.admin.groups.membership_private'),
}))

const STATUS = computed<Record<AdminGroup['status'], { label: string; dot: string }>>(() => ({
  active: { label: t('webui.common.active'), dot: 'bg-faint' },
  hidden: { label: t('webui.admin.groups.status_hidden'), dot: 'bg-mute' },
  suspended: { label: t('webui.admin.groups.status_suspended'), dot: 'bg-ink' },
  removing: { label: t('webui.common.removing'), dot: 'bg-like' },
}))

const TONES = [
  'bg-[#e8c9a0]',
  'bg-[#b8c4bb]',
  'bg-[#9fb4c7]',
  'bg-[#c9d3cf]',
  'bg-[#d6dde3]',
  'bg-[#f0e6d8]',
  'bg-[#d2d2d7]',
]

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()

const tab = computed<GroupTab>({
  get: () => {
    const value = route.query.tab
    return typeof value === 'string' && TABS.value.some((t) => t.key === value) ? (value as GroupTab) : 'local'
  },
  set: (value) => setQuery({ tab: value === 'local' ? null : value, filter: null, q: null, page: null }),
})
const scope = computed<GroupScope>(() => (tab.value === 'remote' ? 'remote' : 'local'))
const filters = computed(() => (scope.value === 'remote' ? REMOTE_FILTERS.value : FILTERS.value))
const filter = computed<GroupFilter | RemoteGroupFilter>(() => {
  const value = route.query.filter
  return typeof value === 'string' && filters.value.some((f) => f.key === value)
    ? (value as GroupFilter | RemoteGroupFilter)
    : 'all'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const list = useGroups(scope, filter, q, page)
const act = useGroupAction()

const search = ref(q.value)
const notice = ref('')
const suspending = ref<AdminGroup | null>(null)
const removing = ref<AdminGroup | null>(null)
const suspendError = ref('')
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const rows = computed(() => list.data.value?.data ?? [])
const stats = computed(() => list.data.value?.stats ?? null)
const settings = computed(() => list.data.value?.settings ?? null)
const meta = computed(() => list.data.value?.meta ?? null)

const tiles = computed(() => {
  const s = stats.value
  if (!s) {
    return []
  }
  return [
    {
      label: t('webui.admin.groups.tab_local'),
      value: compactNumber(s.total),
      hint: t('webui.admin.groups.tile_week', { count: formatCount(s.week) }),
      dark: true,
    },
    {
      label: t('webui.admin.groups.tab_remote'),
      value: compactNumber(s.remote),
      hint: t('webui.admin.groups.tile_people', { count: formatCount(s.remote_people) }, s.remote_people),
    },
    {
      label: t('webui.admin.groups.tile_active'),
      value: compactNumber(s.active),
      hint: t('webui.admin.groups.tile_interactions', { count: formatCount(s.interactions) }, s.interactions),
    },
  ]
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

function tone(name: string): string {
  let hash = 0
  for (const char of name) {
    hash = (hash * 31 + char.charCodeAt(0)) >>> 0
  }
  return TONES[hash % TONES.length]
}

function run(group: AdminGroup, action: GroupAction) {
  if (act.isPending.value) {
    return
  }
  suspendError.value = ''
  const copy = {
    hide: t('webui.admin.groups.notice_hide', { name: group.name }),
    show: t('webui.admin.groups.notice_show', { name: group.name }),
    suspend: t('webui.admin.groups.notice_suspend', { name: group.name }),
    unsuspend: t('webui.admin.groups.notice_unsuspend', { name: group.name }),
    sync: t('webui.admin.groups.notice_sync', {
      name: group.name,
      host: group.remote?.host ?? t('webui.admin.groups.its_server'),
    }),
    images: t('webui.admin.groups.notice_images', { name: group.name }),
    remove: t('webui.admin.groups.notice_remove', { name: group.name }),
  }[action]
  act.mutate(
    { id: group.id, action },
    {
      onSuccess: () => {
        suspending.value = null
        removing.value = null
        showNotice(copy)
      },
      onError: (error) => {
        const message = getErrorMessage(error, t('webui.admin.groups.action_failed'))
        if (action === 'suspend' || action === 'remove') {
          suspendError.value = message
        } else {
          showNotice(message)
        }
      },
    },
  )
}

let pollTimer: ReturnType<typeof setInterval> | undefined

watch(
  () => settings.value?.images?.state ?? null,
  (state) => {
    clearInterval(pollTimer)
    if (state) {
      pollTimer = setInterval(() => void list.refetch(), 10_000)
    }
  },
  { immediate: true },
)

function synced(value: string | null | undefined): string {
  return value ? timeAgo(value) : t('webui.common.never')
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => setQuery({ q: value.trim() || null, page: null }), 300)
})

watch(q, (value) => {
  if (value !== search.value.trim()) {
    search.value = value
  }
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(noticeTimer)
  clearInterval(pollTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
        {{ t('webui.admin.groups.title') }}
      </h1>
      <p class="text-body-lg text-ink-soft">{{ t('webui.admin.groups.subtitle', { domain: appConfig.domain }) }}</p>
    </div>

    <p v-if="settings && !settings.enabled" class="rounded-[28px] bg-tile px-[22px] py-5" role="status">
      <span class="block font-semibold">{{ t('webui.admin.groups.off_title') }}</span>
      <span class="text-body text-ink-soft">{{ t('webui.admin.groups.off_body') }}</span>
    </p>

    <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!stats">
      <template v-if="stats">
        <section
          v-for="tile in tiles"
          :key="tile.label"
          :aria-label="tile.label"
          class="flex flex-col gap-1.5 rounded-[28px] p-[22px] sm:p-[26px]"
          :class="tile.dark ? 'bg-ink text-bg' : 'bg-tile'"
        >
          <span class="text-small font-semibold" :class="tile.dark ? 'opacity-75' : 'text-mute'">{{ tile.label }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ tile.value }}
          </span>
          <span class="text-small" :class="tile.dark ? 'opacity-75' : 'text-ink-soft'">{{ tile.hint }}</span>
        </section>
        <section
          :aria-label="t('webui.admin.groups.reported_title')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.groups.reported_title') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(stats.reported) }}
          </span>
          <button
            v-if="stats.reported"
            type="button"
            :class="textButton"
            class="mt-auto self-start"
            @click="setQuery({ tab: null, filter: 'reported', q: null, page: null })"
          >
            {{ t('webui.admin.groups.show_them') }}
          </button>
          <span v-else class="text-small text-ink-soft">{{ t('webui.admin.groups.no_reports') }}</span>
        </section>
      </template>
      <template v-else>
        <div v-for="n in 4" :key="n" class="h-[130px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <SegmentedTabs v-model="tab" :options="TABS" :label="t('webui.admin.groups.tabs_label')" />

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <template v-if="tab === 'settings'">
      <GroupSettingsPanel v-if="settings" :settings="settings" />
      <div v-else class="grid gap-4 lg:grid-cols-2" aria-busy="true">
        <div v-for="n in 2" :key="n" class="h-[320px] rounded-[28px] bg-tile" />
      </div>
    </template>

    <div v-else class="flex min-w-0 flex-col gap-3.5">
      <p
        v-if="tab === 'remote' && settings && !settings.federation_remote"
        class="rounded-[24px] bg-tile px-5 py-4 text-body"
        role="status"
      >
        <span class="font-semibold">{{ t('webui.admin.groups.remote_off_title') }}</span>
        {{ t('webui.admin.groups.remote_off_body') }}
      </p>

      <div class="flex flex-wrap items-center gap-2.5">
        <label
          class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[260px]"
        >
          <AppIcon name="search-outline" :size="18" />
          <span class="sr-only">
            {{ tab === 'remote' ? t('webui.admin.groups.search_label_remote') : t('webui.admin.groups.search_label') }}
          </span>
          <input
            v-model="search"
            type="text"
            autocomplete="off"
            spellcheck="false"
            :placeholder="
              tab === 'remote'
                ? t('webui.admin.groups.search_placeholder_remote')
                : t('webui.admin.groups.search_placeholder')
            "
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
          />
        </label>
        <div role="group" :aria-label="t('webui.admin.groups.filter_label')" class="flex flex-1 flex-wrap gap-1.5">
          <button
            v-for="f in filters"
            :key="f.key"
            type="button"
            :aria-pressed="filter === f.key"
            class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
            :class="filter === f.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
            @click="setQuery({ filter: f.key === 'all' ? null : f.key, page: null })"
          >
            {{ f.label }}
          </button>
        </div>
      </div>

      <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
        <p class="text-body-lg font-semibold">{{ t('webui.admin.groups.load_failed') }}</p>
        <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
        <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
      </div>

      <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
        <table class="w-full min-w-[760px] border-collapse text-[14px]" :data-admin-groups="scope">
          <thead>
            <tr v-if="scope === 'remote'" class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.groups.column_group') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.groups.column_software') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.groups.column_people') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">
                {{ t('webui.admin.groups.column_members_there') }}
              </th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.groups.column_synced') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.groups.column_status') }}</th>
              <th class="w-10 border-b border-line px-1 py-3">
                <span class="sr-only">{{ t('webui.admin.groups.column_actions') }}</span>
              </th>
            </tr>
            <tr v-else class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.groups.column_group') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.groups.column_who_can_join') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.groups.column_members') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.groups.column_week') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.groups.column_status') }}</th>
              <th class="w-10 border-b border-line px-1 py-3">
                <span class="sr-only">{{ t('webui.admin.groups.column_actions') }}</span>
              </th>
            </tr>
          </thead>
          <tbody v-if="!list.isPending.value">
            <tr v-for="group in rows" :key="group.id">
              <td class="border-b border-line px-2 py-2.5">
                <span class="flex items-center gap-3">
                  <img
                    v-if="group.avatar"
                    :src="group.avatar"
                    alt=""
                    class="size-10 shrink-0 rounded-[12px] object-cover"
                  />
                  <span v-else class="size-10 shrink-0 rounded-[12px]" :class="tone(group.name)" aria-hidden="true" />
                  <span class="flex min-w-0 flex-col leading-tight">
                    <RouterLink :to="{ name: 'group', params: { id: group.id } }" class="truncate font-semibold">
                      {{ group.name }}
                    </RouterLink>
                    <span v-if="group.remote" class="truncate text-caption text-mute">
                      !{{ group.remote.acct ?? group.remote.host }}
                      <template v-if="group.reports">
                        ·
                        {{ t('webui.admin.groups.open_reports', { count: formatCount(group.reports) }, group.reports) }}
                      </template>
                    </span>
                    <span v-else class="truncate text-caption text-mute">
                      {{ t('webui.admin.groups.started_by') }}
                      <RouterLink
                        v-if="group.founder?.user_id && can('users.view')"
                        :to="{ name: 'adminUser', params: { id: group.founder.user_id } }"
                        class="font-semibold text-ink-soft"
                      >
                        @{{ group.founder.acct }}
                      </RouterLink>
                      <span v-else>@{{ group.founder?.acct ?? t('webui.admin.groups.founder_unknown') }}</span>
                      <template v-if="group.handle">· !{{ group.handle }}</template>
                      <template v-if="group.reports">
                        ·
                        {{ t('webui.admin.groups.open_reports', { count: formatCount(group.reports) }, group.reports) }}
                      </template>
                    </span>
                  </span>
                </span>
              </td>
              <template v-if="group.remote">
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ group.remote.software ?? t('webui.admin.groups.unknown') }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ formatCount(group.members) }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{
                    group.remote.members_there === null
                      ? t('webui.admin.groups.unknown')
                      : compactNumber(group.remote.members_there)
                  }}
                </td>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ synced(group.remote.synced_at) }}
                </td>
              </template>
              <template v-else>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ MEMBERSHIP[group.membership] }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ formatCount(group.members) }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ formatCount(group.week) }}</td>
              </template>
              <td class="border-b border-line px-2 py-2.5">
                <span class="inline-flex items-center gap-2 font-semibold whitespace-nowrap">
                  <span class="size-2 rounded-full" :class="STATUS[group.status].dot" aria-hidden="true" />
                  {{ STATUS[group.status].label }}
                </span>
              </td>
              <td class="border-b border-line px-1 py-1 text-right">
                <DropdownMenu
                  v-if="group.status !== 'removing'"
                  :label="t('webui.admin.groups.group_actions')"
                  :width="270"
                  :title="group.name"
                >
                  <template #trigger="{ toggle, expanded }">
                    <IconButton
                      icon="ellipsis-horizontal"
                      :label="t('webui.admin.groups.manage', { name: group.name })"
                      :size="20"
                      aria-haspopup="menu"
                      :aria-expanded="expanded"
                      @click="toggle"
                    />
                  </template>
                  <DropdownItem :to="{ name: 'group', params: { id: group.id } }">
                    {{ t('webui.common.open_group') }}
                  </DropdownItem>
                  <template v-if="group.remote">
                    <DropdownItem v-if="group.remote.url" :href="group.remote.url" external>
                      {{ t('webui.admin.groups.open_on', { host: group.remote.host }) }}
                    </DropdownItem>
                    <DropdownItem
                      v-if="group.status !== 'suspended' && settings?.federation_remote"
                      @select="run(group, 'sync')"
                    >
                      {{ t('webui.admin.groups.sync_now') }}
                    </DropdownItem>
                    <DropdownItem
                      v-if="
                        group.status !== 'suspended' && settings?.federation_remote && settings.images_storage !== 'off'
                      "
                      @select="run(group, 'images')"
                    >
                      {{ t('webui.admin.groups.copy_images') }}
                    </DropdownItem>
                  </template>
                  <template v-if="group.status !== 'suspended'">
                    <DropdownItem v-if="group.status === 'hidden'" @select="run(group, 'show')">
                      {{ t('webui.admin.groups.show_in_discover') }}
                    </DropdownItem>
                    <DropdownItem v-else @select="run(group, 'hide')">
                      {{ t('webui.admin.groups.hide_from_discover') }}
                    </DropdownItem>
                    <DropdownItem tone="danger" divided @select="((suspendError = ''), (suspending = group))">
                      {{ t('webui.admin.groups.suspend_group') }}
                    </DropdownItem>
                  </template>
                  <DropdownItem v-else divided @select="run(group, 'unsuspend')">
                    {{ t('webui.admin.groups.lift_suspension') }}
                  </DropdownItem>
                  <DropdownItem v-if="group.remote" tone="danger" @select="((suspendError = ''), (removing = group))">
                    {{ t('webui.admin.groups.remove_and_leave') }}
                  </DropdownItem>
                </DropdownMenu>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
          <div v-for="n in 6" :key="n" class="h-[60px] rounded-[16px] bg-tile" />
        </div>
        <div v-else-if="!rows.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
          <span class="font-display text-title">{{ t('webui.admin.groups.empty_title') }}</span>
          <span class="text-body text-mute">
            {{
              q || filter !== 'all'
                ? t('webui.admin.groups.empty_filtered')
                : scope === 'remote'
                  ? t('webui.admin.groups.empty_remote')
                  : t('webui.admin.groups.empty_local')
            }}
          </span>
        </div>
      </div>

      <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
        <span class="flex-1 text-small text-mute">{{ t('webui.admin.groups.page', { page: formatCount(page) }) }}</span>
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
    </div>

    <ConfirmModal
      v-if="suspending"
      :title="t('webui.admin.groups.suspend_title', { name: suspending.name })"
      :body="t('webui.admin.groups.suspend_body')"
      :confirm-label="t('webui.admin.groups.suspend')"
      :pending-label="t('webui.admin.groups.suspending')"
      tone="danger"
      :pending="act.isPending.value"
      :error="suspendError"
      @confirm="run(suspending, 'suspend')"
      @close="suspending = null"
    />

    <ConfirmModal
      v-if="removing"
      :title="t('webui.admin.groups.remove_title', { name: removing.name })"
      :body="t('webui.admin.groups.remove_body', { host: removing.remote?.host ?? t('webui.admin.groups.its_server') })"
      :confirm-label="t('webui.common.remove')"
      :pending-label="t('webui.common.removing')"
      tone="danger"
      :pending="act.isPending.value"
      :error="suspendError"
      @confirm="run(removing, 'remove')"
      @close="removing = null"
    />
  </div>
</template>
