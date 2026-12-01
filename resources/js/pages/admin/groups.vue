<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import IconButton from '@/components/IconButton.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useGroupAction, useGroups, useGroupSettings } from '@/composables/useAdminContent'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminGroup, GroupAction, GroupCreateMode, GroupFilter } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { selectClass, secondaryButton, textButton } from '@/utils/form'
import { formatCount, pluralize } from '@/utils/format'

const FILTERS: { key: GroupFilter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'public', label: 'Public' },
  { key: 'local', label: 'Server only' },
  { key: 'private', label: 'Private' },
  { key: 'flagged', label: 'Hidden or suspended' },
  { key: 'reported', label: 'Reported' },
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

const filter = computed<GroupFilter>(() => {
  const value = route.query.filter
  return typeof value === 'string' && FILTERS.some((f) => f.key === value) ? (value as GroupFilter) : 'all'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const list = useGroups(filter, q, page)
const act = useGroupAction()
const saveSettings = useGroupSettings()

const search = ref(q.value)
const notice = ref('')
const suspending = ref<AdminGroup | null>(null)
const suspendError = ref('')
const form = ref({
  enabled: true,
  federation: true,
  create_mode: 'everyone' as GroupCreateMode,
  create_max: 10,
  member_max: 0,
})
const settingsError = ref('')
const settingsSaved = ref(false)
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const rows = computed(() => list.data.value?.data ?? [])
const stats = computed(() => list.data.value?.stats ?? null)
const settings = computed(() => list.data.value?.settings ?? null)
const meta = computed(() => list.data.value?.meta ?? null)

const modes = computed<{ key: GroupCreateMode; label: string }[]>(() => [
  { key: 'everyone', label: 'Everyone' },
  { key: 'established', label: `Accounts older than ${settings.value?.established_days ?? 7} days` },
  { key: 'staff', label: 'Staff only' },
  { key: 'nobody', label: 'Nobody' },
])

const createMaxValid = computed(
  () => Number.isInteger(form.value.create_max) && form.value.create_max >= 1 && form.value.create_max <= 1000,
)
const memberMaxValid = computed(
  () => Number.isInteger(form.value.member_max) && form.value.member_max >= 0 && form.value.member_max <= 1000000,
)

const dirty = computed(() => {
  const s = settings.value
  if (!s) {
    return false
  }
  return (
    form.value.enabled !== s.enabled ||
    form.value.federation !== s.federation ||
    form.value.create_mode !== s.create_mode ||
    form.value.create_max !== s.create_max ||
    form.value.member_max !== s.member_max
  )
})

const tiles = computed(() => {
  const s = stats.value
  if (!s) {
    return []
  }
  return [
    { label: 'Groups', value: compactNumber(s.total), hint: `+${formatCount(s.week)} this week`, dark: true },
    {
      label: 'Active this week',
      value: compactNumber(s.active),
      hint: pluralize(s.interactions, 'post and comment', 'posts and comments'),
    },
    { label: 'Private or server only', value: `${s.closed_share}%`, hint: pluralize(s.closed, 'group', 'groups') },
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
  }[action]
  act.mutate(
    { id: group.id, action },
    {
      onSuccess: () => {
        suspending.value = null
        showNotice(copy)
      },
      onError: (error) => {
        const message = getErrorMessage(error, 'That change could not be saved.')
        if (action === 'suspend') {
          suspendError.value = message
        } else {
          showNotice(message)
        }
      },
    },
  )
}

function submitSettings() {
  if (!dirty.value || !createMaxValid.value || !memberMaxValid.value || saveSettings.isPending.value) {
    return
  }
  settingsError.value = ''
  settingsSaved.value = false
  saveSettings.mutate(
    { ...form.value },
    {
      onSuccess: () => {
        settingsSaved.value = true
      },
      onError: (error) => {
        settingsError.value = getErrorMessage(error, 'The settings could not be saved.')
      },
    },
  )
}

watch(
  settings,
  (value) => {
    if (value && !saveSettings.isPending.value) {
      form.value = {
        enabled: value.enabled,
        federation: value.federation,
        create_mode: value.create_mode,
        create_max: value.create_max,
        member_max: value.member_max,
      }
    }
  },
  { immediate: true },
)

watch(form, () => (settingsSaved.value = false), { deep: true })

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
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Groups</h1>
      <p class="text-body-lg text-ink-soft">Communities on {{ appConfig.domain }} and who can start them</p>
    </div>

    <p v-if="settings && !settings.enabled" class="rounded-[28px] bg-tile px-[22px] py-5" role="status">
      <span class="block font-semibold">Groups are turned off</span>
      <span class="text-body text-ink-soft">People cannot see or join groups. Turn them on in Group settings.</span>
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
            @click="setQuery({ filter: 'reported', page: null })"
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

    <div class="flex flex-wrap items-start gap-5">
      <div class="flex min-w-0 flex-[3_1_640px] flex-col gap-3.5">
        <div class="flex flex-wrap items-center gap-2.5">
          <label
            class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[260px]"
          >
            <AppIcon name="search-outline" :size="18" />
            <span class="sr-only">Search groups</span>
            <input
              v-model="search"
              type="text"
              autocomplete="off"
              spellcheck="false"
              placeholder="Find a group"
              class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
            />
          </label>
          <div role="group" aria-label="Filter groups" class="flex flex-1 flex-wrap gap-1.5">
            <button
              v-for="f in FILTERS"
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

        <p
          v-if="notice"
          role="status"
          class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
        >
          {{ notice }}
        </p>

        <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
          <p class="text-body-lg font-semibold">Groups could not be loaded.</p>
          <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
          <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
        </div>

        <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
          <table class="w-full min-w-[760px] border-collapse text-[14px]">
            <thead>
              <tr class="text-left text-caption font-semibold text-mute">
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
                      <span class="truncate text-caption text-mute">
                        Started by
                        <RouterLink
                          v-if="group.founder?.user_id && can('users.view')"
                          :to="{ name: 'adminUser', params: { id: group.founder.user_id } }"
                          class="font-semibold text-ink-soft"
                        >
                          @{{ group.founder.acct }}
                        </RouterLink>
                        <span v-else>@{{ group.founder?.acct ?? 'unknown' }}</span>
                        <template v-if="group.reports">
                          · {{ pluralize(group.reports, 'open report', 'open reports') }}
                        </template>
                      </span>
                    </span>
                  </span>
                </td>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ MEMBERSHIP[group.membership] }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ formatCount(group.members) }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ formatCount(group.week) }}</td>
                <td class="border-b border-line px-2 py-2.5">
                  <span class="inline-flex items-center gap-2 font-semibold whitespace-nowrap">
                    <span class="size-2 rounded-full" :class="STATUS[group.status].dot" aria-hidden="true" />
                    {{ STATUS[group.status].label }}
                  </span>
                </td>
                <td class="border-b border-line px-1 py-1 text-right">
                  <DropdownMenu label="Group actions" :width="250" :title="group.name">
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
                q || filter !== 'all' ? 'Nothing matches this search or filter.' : 'Groups people start show up here.'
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

      <aside
        aria-labelledby="groups-settings"
        class="flex min-w-0 flex-[1_1_300px] flex-col rounded-[28px] bg-tile p-[22px]"
      >
        <h2 id="groups-settings" class="mb-2 text-title">Group settings</h2>
        <form v-if="settings" class="flex flex-col" @submit.prevent="submitSettings">
          <div class="flex items-center gap-3.5 border-t border-line py-3">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">Groups</span>
              <span class="text-small text-mute">Turn off to hide groups everywhere</span>
            </span>
            <AdminSwitch :checked="form.enabled" label="Groups" @toggle="form.enabled = !form.enabled" />
          </div>
          <div class="flex items-center gap-3.5 border-t border-line py-3">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">Groups from other servers</span>
              <span class="text-small text-mute">Groups do not federate yet. This takes effect when they do.</span>
            </span>
            <AdminSwitch
              :checked="form.federation"
              label="Groups from other servers"
              @toggle="form.federation = !form.federation"
            />
          </div>
          <label class="flex flex-col gap-1.5 border-t border-line py-3 font-semibold">
            Who can start a group
            <select v-model="form.create_mode" :class="selectClass" class="bg-surface font-normal">
              <option v-for="mode in modes" :key="mode.key" :value="mode.key">{{ mode.label }}</option>
            </select>
          </label>
          <div class="grid grid-cols-2 items-end gap-2.5 border-t border-line py-3">
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Groups per person
              <input
                v-model.number="form.create_max"
                type="number"
                min="1"
                max="1000"
                inputmode="numeric"
                class="h-11 rounded-[12px] border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums"
                :aria-invalid="!createMaxValid"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Members per group
              <input
                v-model.number="form.member_max"
                type="number"
                min="0"
                max="1000000"
                inputmode="numeric"
                class="h-11 rounded-[12px] border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums"
                :aria-invalid="!memberMaxValid"
              />
            </label>
            <p class="col-span-2 text-small text-mute">
              Groups per person is how many one person can start. Admins have no limit. 0 members means no limit, and
              the member limit applies when people join or get approved.
            </p>
          </div>
          <p v-if="settingsError" class="text-small text-like" role="alert">{{ settingsError }}</p>
          <p v-else-if="settingsSaved" class="text-small text-ink-soft" role="status">Saved.</p>
          <button
            type="submit"
            class="mt-1 h-12 rounded-full bg-ink font-semibold text-bg disabled:opacity-40"
            :disabled="!dirty || !createMaxValid || !memberMaxValid || saveSettings.isPending.value"
          >
            {{ saveSettings.isPending.value ? 'Saving' : 'Save' }}
          </button>
        </form>
        <div v-else class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 5" :key="n" class="h-12 rounded-[14px] bg-screen" />
        </div>
      </aside>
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
  </div>
</template>
