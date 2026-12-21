<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AccountMessages from '@/components/admin/AccountMessages.vue'
import AdminMediaPreview from '@/components/admin/AdminMediaPreview.vue'
import { useAccountContent, useAccountContentBulk } from '@/composables/useAdminContent'
import { getErrorMessage } from '@/lib/http'
import type {
  AccountContentAction,
  AccountContentFilter,
  AccountContentItem,
  AccountContentKind,
  AccountContentSince,
  AccountContentTab,
  AccountContentType,
  AccountScope,
} from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import type { IconName } from '@/utils/ionicons'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const TYPES = computed<{ key: AccountContentTab; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'posts', label: t('webui.common.posts') },
  { key: 'comments', label: t('webui.common.comments') },
  { key: 'shares', label: t('webui.admin.account_content.type_shares') },
  { key: 'groups', label: t('webui.admin.account_content.type_groups') },
  { key: 'messages', label: t('webui.admin.account_content.type_messages') },
  { key: 'stories', label: t('webui.admin.account_content.type_stories') },
  { key: 'collections', label: t('webui.common.collections') },
  { key: 'kits', label: t('webui.admin.account_content.type_kits') },
])

const EMPTY_KEYS: Record<AccountContentType, string> = {
  all: 'webui.admin.account_content.empty_all',
  posts: 'webui.admin.account_content.empty_posts',
  comments: 'webui.admin.account_content.empty_comments',
  shares: 'webui.admin.account_content.empty_shares',
  groups: 'webui.admin.account_content.empty_groups',
  stories: 'webui.admin.account_content.empty_stories',
  collections: 'webui.admin.account_content.empty_collections',
  kits: 'webui.admin.account_content.empty_kits',
}
const FILTERS = computed<{ key: AccountContentFilter; label: string }[]>(() => [
  { key: 'media', label: t('webui.admin.account_content.filter_media') },
  { key: 'reported', label: t('webui.admin.account_content.filter_reported') },
  { key: 'sensitive', label: t('webui.common.sensitive') },
])

const SINCE = computed<{ key: AccountContentSince | ''; label: string }[]>(() => [
  { key: '', label: t('webui.admin.account_content.since_any') },
  { key: 'day', label: t('webui.admin.account_content.since_day') },
  { key: 'week', label: t('webui.admin.account_content.since_week') },
  { key: 'month', label: t('webui.admin.account_content.since_month') },
])

const KINDS = computed<Record<AccountContentKind, { label: string; lower: string; plural: string; icon: IconName }>>(
  () => ({
    post: {
      label: t('webui.admin.account_content.kind_post'),
      lower: t('webui.admin.account_content.kind_post_lower'),
      plural: t('webui.common.posts'),
      icon: 'image-outline',
    },
    comment: {
      label: t('webui.common.comment'),
      lower: t('webui.admin.account_content.kind_comment_lower'),
      plural: t('webui.common.comments'),
      icon: 'chatbubble-outline',
    },
    share: {
      label: t('webui.common.share'),
      lower: t('webui.admin.account_content.kind_share_lower'),
      plural: t('webui.admin.account_content.type_shares'),
      icon: 'sync',
    },
    group_post: {
      label: t('webui.admin.account_content.kind_group_post'),
      lower: t('webui.admin.account_content.kind_group_post_lower'),
      plural: t('webui.admin.account_content.kind_group_post_plural'),
      icon: 'people-circle-outline',
    },
    group_comment: {
      label: t('webui.admin.account_content.kind_group_comment'),
      lower: t('webui.admin.account_content.kind_group_comment_lower'),
      plural: t('webui.admin.account_content.kind_group_comment_plural'),
      icon: 'chatbubbles-outline',
    },
    story: {
      label: t('webui.admin.account_content.kind_story'),
      lower: t('webui.admin.account_content.kind_story_lower'),
      plural: t('webui.admin.account_content.type_stories'),
      icon: 'aperture-outline',
    },
    collection: {
      label: t('webui.common.collection'),
      lower: t('webui.admin.account_content.kind_collection_lower'),
      plural: t('webui.common.collections'),
      icon: 'layers-outline',
    },
    kit: {
      label: t('webui.admin.account_content.kind_kit'),
      lower: t('webui.admin.account_content.kind_kit_lower'),
      plural: t('webui.admin.account_content.type_kits'),
      icon: 'albums-outline',
    },
  }),
)

const VISIBILITY = computed<Record<string, string>>(() => ({
  public: t('webui.common.public'),
  unlisted: t('webui.admin.account_content.visibility_unlisted'),
  followers: t('webui.common.followers'),
  archived: t('webui.admin.account_content.visibility_archived'),
  draft: t('webui.admin.account_content.visibility_draft'),
  group: t('webui.admin.account_content.visibility_group'),
  hidden: t('webui.admin.account_content.visibility_hidden'),
}))

const ACTION_LABELS = computed<Record<AccountContentAction, string>>(() => ({
  remove: t('webui.common.remove'),
  cw: t('webui.admin.account_content.action_add_cw'),
  uncw: t('webui.admin.account_content.action_remove_cw'),
}))

const route = useRoute()
const router = useRouter()

const scope = computed<AccountScope>(() => (route.name === 'adminRemoteAccountContent' ? 'remote' : 'local'))
const id = computed(() => String(route.params.id ?? ''))
const type = computed<AccountContentTab>(() => {
  const value = route.query.type
  return typeof value === 'string' && TYPES.value.some((t) => t.key === value) ? (value as AccountContentTab) : 'all'
})
const contentType = computed<AccountContentType>(() => (type.value === 'messages' ? 'all' : type.value))
const filters = computed<AccountContentFilter[]>(() => {
  const value = typeof route.query.filters === 'string' ? route.query.filters.split(',') : []
  return FILTERS.value.map((f) => f.key).filter((key) => value.includes(key))
})
const since = computed<AccountContentSince | ''>(() => {
  const value = route.query.since
  return typeof value === 'string' && SINCE.value.some((s) => s.key === value) ? (value as AccountContentSince) : ''
})
const q = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''))

const list = useAccountContent(scope, id, () => ({
  type: contentType.value,
  filters: filters.value,
  q: q.value,
  since: since.value,
}))
const bulk = useAccountContentBulk(scope, id)

const search = ref(q.value)
const selected = ref<string[]>([])
const notice = ref('')
const previewing = ref<AccountContentItem | null>(null)
const removing = ref<AccountContentItem[] | null>(null)
const confirmError = ref('')
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const pages = computed(() => list.data.value?.pages ?? [])
const account = computed(() => pages.value[0]?.account ?? null)
const counts = computed(() => pages.value[0]?.counts ?? null)
const items = computed(() => pages.value.flatMap((page) => page.data))
const selectable = computed(() => items.value.filter((item) => item.actions.length > 0))
const selectedItems = computed(() => items.value.filter((item) => selected.value.includes(item.key)))
const allChecked = computed(
  () => selectable.value.length > 0 && selectable.value.every((item) => selected.value.includes(item.key)),
)
const someChecked = computed(() => selectedItems.value.length > 0 && !allChecked.value)
const bulkActions = computed<AccountContentAction[]>(() =>
  (['remove', 'cw', 'uncw'] as AccountContentAction[]).filter(
    (action) => selectedItems.value.length > 0 && selectedItems.value.every((item) => item.actions.includes(action)),
  ),
)
const filtered = computed(() => filters.value.length > 0 || !!since.value || !!q.value)
const sinceLabel = computed(
  () => SINCE.value.find((s) => s.key === since.value)?.label ?? t('webui.admin.account_content.since_any'),
)

const accountLink = computed(() => {
  const a = account.value
  if (!a) {
    return null
  }
  if (a.local) {
    return a.user_id ? { name: 'adminUser', params: { id: a.user_id } } : null
  }
  return { name: 'adminRemoteAccount', params: { id: a.id } }
})

const removeBreakdown = computed(() => {
  const target = removing.value ?? []
  const byKind = new Map<AccountContentKind, number>()
  for (const item of target) {
    byKind.set(item.kind, (byKind.get(item.kind) ?? 0) + 1)
  }
  return [...byKind.entries()].map(([kind, count]) => ({
    label: count === 1 ? KINDS.value[kind].label : KINDS.value[kind].plural,
    count,
  }))
})

function update(patch: Record<string, string | null>) {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    if (typeof value === 'string' && value !== '') {
      query[key] = value
    }
  }
  selected.value = []
  router.replace({ query })
}

function pickType(key: AccountContentTab) {
  update({ type: key === 'all' ? null : key })
}

function toggleFilter(key: AccountContentFilter) {
  const next = filters.value.includes(key) ? filters.value.filter((f) => f !== key) : [...filters.value, key]
  update({ filters: next.length ? next.join(',') : null })
}

function clearFilters() {
  search.value = ''
  update({ filters: null, since: null, q: null })
}

function toggle(item: AccountContentItem) {
  selected.value = selected.value.includes(item.key)
    ? selected.value.filter((key) => key !== item.key)
    : [...selected.value, item.key]
}

function toggleAll() {
  const keys = selectable.value.map((item) => item.key)
  selected.value = allChecked.value
    ? selected.value.filter((key) => !keys.includes(key))
    : [...new Set([...selected.value, ...keys])]
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function runBulk(action: AccountContentAction, targets: AccountContentItem[]) {
  if (action === 'remove') {
    confirmError.value = ''
    removing.value = targets
    return
  }
  perform(action, targets)
}

function perform(action: AccountContentAction, targets: AccountContentItem[]) {
  bulk.mutate(
    { action, items: targets.map((item) => item.key) },
    {
      onSuccess: (result) => {
        removing.value = null
        selected.value = selected.value.filter((key) => !targets.some((item) => item.key === key))
        const doneKey =
          action === 'remove'
            ? 'webui.admin.account_content.done_removed'
            : action === 'cw'
              ? 'webui.admin.account_content.done_cw_added'
              : 'webui.admin.account_content.done_cw_removed'
        const done = t(doneKey, { count: formatCount(result.done) }, result.done)
        const skipped = result.skipped
          ? ` ${t('webui.admin.account_content.skipped', { count: formatCount(result.skipped) }, result.skipped)}`
          : ''
        showNotice(done + skipped)
      },
      onError: (error) => {
        const message = getErrorMessage(error, t('webui.admin.account_content.action_failed'))
        if (removing.value) {
          confirmError.value = message
        } else {
          showNotice(message)
        }
      },
    },
  )
}

function confirmRemove() {
  if (removing.value) {
    perform('remove', removing.value)
  }
}

function itemIcon(item: AccountContentItem): IconName {
  if (item.kind === 'post' && !item.media_count) {
    return 'text-outline'
  }
  return item.video ? 'videocam-outline' : KINDS.value[item.kind].icon
}

function expires(item: AccountContentItem, lower = false): string | null {
  if (!item.expires_at) {
    return null
  }
  const ms = new Date(item.expires_at).getTime() - Date.now()
  if (ms <= 0) {
    return t(lower ? 'webui.admin.account_content.story_expired' : 'webui.admin.account_content.expired')
  }
  const hours = Math.ceil(ms / 3_600_000)
  if (hours <= 1) {
    return t(lower ? 'webui.admin.account_content.story_expires_soon' : 'webui.admin.account_content.expires_soon')
  }
  return t(lower ? 'webui.admin.account_content.story_expires_in' : 'webui.admin.account_content.expires_in', {
    time: `${hours}h`,
  })
}

function states(item: AccountContentItem): { label: string; tone: 'like' | 'default' }[] {
  const out: { label: string; tone: 'like' | 'default' }[] = []
  if (item.reports) {
    out.push({
      label: t('webui.admin.account_content.report_count', { count: formatCount(item.reports) }, item.reports),
      tone: 'like',
    })
  }
  if (item.held) {
    out.push({ label: t('webui.admin.account_content.state_held'), tone: 'default' })
  }
  if (item.removing) {
    out.push({ label: t('webui.common.removing'), tone: 'default' })
  }
  if (item.sensitive) {
    out.push({ label: t('webui.admin.account_content.state_cw'), tone: 'default' })
  }
  const expiry = expires(item)
  if (expiry) {
    out.push({ label: expiry, tone: 'default' })
  }
  return out
}

function openItem(item: AccountContentItem) {
  if (item.kind === 'story') {
    previewing.value = item
  } else if (item.admin_post_id) {
    router.push({ name: 'adminPosts', query: { id: item.admin_post_id } })
  } else if (item.url) {
    window.open(item.url, '_blank', 'noopener')
  }
}

function canOpen(item: AccountContentItem): boolean {
  return item.kind === 'story' ? item.media.length > 0 : !!(item.admin_post_id || item.url)
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => update({ q: value.trim() || null }), 300)
})

watch(q, (value) => {
  if (value !== search.value.trim()) {
    search.value = value
  }
})

watch(id, () => {
  selected.value = []
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <RouterLink
      v-if="accountLink"
      :to="accountLink"
      class="inline-flex items-center gap-1.5 self-start text-body font-semibold text-accent"
    >
      <AppIcon name="chevron-back" :size="16" />
      <EmojiText v-if="account?.display_name" :text="account.display_name" :emojis="account.emojis" />
      <template v-else>@{{ account?.acct }}</template>
    </RouterLink>

    <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
      <Avatar v-if="account" :src="account.avatar" :name="account.acct" :size="64" />
      <div v-else class="size-16 rounded-full bg-tile" />
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-1.5">
        <h1 class="font-display text-[34px] leading-none font-extrabold tracking-[-0.05em] sm:text-[40px]">
          {{ t('webui.admin.account_content.title') }}
        </h1>
        <p v-if="account" class="text-body-lg text-ink-soft">
          <EmojiText v-if="account.display_name" :text="account.display_name" :emojis="account.emojis" />
          <template v-if="account.display_name">·</template>
          @{{ account.acct }}
          <template v-if="account.created_at">
            {{
              account.local
                ? t('webui.admin.account_content.joined_ago', { time: timeAgo(account.created_at) })
                : t('webui.admin.account_content.first_seen_ago', { time: timeAgo(account.created_at) })
            }}
          </template>
        </p>
        <p v-else class="h-6 w-64 rounded-full bg-tile" />
        <div
          v-if="account && (account.suspended || account.open_reports || account.protected)"
          class="flex flex-wrap gap-1.5"
        >
          <span
            v-if="account.suspended"
            class="inline-flex h-7 items-center gap-2 rounded-full bg-tile px-3 text-small font-semibold"
          >
            <span class="size-2 rounded-full bg-ink" aria-hidden="true" />
            {{ t('webui.admin.account_content.suspended') }}
          </span>
          <span
            v-if="account.open_reports"
            class="inline-flex h-7 items-center rounded-full bg-tile px-3 text-small font-semibold text-like"
          >
            {{
              t(
                'webui.admin.account_content.open_reports',
                { count: formatCount(account.open_reports) },
                account.open_reports,
              )
            }}
          </span>
          <span
            v-if="account.protected"
            class="inline-flex h-7 items-center rounded-full bg-tile px-3 text-small font-semibold text-ink-soft"
          >
            {{ t('webui.admin.account_content.admin_protected') }}
          </span>
        </div>
      </div>
      <RouterLink v-if="accountLink" :to="accountLink" :class="secondaryButton">
        {{ t('webui.admin.account_content.open_account') }}
      </RouterLink>
    </div>

    <div
      role="tablist"
      :aria-label="t('webui.admin.account_content.type_label')"
      class="-mb-2 flex gap-6 overflow-x-auto border-b border-line"
    >
      <button
        v-for="t in TYPES"
        :key="t.key"
        type="button"
        role="tab"
        :aria-selected="type === t.key"
        class="flex h-11 shrink-0 items-center gap-1.5 text-[15px]"
        :class="
          type === t.key
            ? 'font-semibold shadow-[inset_0_-2px_0_var(--color-ink)]'
            : 'font-medium text-mute hover:text-ink'
        "
        @click="pickType(t.key)"
      >
        {{ t.label }}
        <span v-if="counts" class="text-caption font-semibold text-mute tabular-nums">
          {{ compactNumber(counts[t.key]) }}
        </span>
      </button>
    </div>

    <AccountMessages v-if="type === 'messages'" :scope="scope" :id="id" :acct="account?.acct ?? ''" />

    <template v-else>
      <div class="flex flex-wrap items-center gap-2.5">
        <label
          class="flex h-11 w-full items-center gap-2.5 rounded-full border border-edge px-4 text-mute focus-within:border-ink sm:w-[360px]"
        >
          <AppIcon name="search-outline" :size="18" />
          <span class="sr-only">{{ t('webui.admin.account_content.search_label') }}</span>
          <input
            v-model="search"
            type="text"
            autocomplete="off"
            spellcheck="false"
            :placeholder="t('webui.admin.account_content.search_label')"
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
          />
        </label>
        <div
          role="group"
          :aria-label="t('webui.admin.account_content.filter_label')"
          class="flex flex-1 flex-wrap gap-1.5"
        >
          <button
            v-for="f in FILTERS"
            :key="f.key"
            type="button"
            :aria-pressed="filters.includes(f.key)"
            class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
            :class="filters.includes(f.key) ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
            @click="toggleFilter(f.key)"
          >
            {{ f.label }}
          </button>
        </div>
        <DropdownMenu
          :label="t('webui.admin.account_content.posted')"
          :title="t('webui.admin.account_content.posted')"
          :width="220"
        >
          <template #trigger="{ toggle: open, expanded }">
            <button
              type="button"
              class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border border-edge pr-3 pl-3.5 text-small font-semibold hover:bg-tile"
              :class="since ? 'border-ink' : ''"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              :aria-label="t('webui.admin.account_content.posted_since', { since: sinceLabel })"
              @click="open"
            >
              <AppIcon name="calendar-outline" :size="16" />
              {{ sinceLabel }}
              <AppIcon name="chevron-down" :size="14" />
            </button>
          </template>
          <DropdownItem
            v-for="s in SINCE"
            :key="s.key || 'any'"
            :checked="since === s.key"
            @select="update({ since: s.key || null })"
          >
            {{ s.label }}
          </DropdownItem>
        </DropdownMenu>
      </div>

      <p
        v-if="notice"
        role="status"
        class="inline-flex h-10 items-center self-start rounded-full bg-tile px-4 text-body font-semibold"
      >
        {{ notice }}
      </p>

      <div
        v-if="selectedItems.length"
        role="region"
        :aria-label="t('webui.admin.account_content.bulk_actions')"
        class="flex flex-wrap items-center gap-2 rounded-[28px] bg-ink py-2 pr-2 pl-[22px] text-bg sm:rounded-full"
      >
        <span class="flex-1 font-semibold">
          {{ t('webui.admin.account_content.selected_count', { count: formatCount(selectedItems.length) }) }}
        </span>
        <button
          v-for="action in bulkActions"
          :key="action"
          type="button"
          class="h-10 rounded-full bg-white/15 px-[18px] text-body font-semibold disabled:opacity-40"
          :disabled="bulk.isPending.value"
          @click="runBulk(action, selectedItems)"
        >
          {{ ACTION_LABELS[action] }}
        </button>
        <span v-if="!bulkActions.length" class="px-2 text-small opacity-75">
          {{ t('webui.admin.account_content.no_common_action') }}
        </span>
        <button type="button" class="h-10 px-4 text-body font-semibold text-accent" @click="selected = []">
          {{ t('webui.common.clear') }}
        </button>
      </div>

      <div v-if="list.isError.value && !items.length" class="rounded-[32px] bg-tile p-8">
        <p class="text-body-lg font-semibold">{{ t('webui.admin.account_content.load_failed') }}</p>
        <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
        <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
      </div>

      <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
        <table class="w-full min-w-[1000px] border-collapse text-body">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="w-9 border-b border-line px-2 py-3">
                <button
                  v-if="selectable.length"
                  type="button"
                  role="checkbox"
                  :aria-checked="allChecked ? 'true' : someChecked ? 'mixed' : 'false'"
                  :aria-label="t('webui.admin.account_content.select_all')"
                  class="flex size-[22px] items-center justify-center rounded-[7px]"
                  :class="allChecked || someChecked ? 'bg-ink text-bg' : 'border-[1.5px] border-faint'"
                  @click="toggleAll"
                >
                  <AppIcon v-if="allChecked" name="checkmark-outline" :size="14" />
                  <span v-else-if="someChecked" class="block h-0.5 w-2.5 rounded bg-bg" />
                </button>
              </th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.account_content.column_item') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.account_content.column_type') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.account_content.column_where') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.account_content.column_visibility') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.common.likes') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.common.comments') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.account_content.posted') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.account_content.column_state') }}</th>
              <th class="border-b border-line px-2 py-3">
                <span class="sr-only">{{ t('webui.admin.account_content.column_actions') }}</span>
              </th>
            </tr>
          </thead>
          <tbody v-if="!list.isPending.value">
            <tr v-for="item in items" :key="item.key" :class="selected.includes(item.key) ? 'bg-tile' : ''">
              <td class="border-b border-line px-2 py-2.5">
                <button
                  v-if="item.actions.length"
                  type="button"
                  role="checkbox"
                  :aria-checked="selected.includes(item.key)"
                  :aria-label="
                    t('webui.admin.account_content.select_item', {
                      kind: KINDS[item.kind].lower,
                      text: item.text ?? '',
                    })
                  "
                  class="flex size-[22px] items-center justify-center rounded-[7px]"
                  :class="selected.includes(item.key) ? 'bg-ink text-bg' : 'border-[1.5px] border-faint'"
                  @click="toggle(item)"
                >
                  <AppIcon v-if="selected.includes(item.key)" name="checkmark-outline" :size="14" />
                </button>
              </td>
              <td class="border-b border-line px-2 py-2.5">
                <component
                  :is="canOpen(item) ? 'button' : 'div'"
                  v-bind="canOpen(item) ? { type: 'button' } : {}"
                  class="flex max-w-[420px] min-w-0 items-center gap-3 text-left"
                  @click="canOpen(item) ? openItem(item) : undefined"
                >
                  <span class="relative size-11 shrink-0 overflow-hidden rounded-[10px] bg-tile">
                    <img
                      v-if="item.preview"
                      :src="item.preview"
                      alt=""
                      loading="lazy"
                      class="size-full object-cover"
                      :class="item.sensitive ? 'blur-md' : ''"
                    />
                    <span v-else class="flex size-full items-center justify-center text-mute">
                      <AppIcon :name="itemIcon(item)" :size="18" />
                    </span>
                    <span
                      v-if="item.preview && item.video"
                      class="absolute inset-0 flex items-center justify-center text-white"
                      aria-hidden="true"
                    >
                      <AppIcon name="play" :size="16" />
                    </span>
                  </span>
                  <span class="flex min-w-0 flex-col leading-[1.3]">
                    <span v-if="item.spoiler_text" class="truncate text-small font-semibold">
                      {{ t('webui.admin.account_content.cw_prefix', { text: item.spoiler_text }) }}
                    </span>
                    <span class="truncate" :class="item.text ? '' : 'text-mute'">
                      {{ item.text ?? t('webui.admin.account_content.no_text') }}
                    </span>
                    <span v-if="item.context" class="truncate text-small text-mute">{{ item.context }}</span>
                  </span>
                </component>
              </td>
              <td class="border-b border-line px-2 py-2.5">
                <span class="inline-flex items-center gap-2 whitespace-nowrap text-ink-soft">
                  <AppIcon :name="KINDS[item.kind].icon" :size="18" />
                  {{ KINDS[item.kind].label }}
                </span>
              </td>
              <td class="max-w-[180px] truncate border-b border-line px-2 py-2.5 text-ink-soft">{{ item.where }}</td>
              <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                {{ VISIBILITY[item.visibility] ?? item.visibility }}
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                {{ item.likes === null ? '' : compactNumber(item.likes) }}
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                {{ item.comments === null ? '' : compactNumber(item.comments) }}
              </td>
              <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                {{ timeAgo(item.created_at, 'short') }}
              </td>
              <td class="border-b border-line px-2 py-2.5">
                <span class="flex flex-wrap gap-1">
                  <span
                    v-for="state in states(item)"
                    :key="state.label"
                    class="rounded-full bg-tile px-2 text-caption leading-6 font-semibold whitespace-nowrap"
                    :class="state.tone === 'like' ? 'text-like' : 'text-ink-soft'"
                  >
                    {{ state.label }}
                  </span>
                </span>
              </td>
              <td class="border-b border-line px-2 py-1 text-right">
                <DropdownMenu
                  :label="t('webui.admin.account_content.item_actions')"
                  :width="240"
                  :title="KINDS[item.kind].label"
                >
                  <template #trigger="{ toggle: open, expanded }">
                    <IconButton
                      icon="ellipsis-horizontal"
                      :label="t('webui.admin.account_content.more_actions', { kind: KINDS[item.kind].lower })"
                      :size="20"
                      aria-haspopup="menu"
                      :aria-expanded="expanded"
                      @click="open"
                    />
                  </template>
                  <DropdownItem v-if="item.kind === 'story' && item.media.length" @select="previewing = item">
                    {{ t('webui.admin.account_content.view_story') }}
                  </DropdownItem>
                  <DropdownItem
                    v-if="item.admin_post_id"
                    :to="{ name: 'adminPosts', query: { id: item.admin_post_id } }"
                  >
                    {{
                      item.kind === 'share'
                        ? t('webui.admin.account_content.open_shared')
                        : t('webui.admin.account_content.open_in_posts')
                    }}
                  </DropdownItem>
                  <DropdownItem v-if="item.url" :href="item.url" external>
                    {{ t('webui.admin.account_content.view_on_site') }}
                  </DropdownItem>
                  <DropdownItem
                    v-for="action in item.actions"
                    :key="action"
                    :tone="action === 'remove' ? 'danger' : 'default'"
                    :divided="action === item.actions[0]"
                    @select="runBulk(action, [item])"
                  >
                    {{ ACTION_LABELS[action] }}
                  </DropdownItem>
                </DropdownMenu>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
          <div v-for="n in 8" :key="n" class="h-[64px] rounded-[16px] bg-tile" />
        </div>
        <div v-else-if="!items.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
          <span class="font-display text-title">{{ t('webui.admin.account_content.empty_title') }}</span>
          <span class="text-body text-mute">
            {{ filtered ? t('webui.admin.account_content.empty_filtered') : t(EMPTY_KEYS[contentType]) }}
          </span>
          <button v-if="filtered" type="button" :class="textButton" class="self-center" @click="clearFilters">
            {{ t('webui.admin.account_content.clear_filters') }}
          </button>
        </div>
      </div>

      <div v-if="list.hasNextPage.value" class="flex justify-center">
        <button
          type="button"
          :class="secondaryButton"
          :disabled="list.isFetchingNextPage.value"
          @click="list.fetchNextPage()"
        >
          {{ list.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.load_more') }}
        </button>
      </div>
    </template>

    <ConfirmModal
      v-if="removing"
      :title="
        removing.length === 1
          ? t('webui.admin.account_content.remove_one_title', { kind: KINDS[removing[0].kind].lower })
          : t('webui.admin.account_content.remove_many_title', { count: formatCount(removing.length) })
      "
      :body="t('webui.admin.account_content.remove_body')"
      :confirm-label="t('webui.common.remove')"
      :pending-label="t('webui.common.removing')"
      tone="danger"
      :pending="bulk.isPending.value"
      :error="confirmError"
      @confirm="confirmRemove"
      @close="removing = null"
    >
      <dl v-if="removing.length > 1" class="flex flex-col">
        <div
          v-for="row in removeBreakdown"
          :key="row.label"
          class="flex items-center justify-between border-b border-line py-2 last:border-0"
        >
          <dt class="text-mute">{{ row.label }}</dt>
          <dd class="font-semibold tabular-nums">{{ formatCount(row.count) }}</dd>
        </div>
      </dl>
    </ConfirmModal>

    <ModalShell
      v-if="previewing"
      :label="t('webui.admin.account_content.kind_story')"
      panel="w-full max-w-[420px]"
      @close="previewing = null"
    >
      <div class="flex max-h-full w-full flex-col gap-4 overflow-y-auto rounded-tile bg-surface p-6">
        <div class="flex items-center justify-between gap-3">
          <h2 class="text-title">{{ previewing.text }}</h2>
          <IconButton icon="close" :label="t('webui.common.close')" @click="previewing = null" />
        </div>
        <AdminMediaPreview :media="previewing.media" aspect="aspect-[9/16]" />
        <p class="text-body text-mute">
          {{
            t('webui.admin.account_content.story_posted', {
              context: previewing.context,
              time: timeAgo(previewing.created_at),
            })
          }}
          <template v-if="expires(previewing, true)">· {{ expires(previewing, true) }}</template>
        </p>
      </div>
    </ModalShell>
  </div>
</template>
