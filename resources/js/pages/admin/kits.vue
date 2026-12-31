<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import IconButton from '@/components/IconButton.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import StarterKitPicksPanel from '@/components/admin/StarterKitPicksPanel.vue'
import StarterKitReportsPanel from '@/components/admin/StarterKitReportsPanel.vue'
import StarterKitSettingsPanel from '@/components/admin/StarterKitSettingsPanel.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useStarterKitAction, useStarterKits } from '@/composables/useAdminContent'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminStarterKit, StarterKitAction, StarterKitFilter } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, pluralize } from '@/utils/format'

const FILTERS: { key: StarterKitFilter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'remote', label: 'From other servers' },
  { key: 'picked', label: 'Shown to new people' },
  { key: 'sensitive', label: 'Sensitive' },
  { key: 'hidden', label: 'Hidden' },
  { key: 'reported', label: 'Reported' },
]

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

const filter = computed<StarterKitFilter>(() => {
  const value = route.query.filter
  return typeof value === 'string' && FILTERS.some((f) => f.key === value) ? (value as StarterKitFilter) : 'all'
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))
const page = computed(() => Math.max(1, Number(route.query.page) || 1))

const list = useStarterKits(filter, q, page)
const act = useStarterKitAction()

const search = ref(q.value)
const notice = ref('')
const removing = ref<AdminStarterKit | null>(null)
const reportsFor = ref<AdminStarterKit | null>(null)
const blocking = ref<AdminStarterKit | null>(null)
const removeError = ref('')
const blockError = ref('')
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const rows = computed(() => list.data.value?.data ?? [])
const stats = computed(() => list.data.value?.stats ?? null)
const settings = computed(() => list.data.value?.settings ?? null)
const meta = computed(() => list.data.value?.meta ?? null)
const picks = computed(() => list.data.value?.picks ?? [])
const pickable = (kit: AdminStarterKit) =>
  !kit.remote && !kit.hidden && !kit.sensitive && kit.discoverable && kit.people > 0

const languages = (() => {
  try {
    return new Intl.DisplayNames(['en'], { type: 'language' })
  } catch {
    return null
  }
})()

const tiles = computed(() => {
  const s = stats.value
  if (!s) {
    return []
  }
  return [
    { label: 'Starter kits', value: compactNumber(s.total), hint: `+${formatCount(s.week)} this week`, dark: true },
    {
      label: 'People in kits',
      value: compactNumber(s.people),
      hint: s.declined ? `${formatCount(s.declined)} said no to being added` : 'Nobody has said no yet',
    },
    {
      label: 'Follows from kits',
      value: compactNumber(s.follows),
      hint: `${formatCount(s.follows_week)} this week`,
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

function language(code: string | null): string | null {
  if (!code) {
    return null
  }
  try {
    return languages?.of(code) ?? code
  } catch {
    return code
  }
}

function details(kit: AdminStarterKit): string[] {
  return [
    language(kit.language),
    kit.topic ? `#${kit.topic}` : null,
    kit.declined ? `${formatCount(kit.declined)} said no` : null,
  ].filter((part): part is string => !!part)
}

function status(kit: AdminStarterKit): { label: string; dot: string } {
  if (kit.remote) {
    if (kit.server_blocked) {
      return { label: 'Server blocked', dot: 'bg-like' }
    }
    if (kit.hidden) {
      return { label: 'Hidden here', dot: 'bg-ink' }
    }
    if (kit.sensitive_by_staff) {
      return { label: 'Marked sensitive', dot: 'bg-mute' }
    }
    return { label: `From ${kit.domain}`, dot: 'bg-faint' }
  }
  if (kit.hidden) {
    return { label: 'Hidden', dot: 'bg-ink' }
  }
  if (kit.picked) {
    return { label: 'Shown to new people', dot: 'bg-accent' }
  }
  if (kit.sensitive) {
    return { label: kit.sensitive_by_staff ? 'Marked sensitive' : 'Sensitive', dot: 'bg-mute' }
  }
  if (!kit.discoverable) {
    return { label: 'Off their profile', dot: 'bg-faint' }
  }
  return { label: 'Active', dot: 'bg-faint' }
}

function run(kit: AdminStarterKit, action: StarterKitAction) {
  if (act.isPending.value) {
    return
  }
  removeError.value = ''
  blockError.value = ''
  const copy = kit.remote
    ? {
        hide: `${kit.name} is hidden here.`,
        show: `${kit.name} can be seen here again.`,
        sensitive: `${kit.name} is marked sensitive here.`,
        unsensitive: `${kit.name} is no longer marked sensitive here.`,
        remove: '',
        pick: '',
        unpick: '',
        block_server: `Kits from ${kit.domain} can't be opened here now.`,
      }[action]
    : {
        hide: `${kit.name} is hidden. Only its owner can see it now, and they were told.`,
        show: `${kit.name} can be seen again.`,
        sensitive: `${kit.name} is marked sensitive, and its owner was told.`,
        unsensitive: `${kit.name} is no longer marked sensitive.`,
        remove: `${kit.name} was removed, and its owner was told.`,
        pick: `${kit.name} is shown to new people now, and its owner was told.`,
        unpick: `${kit.name} is no longer shown to new people.`,
        block_server: '',
      }[action]
  act.mutate(
    { id: kit.id, action },
    {
      onSuccess: () => {
        removing.value = null
        reportsFor.value = null
        blocking.value = null
        showNotice(copy)
      },
      onError: (error) => {
        const message = getErrorMessage(error, 'That change could not be saved.')
        if (action === 'remove') {
          removeError.value = message
        } else if (action === 'block_server') {
          blockError.value = message
        } else {
          showNotice(message)
        }
      },
    },
  )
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
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6" data-admin-kits>
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
        Starter kits
      </h1>
      <p class="text-body-lg text-ink-soft">
        Lists of people to follow that people on {{ appConfig.domain }} put together
      </p>
    </div>

    <p v-if="settings && !settings.enabled" class="rounded-[28px] bg-tile px-[22px] py-5" role="status">
      <span class="block font-semibold">Starter kits are turned off</span>
      <span class="text-body text-ink-soft">
        Nobody can see, follow or make kits. Kits people made are kept for when they are on again.
      </span>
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
        <section aria-label="Reported kits" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Reported kits</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(stats.reported) }}
          </span>
          <button
            v-if="stats.reported && filter !== 'reported'"
            type="button"
            :class="textButton"
            class="mt-auto self-start"
            @click="setQuery({ filter: 'reported', q: null, page: null })"
          >
            {{ pluralize(stats.open_reports, 'open report', 'open reports') }}
          </button>
          <span v-else class="text-small text-ink-soft">
            {{ stats.reported ? pluralize(stats.open_reports, 'open report', 'open reports') : 'No open reports' }}
          </span>
        </section>
      </template>
      <template v-else>
        <div v-for="n in 4" :key="n" class="h-[130px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
      <div class="flex min-w-0 flex-col gap-3.5">
        <div class="flex flex-wrap items-center gap-2.5">
          <label
            class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[260px]"
          >
            <AppIcon name="search-outline" :size="18" />
            <span class="sr-only">Search kits or people</span>
            <input
              v-model="search"
              type="text"
              autocomplete="off"
              spellcheck="false"
              placeholder="Find a kit or person"
              class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
            />
          </label>
          <div role="group" aria-label="Filter kits" class="flex flex-1 flex-wrap gap-1.5">
            <button
              v-for="f in FILTERS"
              :key="f.key"
              type="button"
              :aria-pressed="filter === f.key"
              class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
              :class="
                filter === f.key ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft hover:bg-tile'
              "
              @click="setQuery({ filter: f.key === 'all' ? null : f.key, page: null })"
            >
              {{ f.label }}
            </button>
          </div>
        </div>

        <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
          <p class="text-body-lg font-semibold">Starter kits could not be loaded.</p>
          <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
          <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
        </div>

        <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
          <table class="w-full min-w-[640px] border-collapse text-[14px]" data-admin-kits-table>
            <thead>
              <tr class="text-left text-caption font-semibold text-mute">
                <th class="border-b border-line px-2 py-3">Kit</th>
                <th class="border-b border-line px-2 py-3 text-right">People</th>
                <th class="border-b border-line px-2 py-3 text-right">
                  {{ filter === 'remote' ? 'Opened' : 'Follows' }}
                </th>
                <th class="border-b border-line px-2 py-3">Status</th>
                <th class="w-10 border-b border-line px-1 py-3"><span class="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody v-if="!list.isPending.value">
              <tr v-for="kit in rows" :key="kit.id" :data-admin-kit="kit.id">
                <td class="border-b border-line px-2 py-2.5">
                  <span class="flex items-center gap-3">
                    <span class="relative shrink-0">
                      <span class="block size-10 rounded-[12px]" :class="tone(kit.name)" aria-hidden="true" />
                      <Avatar
                        v-if="kit.owner"
                        :src="kit.owner.avatar"
                        :name="kit.owner.acct ?? ''"
                        :size="20"
                        class="absolute -right-1.5 -bottom-1.5 ring-2 ring-bg"
                      />
                    </span>
                    <span class="flex min-w-0 flex-col leading-tight">
                      <RouterLink :to="{ name: 'starterKit', params: { id: kit.id } }" class="truncate font-semibold">
                        {{ kit.name }}
                      </RouterLink>
                      <span class="truncate text-caption text-mute">
                        by
                        <RouterLink
                          v-if="kit.owner?.user_id && can('users.view')"
                          :to="{ name: 'adminUser', params: { id: kit.owner.user_id } }"
                          class="font-semibold text-ink-soft"
                        >
                          @{{ kit.owner.acct }}
                        </RouterLink>
                        <span v-else>@{{ kit.owner?.acct ?? 'unknown' }}</span>
                        <template v-for="part in details(kit)" :key="part">· {{ part }}</template>
                        <template v-if="kit.reports">
                          ·
                          <button
                            type="button"
                            class="font-semibold text-like hover:underline"
                            data-admin-kit-reports
                            @click="reportsFor = kit"
                          >
                            {{ pluralize(kit.reports, 'report', 'reports') }}
                          </button>
                        </template>
                      </span>
                    </span>
                  </span>
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ formatCount(kit.people) }}</td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ formatCount(filter === 'remote' ? kit.opens : kit.follows) }}
                </td>
                <td class="border-b border-line px-2 py-2.5">
                  <span class="inline-flex items-center gap-2 font-semibold whitespace-nowrap" data-admin-kit-status>
                    <span class="size-2 rounded-full" :class="status(kit).dot" aria-hidden="true" />
                    {{ status(kit).label }}
                  </span>
                </td>
                <td class="border-b border-line px-1 py-1 text-right">
                  <DropdownMenu label="Kit actions" :width="250" :title="kit.name">
                    <template #trigger="{ toggle, expanded }">
                      <IconButton
                        icon="ellipsis-horizontal"
                        :label="`Manage ${kit.name}`"
                        :size="20"
                        aria-haspopup="menu"
                        :aria-expanded="expanded"
                        @click="toggle"
                      />
                    </template>
                    <DropdownItem :to="{ name: 'starterKit', params: { id: kit.id } }">Open kit</DropdownItem>
                    <DropdownItem v-if="kit.remote && kit.remote_url" :href="kit.remote_url" external>
                      Open on {{ kit.domain }}
                    </DropdownItem>
                    <DropdownItem v-if="kit.reports" @select="reportsFor = kit">
                      See {{ pluralize(kit.reports, 'report', 'reports') }}
                    </DropdownItem>
                    <template v-if="kit.remote">
                      <DropdownItem v-if="kit.hidden" @select="run(kit, 'show')">Show it here again</DropdownItem>
                      <DropdownItem v-else @select="run(kit, 'hide')">Hide it here</DropdownItem>
                      <DropdownItem v-if="kit.sensitive_by_staff" @select="run(kit, 'unsensitive')">
                        Remove sensitive mark
                      </DropdownItem>
                      <DropdownItem v-else @select="run(kit, 'sensitive')">Mark sensitive here</DropdownItem>
                      <DropdownItem
                        v-if="!kit.server_blocked"
                        tone="danger"
                        divided
                        @select="((blockError = ''), (blocking = kit))"
                      >
                        Block kits from {{ kit.domain }}
                      </DropdownItem>
                    </template>
                    <template v-else>
                      <DropdownItem v-if="kit.picked" @select="run(kit, 'unpick')">
                        Stop showing to new people
                      </DropdownItem>
                      <DropdownItem
                        v-else-if="pickable(kit)"
                        :disabled="picks.length >= 5"
                        :sub="picks.length >= 5 ? 'Up to 5 kits. Remove one first.' : undefined"
                        @select="run(kit, 'pick')"
                      >
                        Show to new people
                      </DropdownItem>
                      <DropdownItem v-if="kit.hidden" @select="run(kit, 'show')">Show it again</DropdownItem>
                      <DropdownItem v-else @select="run(kit, 'hide')">Hide it</DropdownItem>
                      <DropdownItem v-if="kit.sensitive_by_staff" @select="run(kit, 'unsensitive')">
                        Remove sensitive mark
                      </DropdownItem>
                      <DropdownItem v-else @select="run(kit, 'sensitive')">Mark sensitive</DropdownItem>
                      <DropdownItem tone="danger" divided @select="((removeError = ''), (removing = kit))">
                        Remove kit
                      </DropdownItem>
                    </template>
                  </DropdownMenu>
                </td>
              </tr>
            </tbody>
          </table>
          <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
            <div v-for="n in 6" :key="n" class="h-[60px] rounded-[16px] bg-tile" />
          </div>
          <div v-else-if="!rows.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
            <span class="font-display text-title">No starter kits</span>
            <span class="text-body text-mute">
              {{ q || filter !== 'all' ? 'Nothing matches this search or filter.' : 'Kits people make show up here.' }}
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

      <div class="flex flex-col gap-4">
        <StarterKitSettingsPanel v-if="settings" :settings="settings" />
        <div v-else class="h-[340px] rounded-[28px] bg-tile" aria-busy="true" />
        <StarterKitPicksPanel v-if="list.data.value" :picks="picks" />
      </div>
    </div>

    <StarterKitReportsPanel
      v-if="reportsFor && !removing && !blocking"
      :kit="reportsFor"
      :pending="act.isPending.value"
      @act="(action) => reportsFor && run(reportsFor, action)"
      @remove="((removeError = ''), (removing = reportsFor))"
      @block="((blockError = ''), (blocking = reportsFor))"
      @close="reportsFor = null"
    />

    <ConfirmModal
      v-if="blocking"
      :title="`Block kits from ${blocking.domain}`"
      :body="`People here can't open kits from ${blocking.domain} anymore, and the ones already opened stop showing. You can undo this in Starter kit settings.`"
      confirm-label="Block"
      pending-label="Blocking"
      tone="danger"
      :pending="act.isPending.value"
      :error="blockError"
      @confirm="run(blocking, 'block_server')"
      @close="blocking = null"
    />

    <ConfirmModal
      v-if="removing"
      :title="`Remove ${removing.name}`"
      :body="`The kit is deleted for everyone, including other servers that have it. Its owner is told, and the ${pluralize(removing.people, 'person', 'people')} in it stay where they are.`"
      confirm-label="Remove"
      pending-label="Removing"
      tone="danger"
      :pending="act.isPending.value"
      :error="removeError"
      @confirm="run(removing, 'remove')"
      @close="removing = null"
    />
  </div>
</template>
