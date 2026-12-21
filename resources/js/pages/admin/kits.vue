<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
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
import { formatCount } from '@/utils/format'
const { t } = useI18n()

const FILTERS = computed<{ key: StarterKitFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'remote', label: t('webui.admin.kits.filter_remote') },
  { key: 'picked', label: t('webui.admin.kits.shown_to_new') },
  { key: 'sensitive', label: t('webui.common.sensitive') },
  { key: 'hidden', label: t('webui.admin.kits.status_hidden') },
  { key: 'reported', label: t('webui.admin.kits.filter_reported') },
])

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
  return typeof value === 'string' && FILTERS.value.some((f) => f.key === value) ? (value as StarterKitFilter) : 'all'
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
    {
      label: t('webui.admin.kits.title'),
      value: compactNumber(s.total),
      hint: t('webui.admin.kits.tile_week', { count: formatCount(s.week) }),
      dark: true,
    },
    {
      label: t('webui.admin.kits.tile_people'),
      value: compactNumber(s.people),
      hint: s.declined
        ? t('webui.admin.kits.tile_declined', { count: formatCount(s.declined) })
        : t('webui.admin.kits.tile_declined_none'),
    },
    {
      label: t('webui.admin.kits.tile_follows'),
      value: compactNumber(s.follows),
      hint: t('webui.admin.kits.tile_follows_week', { count: formatCount(s.follows_week) }),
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
    kit.declined ? t('webui.admin.kits.said_no', { count: formatCount(kit.declined) }) : null,
  ].filter((part): part is string => !!part)
}

function status(kit: AdminStarterKit): { label: string; dot: string } {
  if (kit.remote) {
    if (kit.server_blocked) {
      return { label: t('webui.admin.kits.status_blocked'), dot: 'bg-like' }
    }
    if (kit.hidden) {
      return { label: t('webui.admin.kits.status_hidden_here'), dot: 'bg-ink' }
    }
    if (kit.sensitive_by_staff) {
      return { label: t('webui.admin.kits.status_marked_sensitive'), dot: 'bg-mute' }
    }
    return { label: t('webui.admin.kits.status_from', { domain: kit.domain }), dot: 'bg-faint' }
  }
  if (kit.hidden) {
    return { label: t('webui.admin.kits.status_hidden'), dot: 'bg-ink' }
  }
  if (kit.picked) {
    return { label: t('webui.admin.kits.shown_to_new'), dot: 'bg-accent' }
  }
  if (kit.sensitive) {
    return {
      label: kit.sensitive_by_staff ? t('webui.admin.kits.status_marked_sensitive') : t('webui.common.sensitive'),
      dot: 'bg-mute',
    }
  }
  if (!kit.discoverable) {
    return { label: t('webui.admin.kits.status_off_profile'), dot: 'bg-faint' }
  }
  return { label: t('webui.common.active'), dot: 'bg-faint' }
}

function run(kit: AdminStarterKit, action: StarterKitAction) {
  if (act.isPending.value) {
    return
  }
  removeError.value = ''
  blockError.value = ''
  const copy = kit.remote
    ? {
        hide: t('webui.admin.kits.notice_remote_hide', { name: kit.name }),
        show: t('webui.admin.kits.notice_remote_show', { name: kit.name }),
        sensitive: t('webui.admin.kits.notice_remote_sensitive', { name: kit.name }),
        unsensitive: t('webui.admin.kits.notice_remote_unsensitive', { name: kit.name }),
        remove: '',
        pick: '',
        unpick: '',
        block_server: t('webui.admin.kits.notice_block_server', { domain: kit.domain }),
      }[action]
    : {
        hide: t('webui.admin.kits.notice_hide', { name: kit.name }),
        show: t('webui.admin.kits.notice_show', { name: kit.name }),
        sensitive: t('webui.admin.kits.notice_sensitive', { name: kit.name }),
        unsensitive: t('webui.admin.kits.notice_unsensitive', { name: kit.name }),
        remove: t('webui.admin.kits.notice_remove', { name: kit.name }),
        pick: t('webui.admin.kits.notice_pick', { name: kit.name }),
        unpick: t('webui.admin.kits.notice_unpick', { name: kit.name }),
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
        const message = getErrorMessage(error, t('webui.admin.kits.action_failed'))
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
        {{ t('webui.admin.kits.title') }}
      </h1>
      <p class="text-body-lg text-ink-soft">
        {{ t('webui.admin.kits.subtitle', { domain: appConfig.domain }) }}
      </p>
    </div>

    <p v-if="settings && !settings.enabled" class="rounded-[28px] bg-tile px-[22px] py-5" role="status">
      <span class="block font-semibold">{{ t('webui.admin.kits.off_title') }}</span>
      <span class="text-body text-ink-soft">
        {{ t('webui.admin.kits.off_body') }}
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
        <section
          :aria-label="t('webui.admin.kits.reported_title')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.kits.reported_title') }}</span>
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
            {{ t('webui.admin.kits.open_reports', { count: formatCount(stats.open_reports) }, stats.open_reports) }}
          </button>
          <span v-else class="text-small text-ink-soft">
            {{
              stats.reported
                ? t('webui.admin.kits.open_reports', { count: formatCount(stats.open_reports) }, stats.open_reports)
                : t('webui.admin.kits.no_reports')
            }}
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
            <span class="sr-only">{{ t('webui.admin.kits.search_label') }}</span>
            <input
              v-model="search"
              type="text"
              autocomplete="off"
              spellcheck="false"
              :placeholder="t('webui.admin.kits.search_placeholder')"
              class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
            />
          </label>
          <div role="group" :aria-label="t('webui.admin.kits.filter_label')" class="flex flex-1 flex-wrap gap-1.5">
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

        <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
          <p class="text-body-lg font-semibold">{{ t('webui.admin.kits.load_failed') }}</p>
          <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
          <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
        </div>

        <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
          <table class="w-full min-w-[640px] border-collapse text-[14px]" data-admin-kits-table>
            <thead>
              <tr class="text-left text-caption font-semibold text-mute">
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.kits.column_kit') }}</th>
                <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.kits.column_people') }}</th>
                <th class="border-b border-line px-2 py-3 text-right">
                  {{ filter === 'remote' ? t('webui.admin.kits.column_opened') : t('webui.admin.kits.column_follows') }}
                </th>
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.kits.column_status') }}</th>
                <th class="w-10 border-b border-line px-1 py-3">
                  <span class="sr-only">{{ t('webui.admin.kits.column_actions') }}</span>
                </th>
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
                        <I18nT keypath="webui.admin.kits.by_owner" tag="span" scope="global">
                          <template #owner>
                            <RouterLink
                              v-if="kit.owner?.user_id && can('users.view')"
                              :to="{ name: 'adminUser', params: { id: kit.owner.user_id } }"
                              class="font-semibold text-ink-soft"
                            >
                              @{{ kit.owner.acct }}
                            </RouterLink>
                            <span v-else>@{{ kit.owner?.acct ?? t('webui.admin.kits.owner_unknown') }}</span>
                          </template>
                        </I18nT>
                        <template v-for="part in details(kit)" :key="part">· {{ part }}</template>
                        <template v-if="kit.reports">
                          ·
                          <button
                            type="button"
                            class="font-semibold text-like hover:underline"
                            data-admin-kit-reports
                            @click="reportsFor = kit"
                          >
                            {{ t('webui.admin.kits.report_count', { count: formatCount(kit.reports) }, kit.reports) }}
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
                  <DropdownMenu :label="t('webui.admin.kits.kit_actions')" :width="250" :title="kit.name">
                    <template #trigger="{ toggle, expanded }">
                      <IconButton
                        icon="ellipsis-horizontal"
                        :label="t('webui.admin.kits.manage', { name: kit.name })"
                        :size="20"
                        aria-haspopup="menu"
                        :aria-expanded="expanded"
                        @click="toggle"
                      />
                    </template>
                    <DropdownItem :to="{ name: 'starterKit', params: { id: kit.id } }">
                      {{ t('webui.admin.kits.open_kit') }}
                    </DropdownItem>
                    <DropdownItem v-if="kit.remote && kit.remote_url" :href="kit.remote_url" external>
                      {{ t('webui.admin.kits.open_on', { domain: kit.domain }) }}
                    </DropdownItem>
                    <DropdownItem v-if="kit.reports" @select="reportsFor = kit">
                      {{ t('webui.admin.kits.see_reports', { count: formatCount(kit.reports) }, kit.reports) }}
                    </DropdownItem>
                    <template v-if="kit.remote">
                      <DropdownItem v-if="kit.hidden" @select="run(kit, 'show')">
                        {{ t('webui.admin.kits.show_here') }}
                      </DropdownItem>
                      <DropdownItem v-else @select="run(kit, 'hide')">
                        {{ t('webui.admin.kits.hide_here') }}
                      </DropdownItem>
                      <DropdownItem v-if="kit.sensitive_by_staff" @select="run(kit, 'unsensitive')">
                        {{ t('webui.admin.kits.unmark_sensitive') }}
                      </DropdownItem>
                      <DropdownItem v-else @select="run(kit, 'sensitive')">
                        {{ t('webui.admin.kits.mark_sensitive_here') }}
                      </DropdownItem>
                      <DropdownItem
                        v-if="!kit.server_blocked"
                        tone="danger"
                        divided
                        @select="((blockError = ''), (blocking = kit))"
                      >
                        {{ t('webui.admin.kits.block_title', { domain: kit.domain }) }}
                      </DropdownItem>
                    </template>
                    <template v-else>
                      <DropdownItem v-if="kit.picked" @select="run(kit, 'unpick')">
                        {{ t('webui.admin.kits.unpick') }}
                      </DropdownItem>
                      <DropdownItem
                        v-else-if="pickable(kit)"
                        :disabled="picks.length >= 5"
                        :sub="picks.length >= 5 ? t('webui.admin.kits.pick_limit') : undefined"
                        @select="run(kit, 'pick')"
                      >
                        {{ t('webui.admin.kits.pick') }}
                      </DropdownItem>
                      <DropdownItem v-if="kit.hidden" @select="run(kit, 'show')">
                        {{ t('webui.admin.kits.show_again') }}
                      </DropdownItem>
                      <DropdownItem v-else @select="run(kit, 'hide')">{{ t('webui.admin.kits.hide_it') }}</DropdownItem>
                      <DropdownItem v-if="kit.sensitive_by_staff" @select="run(kit, 'unsensitive')">
                        {{ t('webui.admin.kits.unmark_sensitive') }}
                      </DropdownItem>
                      <DropdownItem v-else @select="run(kit, 'sensitive')">
                        {{ t('webui.admin.kits.mark_sensitive') }}
                      </DropdownItem>
                      <DropdownItem tone="danger" divided @select="((removeError = ''), (removing = kit))">
                        {{ t('webui.admin.kits.remove_kit') }}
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
            <span class="font-display text-title">{{ t('webui.admin.kits.empty_title') }}</span>
            <span class="text-body text-mute">
              {{ q || filter !== 'all' ? t('webui.admin.kits.empty_filtered') : t('webui.admin.kits.empty_body') }}
            </span>
          </div>
        </div>

        <div v-if="page > 1 || meta?.has_more" class="flex flex-wrap items-center gap-2.5">
          <span class="flex-1 text-small text-mute">{{ t('webui.admin.kits.page', { page: formatCount(page) }) }}</span>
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
      :title="t('webui.admin.kits.block_title', { domain: blocking.domain })"
      :body="t('webui.admin.kits.block_body', { domain: blocking.domain })"
      :confirm-label="t('webui.common.block')"
      :pending-label="t('webui.common.blocking')"
      tone="danger"
      :pending="act.isPending.value"
      :error="blockError"
      @confirm="run(blocking, 'block_server')"
      @close="blocking = null"
    />

    <ConfirmModal
      v-if="removing"
      :title="t('webui.admin.kits.remove_title', { name: removing.name })"
      :body="t('webui.admin.kits.remove_body', { count: formatCount(removing.people) }, removing.people)"
      :confirm-label="t('webui.common.remove')"
      :pending-label="t('webui.common.removing')"
      tone="danger"
      :pending="act.isPending.value"
      :error="removeError"
      @confirm="run(removing, 'remove')"
      @close="removing = null"
    />
  </div>
</template>
