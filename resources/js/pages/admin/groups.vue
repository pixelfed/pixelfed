<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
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
import { formatCount, pluralize, timeAgo } from '@/utils/format'

type GroupTab = GroupScope | 'settings'

const TABS: { key: GroupTab; label: string }[] = [
  { key: 'local', label: 'Groups here' },
  { key: 'remote', label: 'From other servers' },
  { key: 'settings', label: 'Settings' },
]

const FILTERS: { key: GroupFilter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'public', label: 'Public' },
  { key: 'local', label: 'Server only' },
  { key: 'private', label: 'Private' },
  { key: 'federated', label: 'Federated' },
  { key: 'flagged', label: 'Hidden or suspended' },
  { key: 'reported', label: 'Reported' },
]

const REMOTE_FILTERS: { key: RemoteGroupFilter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'lemmy', label: 'Lemmy' },
  { key: 'piefed', label: 'PieFed' },
  { key: 'mbin', label: 'Mbin' },
  { key: 'other', label: 'Other' },
  { key: 'flagged', label: 'Hidden or suspended' },
]

const MEMBERSHIP: Record<AdminGroup['membership'], string> = {
  public: 'Anyone',
  local: 'Server only',
  private: 'Approval needed',
}

const STATUS: Record<AdminGroup['status'], { label: string; dot: string }> = {
  active: { label: 'Active', dot: 'bg-faint' },
  hidden: { label: 'Hidden from Discover', dot: 'bg-mute' },
  suspended: { label: 'Suspended', dot: 'bg-ink' },
  removing: { label: 'Removing', dot: 'bg-like' },
}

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
    return typeof value === 'string' && TABS.some((t) => t.key === value) ? (value as GroupTab) : 'local'
  },
  set: (value) => setQuery({ tab: value === 'local' ? null : value, filter: null, q: null, page: null }),
})
const scope = computed<GroupScope>(() => (tab.value === 'remote' ? 'remote' : 'local'))
const filters = computed(() => (scope.value === 'remote' ? REMOTE_FILTERS : FILTERS))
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
    { label: 'Groups here', value: compactNumber(s.total), hint: `+${formatCount(s.week)} this week`, dark: true },
    {
      label: 'From other servers',
      value: compactNumber(s.remote),
      hint: `${pluralize(s.remote_people, 'person', 'people')} here in them`,
    },
    {
      label: 'Active this week',
      value: compactNumber(s.active),
      hint: pluralize(s.interactions, 'post and comment', 'posts and comments'),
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
    hide: `${group.name} is hidden from Discover.`,
    show: `${group.name} shows in Discover again.`,
    suspend: `${group.name} is suspended.`,
    unsuspend: `${group.name} is no longer suspended.`,
    sync: `Syncing ${group.name} from ${group.remote?.host ?? 'its server'}.`,
    images: `Copying images from ${group.name} in the background.`,
    remove: `Removing ${group.name}. Everyone here leaves it, then its posts and images are deleted.`,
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
        const message = getErrorMessage(error, 'That change could not be saved.')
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
  return value ? timeAgo(value) : 'Never'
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
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Groups</h1>
      <p class="text-body-lg text-ink-soft">Communities on {{ appConfig.domain }} and the ones people join elsewhere</p>
    </div>

    <p v-if="settings && !settings.enabled" class="rounded-[28px] bg-tile px-[22px] py-5" role="status">
      <span class="block font-semibold">Groups are turned off</span>
      <span class="text-body text-ink-soft">People cannot see or join groups. Turn them on in Settings.</span>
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
        <section aria-label="Reported groups" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Reported groups</span>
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
            Show them
          </button>
          <span v-else class="text-small text-ink-soft">No open reports inside groups</span>
        </section>
      </template>
      <template v-else>
        <div v-for="n in 4" :key="n" class="h-[130px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <SegmentedTabs v-model="tab" :options="TABS" label="Groups here, from other servers, or settings" />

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
        <span class="font-semibold">Joining groups on other servers is off.</span>
        These stay readable for the people in them, but they do not update until it is on again.
      </p>

      <div class="flex flex-wrap items-center gap-2.5">
        <label
          class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[260px]"
        >
          <AppIcon name="search-outline" :size="18" />
          <span class="sr-only">{{ tab === 'remote' ? 'Search groups or servers' : 'Search groups' }}</span>
          <input
            v-model="search"
            type="text"
            autocomplete="off"
            spellcheck="false"
            :placeholder="tab === 'remote' ? 'Find a group or server' : 'Find a group'"
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
          />
        </label>
        <div role="group" aria-label="Filter groups" class="flex flex-1 flex-wrap gap-1.5">
          <button
            v-for="f in filters"
            :key="f.key"
            type="button"
            :aria-pressed="filter === f.key"
            class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
            :class="filter === f.key ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft hover:bg-tile'"
            @click="setQuery({ filter: f.key === 'all' ? null : f.key, page: null })"
          >
            {{ f.label }}
          </button>
        </div>
      </div>

      <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
        <p class="text-body-lg font-semibold">Groups could not be loaded.</p>
        <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
        <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
      </div>

      <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
        <table class="w-full min-w-[760px] border-collapse text-[14px]" :data-admin-groups="scope">
          <thead>
            <tr v-if="scope === 'remote'" class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">Group</th>
              <th class="border-b border-line px-2 py-3">Software</th>
              <th class="border-b border-line px-2 py-3 text-right">People here</th>
              <th class="border-b border-line px-2 py-3 text-right">Members there</th>
              <th class="border-b border-line px-2 py-3">Last synced</th>
              <th class="border-b border-line px-2 py-3">Status</th>
              <th class="w-10 border-b border-line px-1 py-3"><span class="sr-only">Actions</span></th>
            </tr>
            <tr v-else class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">Group</th>
              <th class="border-b border-line px-2 py-3">Who can join</th>
              <th class="border-b border-line px-2 py-3 text-right">Members</th>
              <th class="border-b border-line px-2 py-3 text-right">This week</th>
              <th class="border-b border-line px-2 py-3">Status</th>
              <th class="w-10 border-b border-line px-1 py-3"><span class="sr-only">Actions</span></th>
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
                        · {{ pluralize(group.reports, 'open report', 'open reports') }}
                      </template>
                    </span>
                    <span v-else class="truncate text-caption text-mute">
                      Started by
                      <RouterLink
                        v-if="group.founder?.user_id && can('users.view')"
                        :to="{ name: 'adminUser', params: { id: group.founder.user_id } }"
                        class="font-semibold text-ink-soft"
                      >
                        @{{ group.founder.acct }}
                      </RouterLink>
                      <span v-else>@{{ group.founder?.acct ?? 'unknown' }}</span>
                      <template v-if="group.handle">· !{{ group.handle }}</template>
                      <template v-if="group.reports">
                        · {{ pluralize(group.reports, 'open report', 'open reports') }}
                      </template>
                    </span>
                  </span>
                </span>
              </td>
              <template v-if="group.remote">
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ group.remote.software ?? 'Unknown' }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ formatCount(group.members) }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ group.remote.members_there === null ? 'Unknown' : compactNumber(group.remote.members_there) }}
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
                <DropdownMenu v-if="group.status !== 'removing'" label="Group actions" :width="270" :title="group.name">
                  <template #trigger="{ toggle, expanded }">
                    <IconButton
                      icon="ellipsis-horizontal"
                      :label="`Manage ${group.name}`"
                      :size="20"
                      aria-haspopup="menu"
                      :aria-expanded="expanded"
                      @click="toggle"
                    />
                  </template>
                  <DropdownItem :to="{ name: 'group', params: { id: group.id } }">Open group</DropdownItem>
                  <template v-if="group.remote">
                    <DropdownItem v-if="group.remote.url" :href="group.remote.url" external>
                      Open on {{ group.remote.host }}
                    </DropdownItem>
                    <DropdownItem
                      v-if="group.status !== 'suspended' && settings?.federation_remote"
                      @select="run(group, 'sync')"
                    >
                      Sync now
                    </DropdownItem>
                    <DropdownItem
                      v-if="
                        group.status !== 'suspended' && settings?.federation_remote && settings.images_storage !== 'off'
                      "
                      @select="run(group, 'images')"
                    >
                      Copy its images here
                    </DropdownItem>
                  </template>
                  <template v-if="group.status !== 'suspended'">
                    <DropdownItem v-if="group.status === 'hidden'" @select="run(group, 'show')">
                      Show in Discover
                    </DropdownItem>
                    <DropdownItem v-else @select="run(group, 'hide')">Hide from Discover</DropdownItem>
                    <DropdownItem tone="danger" divided @select="((suspendError = ''), (suspending = group))">
                      Suspend group
                    </DropdownItem>
                  </template>
                  <DropdownItem v-else divided @select="run(group, 'unsuspend')">Lift suspension</DropdownItem>
                  <DropdownItem v-if="group.remote" tone="danger" @select="((suspendError = ''), (removing = group))">
                    Remove and leave for everyone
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
          <span class="font-display text-title">No groups</span>
          <span class="text-body text-mute">
            {{
              q || filter !== 'all'
                ? 'Nothing matches this search or filter.'
                : scope === 'remote'
                  ? 'Groups people here join on other servers show up here.'
                  : 'Groups people start show up here.'
            }}
          </span>
        </div>
      </div>

      <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
        <span class="flex-1 text-small text-mute">Page {{ formatCount(page) }}</span>
        <button
          type="button"
          :class="secondaryButton"
          :disabled="page <= 1"
          @click="setQuery({ page: page > 2 ? String(page - 1) : null })"
        >
          Previous
        </button>
        <button
          type="button"
          :class="secondaryButton"
          :disabled="!meta?.has_more"
          @click="setQuery({ page: String(page + 1) })"
        >
          Next
        </button>
      </div>
    </div>

    <ConfirmModal
      v-if="suspending"
      :title="`Suspend ${suspending.name}`"
      body="The group and its posts are hidden from everyone, including its members. You can lift the suspension later."
      confirm-label="Suspend"
      pending-label="Suspending"
      tone="danger"
      :pending="act.isPending.value"
      :error="suspendError"
      @confirm="run(suspending, 'suspend')"
      @close="suspending = null"
    />

    <ConfirmModal
      v-if="removing"
      :title="`Remove ${removing.name}`"
      :body="`Everyone here leaves the group on ${removing.remote?.host ?? 'its server'}, and its posts, comments and images are deleted from this server. People can join it again later.`"
      confirm-label="Remove"
      pending-label="Removing"
      tone="danger"
      :pending="act.isPending.value"
      :error="suspendError"
      @confirm="run(removing, 'remove')"
      @close="removing = null"
    />
  </div>
</template>
