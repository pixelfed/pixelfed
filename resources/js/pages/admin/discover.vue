<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import IconButton from '@/components/IconButton.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import DiscoverCategories from '@/components/admin/DiscoverCategories.vue'
import DiscoverKeepOutModal from '@/components/admin/DiscoverKeepOutModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import {
  useAdminDiscover,
  useAdminDiscoverHidden,
  useAdminDiscoverPreview,
  useRankDiscover,
  useRemoveFromDiscover,
  useRestoreToDiscover,
  useSaveDiscoverSettings,
} from '@/composables/useAdminDiscover'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminDiscoverHidden, AdminDiscoverRemoval, AdminDiscoverSettings } from '@/types/admin'
import type { Account, Status } from '@/types/pixelfed'
import { compactNumber } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const RANK_TIMEOUT = 60_000
const HIDDEN_PREVIEW = 5

const route = useRoute()
const { can } = useAdminSession()
const canAct = computed(() => can('discover'))

const ranking = ref(false)
const rankedFrom = ref<string | null>(null)
const overview = useAdminDiscover(ranking)
const rank = useRankDiscover()
const saveSettings = useSaveDiscoverSettings()
const remove = useRemoveFromDiscover()
const restore = useRestoreToDiscover()

const allHidden = ref(false)
const hiddenAll = useAdminDiscoverHidden(25, allHidden)

const feed = ref('for_you')
const preview = useAdminDiscoverPreview(feed)

const notice = ref('')
const keepingOut = ref<Account | null>(null)
const removedPosts = ref<Record<string, string>>({})
const keptOut = ref<Record<string, string>>({})
let noticeTimer: ReturnType<typeof setTimeout> | undefined
let rankTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => overview.data.value ?? null)
const lists = computed(() => data.value?.lists ?? null)
const settings = computed(() => data.value?.settings ?? null)
const editable = computed(() => canAct.value && !!settings.value?.editable)
const hiddenRows = computed<AdminDiscoverHidden[]>(() =>
  allHidden.value && hiddenAll.data.value ? hiddenAll.data.value.data : (data.value?.hidden ?? []),
)
const categories = computed(() => preview.data.value?.pages[0]?.categories ?? [])
const chips = computed(() => [
  { value: 'for_you', label: t('webui.common.popular'), icon: 'sparkles-outline' as const },
  { value: 'trending', label: t('webui.common.trending'), icon: 'flame-outline' as const },
  ...categories.value.map((category) => ({ value: category.slug, label: category.name, icon: null })),
])
const posts = computed(() => {
  const seen = new Set<string>()
  const out: Status[] = []
  for (const page of preview.data.value?.pages ?? []) {
    for (const status of page.data) {
      if (!seen.has(status.id)) {
        seen.add(status.id)
        out.push(status)
      }
    }
  }
  return out
})
const removedTotal = computed(() => (data.value ? data.value.removed.posts + data.value.removed.accounts : 0))

const tiles = computed(() => {
  const d = data.value
  if (!d) {
    return []
  }
  return [
    {
      label: t('webui.admin.discover.tile_personalizing'),
      value: compactNumber(d.people.personalizing),
      hint: t('webui.admin.discover.tile_turned_off', { count: formatCount(d.people.turned_off) }),
    },
    {
      label: t('webui.admin.discover.tile_picks'),
      value: compactNumber(d.people.getting_picks),
      hint: t('webui.admin.discover.tile_picks_hint'),
    },
    {
      label: t('webui.admin.discover.tile_hidden'),
      value: compactNumber(d.hides.not_interested + d.hides.show_fewer),
      hint: t('webui.admin.discover.tile_show_fewer', { count: formatCount(d.hides.show_fewer) }),
    },
  ]
})

const rankedLabel = computed(() => {
  const l = lists.value
  if (ranking.value) {
    return t('webui.admin.discover.ranked_now')
  }
  if (!l?.built_at) {
    return t('webui.admin.discover.ranked_never')
  }
  return t('webui.admin.discover.ranked_at', { time: timeAgo(l.built_at), minutes: l.every_minutes })
})

const scope = computed(() => {
  const s = settings.value
  if (!s) {
    return ''
  }
  return t(s.remote ? 'webui.admin.discover.scope_remote' : 'webui.admin.discover.scope_local', {
    days: s.window_days,
    domain: appConfig.domain,
  })
})

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function rankNow() {
  if (ranking.value || rank.isPending.value) {
    return
  }
  rankedFrom.value = lists.value?.built_at ?? null
  rank.mutate(undefined, {
    onSuccess: () => {
      ranking.value = true
      clearTimeout(rankTimer)
      rankTimer = setTimeout(() => {
        if (ranking.value) {
          ranking.value = false
          showNotice(t('webui.admin.discover.notice_slow'))
        }
      }, RANK_TIMEOUT)
    },
    onError: (failure) => showNotice(getErrorMessage(failure, t('webui.admin.discover.rank_failed'))),
  })
}

watch(
  () => lists.value?.built_at,
  (value) => {
    if (ranking.value && value && value !== rankedFrom.value) {
      ranking.value = false
      clearTimeout(rankTimer)
      showNotice(t('webui.admin.discover.notice_ranked'))
      void preview.refetch()
    }
  },
)

function setting(patch: Partial<AdminDiscoverSettings>, done: string) {
  saveSettings.mutate(patch, {
    onSuccess: () => showNotice(done),
    onError: (failure) => showNotice(getErrorMessage(failure, t('webui.admin.discover.setting_failed'))),
  })
}

function toggleSetting(key: 'public' | 'remote' | 'personalize') {
  const next = !settings.value?.[key]
  const copy = {
    public: next ? t('webui.admin.discover.notice_public_on') : t('webui.admin.discover.notice_public_off'),
    remote: next ? t('webui.admin.discover.notice_remote_on') : t('webui.admin.discover.notice_remote_off'),
    personalize: next
      ? t('webui.admin.discover.notice_personalize_on')
      : t('webui.admin.discover.notice_personalize_off'),
  }[key]
  setting({ [key]: next }, copy)
}

function setWindow(event: Event) {
  const days = Number((event.target as HTMLSelectElement).value)
  setting({ window_days: days }, t('webui.admin.discover.notice_window', { days }))
}

function removePost(status: Status) {
  remove.mutate(
    { kind: 'post', id: status.id },
    {
      onSuccess: (removal) => {
        removedPosts.value = { ...removedPosts.value, [status.id]: removal.id }
      },
      onError: (failure) => showNotice(getErrorMessage(failure, t('webui.admin.discover.remove_failed'))),
    },
  )
}

function undoPost(status: Status) {
  const removalId = removedPosts.value[status.id]
  if (!removalId) {
    return
  }
  restore.mutate(removalId, {
    onSuccess: () => {
      const next = { ...removedPosts.value }
      delete next[status.id]
      removedPosts.value = next
    },
    onError: (failure) => showNotice(getErrorMessage(failure, t('webui.admin.discover.restore_failed'))),
  })
}

function keptOutSaved(removal: AdminDiscoverRemoval) {
  const account = keepingOut.value
  keepingOut.value = null
  if (account) {
    keptOut.value = { ...keptOut.value, [account.id]: removal.id }
    showNotice(t('webui.admin.discover.notice_kept_out', { acct: account.acct }))
  }
}

function letIn(account: Account, removalId: string) {
  restore.mutate(removalId, {
    onSuccess: () => {
      const next = { ...keptOut.value }
      delete next[account.id]
      keptOut.value = next
      showNotice(t('webui.admin.discover.notice_let_in', { acct: account.acct }))
    },
    onError: (failure) => showNotice(getErrorMessage(failure, t('webui.admin.discover.let_in_failed'))),
  })
}

function removalFor(row: AdminDiscoverHidden): string | null {
  return keptOut.value[row.account.id] ?? row.removal_id
}

function thumb(status: Status): string {
  const media = status.media_attachments?.[0]
  return media?.preview_url || media?.url || ''
}

function toCategories() {
  document.getElementById('categories')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

onMounted(async () => {
  if (route.hash === '#categories') {
    await nextTick()
    setTimeout(() => document.getElementById('categories')?.scrollIntoView({ block: 'start' }), 300)
  }
})

onBeforeUnmount(() => {
  clearTimeout(noticeTimer)
  clearTimeout(rankTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-8">
    <div class="flex flex-wrap items-end gap-4">
      <div class="flex min-w-0 flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.discover.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.discover.subtitle') }}</p>
      </div>
      <div class="flex flex-wrap gap-2.5">
        <button type="button" :class="secondaryButton" @click="toCategories">
          {{ t('webui.admin.discover.categories') }}
        </button>
        <a href="/discover" target="_blank" rel="noopener" :class="secondaryButton">
          <AppIcon name="open-outline" :size="18" class="mr-2" />
          {{ t('webui.admin.discover.view_discover') }}
        </a>
      </div>
    </div>

    <div v-if="overview.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.discover.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(overview.error.value) }}</p>
      <button type="button" :class="textButton" @click="overview.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!data" data-discover-stats>
      <template v-if="data && lists">
        <section
          aria-labelledby="discover-lists"
          class="col-span-2 flex flex-col gap-3 rounded-[32px] bg-ink p-7 text-bg lg:row-span-2"
          data-discover-lists
        >
          <div class="flex items-start justify-between gap-3">
            <div class="flex flex-col gap-0.5">
              <h2 id="discover-lists" class="text-small font-semibold">{{ t('webui.admin.discover.lists_title') }}</h2>
              <span class="text-small opacity-70" data-discover-ranked>{{ rankedLabel }}</span>
            </div>
            <button
              v-if="canAct"
              type="button"
              class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full bg-bg px-3.5 text-small font-semibold text-ink disabled:opacity-60"
              :disabled="ranking || rank.isPending.value"
              data-discover-rank
              @click="rankNow"
            >
              <AppIcon
                name="refresh-outline"
                :size="16"
                :class="ranking ? 'animate-spin motion-reduce:animate-none' : ''"
              />
              {{ ranking ? t('webui.admin.discover.ranking') : t('webui.admin.discover.rank_now') }}
            </button>
          </div>
          <dl class="m-0 flex flex-col">
            <div class="flex items-baseline justify-between gap-3 border-t border-bg/15 py-2.5">
              <dt class="text-[17px] font-semibold">{{ t('webui.admin.discover.title') }}</dt>
              <dd class="m-0 text-small opacity-70">
                {{ t('webui.admin.discover.post_count', { count: formatCount(lists.for_you) }, lists.for_you) }}
              </dd>
            </div>
            <div class="flex items-baseline justify-between gap-3 border-t border-bg/15 py-2.5">
              <dt class="text-[17px] font-semibold">{{ t('webui.common.trending') }}</dt>
              <dd class="m-0 text-small opacity-70">
                {{ t('webui.admin.discover.post_count', { count: formatCount(lists.trending) }, lists.trending) }}
              </dd>
            </div>
            <div class="flex items-baseline justify-between gap-3 border-t border-bg/15 py-2.5">
              <dt class="text-[17px] font-semibold">{{ t('webui.admin.discover.categories') }}</dt>
              <dd class="m-0 text-small opacity-70">
                {{ t('webui.admin.discover.list_count', { count: formatCount(lists.categories) }, lists.categories) }},
                {{
                  t(
                    'webui.admin.discover.post_count',
                    { count: formatCount(lists.category_posts) },
                    lists.category_posts,
                  )
                }}
              </dd>
            </div>
          </dl>
          <p class="mt-auto text-small opacity-70">{{ scope }}</p>
        </section>
        <section
          v-for="tile in tiles"
          :key="tile.label"
          :aria-label="tile.label"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile px-[22px] py-5"
        >
          <span class="text-label text-mute">{{ tile.label }}</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ tile.value }}
          </span>
          <span class="text-body text-ink-soft">{{ tile.hint }}</span>
        </section>
        <RouterLink
          :to="{ name: 'adminDiscoverRemoved' }"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile px-[22px] py-5 hover:bg-screen"
          data-discover-removed-tile
        >
          <span class="text-label text-mute">{{ t('webui.admin.discover.removed_tile') }}</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ compactNumber(removedTotal) }}
          </span>
          <span class="text-body text-ink-soft">
            {{ t('webui.admin.discover.post_count', { count: formatCount(data.removed.posts) }, data.removed.posts) }},
            {{
              t(
                'webui.admin.discover.account_count',
                { count: formatCount(data.removed.accounts) },
                data.removed.accounts,
              )
            }}
          </span>
        </RouterLink>
      </template>
      <template v-else>
        <div class="col-span-2 h-[260px] rounded-[32px] bg-tile lg:row-span-2" />
        <div v-for="n in 4" :key="n" class="h-[116px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <section aria-labelledby="discover-hidden" class="flex flex-col gap-3" data-discover-hidden>
      <div class="flex flex-wrap items-end gap-3">
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <h2 id="discover-hidden" class="text-title">{{ t('webui.admin.discover.hidden_title') }}</h2>
          <p class="m-0 text-small text-mute">
            {{ t('webui.admin.discover.hidden_hint') }}
          </p>
        </div>
        <button
          v-if="data && data.hidden.length >= HIDDEN_PREVIEW"
          type="button"
          :class="secondaryButton"
          @click="allHidden = !allHidden"
        >
          {{ allHidden ? t('webui.admin.discover.top_five') : t('webui.common.see_all') }}
        </button>
      </div>
      <div class="relative overflow-x-auto">
        <table class="w-full min-w-[760px] border-collapse text-[14px]">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">{{ t('webui.common.account') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">
                {{ t('webui.admin.discover.column_hidden_by') }}
              </th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.common.not_interested') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">
                {{ t('webui.admin.discover.column_show_fewer') }}
              </th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.common.followers') }}</th>
              <th class="w-[170px] border-b border-line px-1 py-3">
                <span class="sr-only">{{ t('webui.admin.discover.column_actions') }}</span>
              </th>
            </tr>
          </thead>
          <tbody v-if="data">
            <tr v-for="row in hiddenRows" :key="row.account.id" data-discover-hidden-row>
              <td class="border-b border-line px-2 py-2.5">
                <span class="flex min-w-0 items-center gap-2.5">
                  <Avatar :src="row.account.avatar" :name="row.account.username" :size="34" />
                  <a :href="row.account.url" target="_blank" rel="noopener" class="truncate font-semibold">
                    {{ row.account.acct }}
                  </a>
                  <span v-if="row.new" class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-caption text-mute">
                    {{ t('webui.admin.discover.new_account') }}
                  </span>
                  <span v-if="row.remote" class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-caption text-mute">
                    {{ t('webui.admin.discover.other_server') }}
                  </span>
                </span>
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">{{ formatCount(row.hidden_by) }}</td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                {{ formatCount(row.not_interested) }}
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                {{ formatCount(row.show_fewer) }}
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                {{ compactNumber(row.account.followers_count ?? 0) }}
              </td>
              <td class="border-b border-line px-1 py-1.5">
                <span class="flex items-center justify-end gap-1.5">
                  <template v-if="canAct">
                    <template v-if="removalFor(row)">
                      <span class="text-small text-mute">{{ t('webui.admin.discover.kept_out') }}</span>
                      <button
                        type="button"
                        class="inline-flex h-8 items-center rounded-full border border-edge px-3 text-small font-semibold hover:bg-tile"
                        :disabled="restore.isPending.value"
                        @click="letIn(row.account, removalFor(row)!)"
                      >
                        {{ t('webui.common.undo') }}
                      </button>
                    </template>
                    <button
                      v-else
                      type="button"
                      class="inline-flex h-8 items-center rounded-full border border-ink px-3 text-small font-semibold hover:bg-tile"
                      data-discover-keep-out-button
                      @click="keepingOut = row.account"
                    >
                      {{ t('webui.admin.discover.keep_out') }}
                    </button>
                  </template>
                  <DropdownMenu
                    :label="t('webui.admin.discover.account_actions')"
                    :width="220"
                    :title="row.account.acct"
                  >
                    <template #trigger="{ toggle, expanded }">
                      <IconButton
                        icon="ellipsis-horizontal"
                        :label="t('webui.admin.discover.more_actions', { acct: row.account.acct })"
                        :size="20"
                        aria-haspopup="menu"
                        :aria-expanded="expanded"
                        @click="toggle"
                      />
                    </template>
                    <DropdownItem
                      v-if="can('posts')"
                      :to="{ name: 'adminPosts', query: { q: `@${row.account.acct}` } }"
                    >
                      {{ t('webui.admin.discover.see_posts') }}
                    </DropdownItem>
                    <DropdownItem :href="row.account.url" external>{{ t('webui.common.view_profile') }}</DropdownItem>
                  </DropdownMenu>
                </span>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="!data" class="flex flex-col gap-1 pt-2" aria-busy="true">
          <div v-for="n in 4" :key="n" class="h-[52px] rounded-[16px] bg-tile" />
        </div>
        <p v-else-if="!hiddenRows.length" class="py-8 text-center text-body text-mute">
          {{ t('webui.admin.discover.hidden_empty') }}
        </p>
      </div>
    </section>

    <section aria-labelledby="discover-preview" class="flex flex-col gap-3" data-discover-preview>
      <div class="flex flex-wrap items-end gap-3">
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <h2 id="discover-preview" class="text-title">{{ t('webui.admin.discover.preview_title') }}</h2>
          <p class="m-0 text-small text-mute">
            {{ t('webui.admin.discover.preview_hint') }}
          </p>
        </div>
        <RouterLink :to="{ name: 'adminDiscoverRemoved' }" :class="secondaryButton">
          {{ t('webui.admin.discover.removed_link', { count: formatCount(removedTotal) }) }}
        </RouterLink>
      </div>
      <div role="group" :aria-label="t('webui.admin.discover.lists_title')" class="flex flex-wrap gap-1.5">
        <button
          v-for="chip in chips"
          :key="chip.value"
          type="button"
          :aria-pressed="feed === chip.value"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
          :class="feed === chip.value ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
          :data-preview-feed="chip.value"
          @click="feed = chip.value"
        >
          <AppIcon v-if="chip.icon" :name="chip.icon" :size="16" />
          {{ chip.label }}
        </button>
      </div>

      <div v-if="preview.isPending.value" class="grid grid-cols-3 gap-1 lg:grid-cols-6" aria-busy="true">
        <span v-for="n in 12" :key="n" class="aspect-square rounded-[6px] bg-tile" />
      </div>
      <div v-else-if="preview.isError.value" class="rounded-[32px] bg-tile p-8">
        <p class="text-body-lg font-semibold">{{ t('webui.admin.discover.preview_failed') }}</p>
        <button type="button" :class="textButton" @click="preview.refetch()">{{ t('webui.common.try_again') }}</button>
      </div>
      <p v-else-if="!posts.length" class="rounded-[32px] bg-tile p-10 text-center text-body text-mute">
        {{ t('webui.admin.discover.preview_empty') }}
      </p>
      <div v-else class="grid grid-cols-3 gap-1 lg:grid-cols-6" data-discover-preview-grid>
        <div
          v-for="status in posts"
          :key="status.id"
          class="group relative aspect-square overflow-hidden rounded-[6px] bg-tile"
          :data-preview-id="status.id"
        >
          <div
            v-if="removedPosts[status.id] || keptOut[status.account.id]"
            class="absolute inset-0 flex flex-col items-center justify-center gap-1 px-2 text-center"
            data-preview-removed
          >
            <AppIcon name="remove-circle-outline" :size="20" class="text-mute" />
            <span class="text-small font-semibold">
              {{ removedPosts[status.id] ? t('webui.admin.discover.removed') : t('webui.admin.discover.kept_out') }}
            </span>
            <span v-if="!removedPosts[status.id]" class="max-w-full truncate text-caption text-mute">
              {{ status.account.acct }}
            </span>
            <button
              type="button"
              class="min-h-touch px-2 text-small font-semibold text-accent"
              :disabled="restore.isPending.value"
              @click="removedPosts[status.id] ? undoPost(status) : letIn(status.account, keptOut[status.account.id])"
            >
              {{ t('webui.common.undo') }}
            </button>
          </div>
          <template v-else>
            <img
              v-if="thumb(status)"
              :src="thumb(status)"
              :alt="status.media_attachments?.[0]?.description ?? ''"
              loading="lazy"
              class="absolute inset-0 size-full object-cover"
            />
            <span
              class="pointer-events-none absolute inset-x-0 bottom-0 hidden items-center gap-1.5 bg-linear-to-t from-black/50 to-transparent px-2.5 pt-6 pb-2 text-caption font-semibold text-white group-hover:flex"
            >
              <Avatar :src="status.account.avatar" :name="status.account.username" :size="18" />
              <span class="truncate">{{ status.account.acct }}</span>
            </span>
            <span class="absolute top-1.5 right-1.5">
              <DropdownMenu :label="t('webui.admin.discover.post_actions')" :width="250" :title="status.account.acct">
                <template #trigger="{ toggle, expanded }">
                  <button
                    type="button"
                    :aria-label="t('webui.admin.discover.post_actions_for', { acct: status.account.acct })"
                    aria-haspopup="menu"
                    :aria-expanded="expanded"
                    class="flex size-8 items-center justify-center rounded-full bg-black/55 text-white opacity-0 group-hover:opacity-100 focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                    :class="expanded ? 'opacity-100' : ''"
                    data-preview-menu
                    @click="toggle"
                  >
                    <AppIcon name="ellipsis-horizontal" :size="18" />
                  </button>
                </template>
                <template v-if="canAct">
                  <DropdownItem icon="remove-circle-outline" @select="removePost(status)">
                    {{ t('webui.admin.discover.remove_post') }}
                  </DropdownItem>
                  <DropdownItem icon="person-remove-outline" @select="keepingOut = status.account">
                    {{ t('webui.admin.discover.keep_account_out', { acct: status.account.acct }) }}
                  </DropdownItem>
                </template>
                <DropdownItem icon="open-outline" :href="status.url" external>
                  {{ t('webui.common.open_post') }}
                </DropdownItem>
                <DropdownItem
                  v-if="can('posts')"
                  icon="shield-checkmark-outline"
                  :to="{ name: 'adminPosts', query: { id: status.id } }"
                >
                  {{ t('webui.admin.discover.moderate_post') }}
                </DropdownItem>
              </DropdownMenu>
            </span>
          </template>
        </div>
      </div>
      <button
        v-if="preview.hasNextPage.value"
        type="button"
        :class="secondaryButton"
        class="self-center"
        :disabled="preview.isFetchingNextPage.value"
        @click="preview.fetchNextPage()"
      >
        {{ preview.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.show_more') }}
      </button>
    </section>

    <div id="categories" class="scroll-mt-6">
      <DiscoverCategories @notice="showNotice" />
    </div>

    <section aria-labelledby="discover-settings" class="flex flex-col gap-3" data-discover-settings>
      <div class="flex flex-col gap-0.5">
        <h2 id="discover-settings" class="text-title">{{ t('webui.common.settings') }}</h2>
        <p class="m-0 text-small text-mute">
          {{
            settings && !settings.editable
              ? t('webui.admin.discover.settings_env')
              : t('webui.admin.discover.settings_hint')
          }}
        </p>
      </div>
      <div v-if="settings" class="flex flex-col border-b border-line">
        <div class="flex items-center gap-4 border-t border-line py-4">
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="font-semibold">{{ t('webui.admin.discover.public_label') }}</span>
            <span class="text-small text-mute">
              {{ t('webui.admin.discover.public_hint') }}
            </span>
          </span>
          <AdminSwitch
            :checked="settings.public"
            :label="t('webui.admin.discover.public_label')"
            :disabled="!editable"
            @toggle="toggleSetting('public')"
          />
        </div>
        <div class="flex items-center gap-4 border-t border-line py-4">
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="font-semibold">{{ t('webui.admin.discover.remote_label') }}</span>
            <span class="text-small text-mute">
              {{ t('webui.admin.discover.remote_hint') }}
            </span>
          </span>
          <AdminSwitch
            :checked="settings.remote"
            :label="t('webui.admin.discover.remote_label')"
            :disabled="!editable"
            @toggle="toggleSetting('remote')"
          />
        </div>
        <div class="flex items-center gap-4 border-t border-line py-4">
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="font-semibold">{{ t('webui.admin.discover.personalize_label') }}</span>
            <span class="text-small text-mute">
              {{ t('webui.admin.discover.personalize_hint') }}
            </span>
          </span>
          <AdminSwitch
            :checked="settings.personalize"
            :label="t('webui.admin.discover.personalize_label')"
            :disabled="!editable"
            @toggle="toggleSetting('personalize')"
          />
        </div>
        <div class="flex items-center gap-4 border-t border-line py-4">
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <label for="discover-window" class="font-semibold">{{ t('webui.admin.discover.window_label') }}</label>
            <span class="text-small text-mute">
              {{ t('webui.admin.discover.window_hint') }}
            </span>
          </span>
          <select
            id="discover-window"
            :value="settings.window_days"
            :disabled="!editable"
            class="h-10 rounded-full border border-edge bg-surface pr-8 pl-3.5 text-small font-semibold disabled:opacity-40"
            @change="setWindow"
          >
            <option v-for="days in settings.windows" :key="days" :value="days">
              {{ t('webui.admin.discover.window_option', { days }) }}
            </option>
          </select>
        </div>
      </div>
    </section>

    <p
      v-if="notice"
      role="status"
      class="fixed bottom-6 left-1/2 z-40 inline-flex min-h-11 -translate-x-1/2 items-center rounded-full bg-ink px-5 py-2 text-body font-semibold text-bg shadow-dock"
      data-discover-notice
    >
      {{ notice }}
    </p>

    <DiscoverKeepOutModal v-if="keepingOut" :account="keepingOut" @close="keepingOut = null" @saved="keptOutSaved" />
  </div>
</template>
