<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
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
import { formatCount, pluralize, timeAgo } from '@/utils/format'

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
  { value: 'for_you', label: 'Popular', icon: 'sparkles-outline' as const },
  { value: 'trending', label: 'Trending', icon: 'flame-outline' as const },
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
      label: 'Personalizing',
      value: compactNumber(d.people.personalizing),
      hint: `${formatCount(d.people.turned_off)} turned it off`,
    },
    { label: 'Getting picks', value: compactNumber(d.people.getting_picks), hint: 'Picked posts this week' },
    {
      label: 'Hidden this week',
      value: compactNumber(d.hides.not_interested + d.hides.show_fewer),
      hint: `${formatCount(d.hides.show_fewer)} were Show fewer`,
    },
  ]
})

const rankedLabel = computed(() => {
  const l = lists.value
  if (ranking.value) {
    return 'Ranking now'
  }
  if (!l?.built_at) {
    return 'Not ranked yet'
  }
  return `Ranked ${timeAgo(l.built_at)}, every ${l.every_minutes} minutes`
})

const scope = computed(() => {
  const s = settings.value
  if (!s) {
    return ''
  }
  const where = s.remote ? `${appConfig.domain} and other servers` : appConfig.domain
  return `Public photo and video posts from the last ${s.window_days} days on ${where}`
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
          showNotice('Ranking is taking a while. It will finish in the background.')
        }
      }, RANK_TIMEOUT)
    },
    onError: (failure) => showNotice(getErrorMessage(failure, 'Ranking could not be started.')),
  })
}

watch(
  () => lists.value?.built_at,
  (value) => {
    if (ranking.value && value && value !== rankedFrom.value) {
      ranking.value = false
      clearTimeout(rankTimer)
      showNotice('Discover was ranked again.')
      void preview.refetch()
    }
  },
)

function setting(patch: Partial<AdminDiscoverSettings>, done: string) {
  saveSettings.mutate(patch, {
    onSuccess: () => showNotice(done),
    onError: (failure) => showNotice(getErrorMessage(failure, 'That setting could not be saved.')),
  })
}

function toggleSetting(key: 'public' | 'remote' | 'personalize') {
  const next = !settings.value?.[key]
  const copy = {
    public: next ? 'Guests can see Discover.' : 'Discover is for logged in people only.',
    remote: next
      ? 'Discover includes posts from other servers after the next ranking.'
      : 'Discover shows this server only after the next ranking.',
    personalize: next ? 'For you is personalized again.' : 'Everyone sees what is popular in For you.',
  }[key]
  setting({ [key]: next }, copy)
}

function setWindow(event: Event) {
  const days = Number((event.target as HTMLSelectElement).value)
  setting({ window_days: days }, `Discover ranks posts from the last ${days} days after the next ranking.`)
}

function removePost(status: Status) {
  remove.mutate(
    { kind: 'post', id: status.id },
    {
      onSuccess: (removal) => {
        removedPosts.value = { ...removedPosts.value, [status.id]: removal.id }
      },
      onError: (failure) => showNotice(getErrorMessage(failure, 'That post could not be removed.')),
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
    onError: (failure) => showNotice(getErrorMessage(failure, 'That post could not be put back.')),
  })
}

function keptOutSaved(removal: AdminDiscoverRemoval) {
  const account = keepingOut.value
  keepingOut.value = null
  if (account) {
    keptOut.value = { ...keptOut.value, [account.id]: removal.id }
    showNotice(`${account.acct} is kept out of Discover.`)
  }
}

function letIn(account: Account, removalId: string) {
  restore.mutate(removalId, {
    onSuccess: () => {
      const next = { ...keptOut.value }
      delete next[account.id]
      keptOut.value = next
      showNotice(`${account.acct} can show in Discover again.`)
    },
    onError: (failure) => showNotice(getErrorMessage(failure, 'That account could not be let back in.')),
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
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Discover</h1>
        <p class="text-body-lg text-ink-soft">Choose what Discover shows, and see how people use it</p>
      </div>
      <div class="flex flex-wrap gap-2.5">
        <button type="button" :class="secondaryButton" @click="toCategories">Categories</button>
        <a href="/discover" target="_blank" rel="noopener" :class="secondaryButton">
          <AppIcon name="open-outline" :size="18" class="mr-2" />
          View Discover
        </a>
      </div>
    </div>

    <div v-if="overview.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Discover could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(overview.error.value) }}</p>
      <button type="button" :class="textButton" @click="overview.refetch()">Try again</button>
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
              <h2 id="discover-lists" class="text-small font-semibold">Lists</h2>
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
              {{ ranking ? 'Ranking' : 'Rank now' }}
            </button>
          </div>
          <dl class="m-0 flex flex-col">
            <div class="flex items-baseline justify-between gap-3 border-t border-bg/15 py-2.5">
              <dt class="text-[17px] font-semibold">Discover</dt>
              <dd class="m-0 text-small opacity-70">{{ pluralize(lists.for_you, 'post', 'posts') }}</dd>
            </div>
            <div class="flex items-baseline justify-between gap-3 border-t border-bg/15 py-2.5">
              <dt class="text-[17px] font-semibold">Trending</dt>
              <dd class="m-0 text-small opacity-70">{{ pluralize(lists.trending, 'post', 'posts') }}</dd>
            </div>
            <div class="flex items-baseline justify-between gap-3 border-t border-bg/15 py-2.5">
              <dt class="text-[17px] font-semibold">Categories</dt>
              <dd class="m-0 text-small opacity-70">
                {{ pluralize(lists.categories, 'list', 'lists') }},
                {{ pluralize(lists.category_posts, 'post', 'posts') }}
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
          <span class="text-label text-mute">Removed by staff</span>
          <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
            {{ compactNumber(removedTotal) }}
          </span>
          <span class="text-body text-ink-soft">
            {{ pluralize(data.removed.posts, 'post', 'posts') }},
            {{ pluralize(data.removed.accounts, 'account', 'accounts') }}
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
          <h2 id="discover-hidden" class="text-title">Most hidden this week</h2>
          <p class="m-0 text-small text-mute">
            Accounts people hid most with Not interested or Show fewer. Often a sign of spam.
          </p>
        </div>
        <button
          v-if="data && data.hidden.length >= HIDDEN_PREVIEW"
          type="button"
          :class="secondaryButton"
          @click="allHidden = !allHidden"
        >
          {{ allHidden ? 'Top 5' : 'See all' }}
        </button>
      </div>
      <div class="relative overflow-x-auto">
        <table class="w-full min-w-[760px] border-collapse text-[14px]">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">Account</th>
              <th class="border-b border-line px-2 py-3 text-right">Hidden by</th>
              <th class="border-b border-line px-2 py-3 text-right">Not interested</th>
              <th class="border-b border-line px-2 py-3 text-right">Show fewer</th>
              <th class="border-b border-line px-2 py-3 text-right">Followers</th>
              <th class="w-[170px] border-b border-line px-1 py-3"><span class="sr-only">Actions</span></th>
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
                    New account
                  </span>
                  <span v-if="row.remote" class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-caption text-mute">
                    Other server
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
                      <span class="text-small text-mute">Kept out</span>
                      <button
                        type="button"
                        class="inline-flex h-8 items-center rounded-full border border-edge px-3 text-small font-semibold hover:bg-tile"
                        :disabled="restore.isPending.value"
                        @click="letIn(row.account, removalFor(row)!)"
                      >
                        Undo
                      </button>
                    </template>
                    <button
                      v-else
                      type="button"
                      class="inline-flex h-8 items-center rounded-full border border-ink px-3 text-small font-semibold hover:bg-tile"
                      data-discover-keep-out-button
                      @click="keepingOut = row.account"
                    >
                      Keep out
                    </button>
                  </template>
                  <DropdownMenu label="Account actions" :width="220" :title="row.account.acct">
                    <template #trigger="{ toggle, expanded }">
                      <IconButton
                        icon="ellipsis-horizontal"
                        :label="`More actions for ${row.account.acct}`"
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
                      See their posts
                    </DropdownItem>
                    <DropdownItem :href="row.account.url" external>View profile</DropdownItem>
                  </DropdownMenu>
                </span>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="!data" class="flex flex-col gap-1 pt-2" aria-busy="true">
          <div v-for="n in 4" :key="n" class="h-[52px] rounded-[16px] bg-tile" />
        </div>
        <p v-else-if="!hiddenRows.length" class="py-8 text-center text-body text-mute">Nobody was hidden this week.</p>
      </div>
    </section>

    <section aria-labelledby="discover-preview" class="flex flex-col gap-3" data-discover-preview>
      <div class="flex flex-wrap items-end gap-3">
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <h2 id="discover-preview" class="text-title">What Discover shows</h2>
          <p class="m-0 text-small text-mute">
            Popular posts as someone new sees them. Use the menu on a post to remove it or keep its account out.
          </p>
        </div>
        <RouterLink :to="{ name: 'adminDiscoverRemoved' }" :class="secondaryButton">
          Removed ({{ formatCount(removedTotal) }})
        </RouterLink>
      </div>
      <div role="group" aria-label="Lists" class="flex flex-wrap gap-1.5">
        <button
          v-for="chip in chips"
          :key="chip.value"
          type="button"
          :aria-pressed="feed === chip.value"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
          :class="feed === chip.value ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft hover:bg-tile'"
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
        <p class="text-body-lg font-semibold">The preview could not be loaded.</p>
        <button type="button" :class="textButton" @click="preview.refetch()">Try again</button>
      </div>
      <p v-else-if="!posts.length" class="rounded-[32px] bg-tile p-10 text-center text-body text-mute">
        Nothing to show yet. Discover fills up as people share public photos and videos.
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
            <span class="text-small font-semibold">{{ removedPosts[status.id] ? 'Removed' : 'Kept out' }}</span>
            <span v-if="!removedPosts[status.id]" class="max-w-full truncate text-caption text-mute">
              {{ status.account.acct }}
            </span>
            <button
              type="button"
              class="min-h-touch px-2 text-small font-semibold text-accent"
              :disabled="restore.isPending.value"
              @click="removedPosts[status.id] ? undoPost(status) : letIn(status.account, keptOut[status.account.id])"
            >
              Undo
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
              <DropdownMenu label="Post actions" :width="250" :title="status.account.acct">
                <template #trigger="{ toggle, expanded }">
                  <button
                    type="button"
                    :aria-label="`Actions for the post by ${status.account.acct}`"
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
                    Remove from Discover
                  </DropdownItem>
                  <DropdownItem icon="person-remove-outline" @select="keepingOut = status.account">
                    Keep {{ status.account.acct }} out of Discover
                  </DropdownItem>
                </template>
                <DropdownItem icon="open-outline" :href="status.url" external>Open post</DropdownItem>
                <DropdownItem
                  v-if="can('posts')"
                  icon="shield-checkmark-outline"
                  :to="{ name: 'adminPosts', query: { id: status.id } }"
                >
                  Moderate post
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
        {{ preview.isFetchingNextPage.value ? 'Loading' : 'Show more' }}
      </button>
    </section>

    <div id="categories" class="scroll-mt-6">
      <DiscoverCategories @notice="showNotice" />
    </div>

    <section aria-labelledby="discover-settings" class="flex flex-col gap-3" data-discover-settings>
      <div class="flex flex-col gap-0.5">
        <h2 id="discover-settings" class="text-title">Settings</h2>
        <p class="m-0 text-small text-mute">
          {{
            settings && !settings.editable
              ? 'These come from .env because the config cache is off (ENABLE_CONFIG_CACHE).'
              : 'Changes to what gets ranked apply on the next ranking.'
          }}
        </p>
      </div>
      <div v-if="settings" class="flex flex-col border-b border-line">
        <div class="flex items-center gap-4 border-t border-line py-4">
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="font-semibold">Guests can see Discover</span>
            <span class="text-small text-mute">
              People who are not logged in can open Discover and see what is popular.
            </span>
          </span>
          <AdminSwitch
            :checked="settings.public"
            label="Guests can see Discover"
            :disabled="!editable"
            @toggle="toggleSetting('public')"
          />
        </div>
        <div class="flex items-center gap-4 border-t border-line py-4">
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="font-semibold">Posts from other servers</span>
            <span class="text-small text-mute">
              Include public posts from servers this one talks to. Banned servers are always left out.
            </span>
          </span>
          <AdminSwitch
            :checked="settings.remote"
            label="Posts from other servers"
            :disabled="!editable"
            @toggle="toggleSetting('remote')"
          />
        </div>
        <div class="flex items-center gap-4 border-t border-line py-4">
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="font-semibold">Personalize For you</span>
            <span class="text-small text-mute">
              Pick posts for each person from what they like, bookmark and collect here. When off, everyone sees what is
              popular.
            </span>
          </span>
          <AdminSwitch
            :checked="settings.personalize"
            label="Personalize For you"
            :disabled="!editable"
            @toggle="toggleSetting('personalize')"
          />
        </div>
        <div class="flex items-center gap-4 border-t border-line py-4">
          <span class="flex min-w-0 flex-1 flex-col gap-0.5">
            <label for="discover-window" class="font-semibold">Ranking window</label>
            <span class="text-small text-mute">
              How far back posts can be ranked. A longer window shows more older posts.
            </span>
          </span>
          <select
            id="discover-window"
            :value="settings.window_days"
            :disabled="!editable"
            class="h-10 rounded-full border border-edge bg-surface pr-8 pl-3.5 text-small font-semibold disabled:opacity-40"
            @change="setWindow"
          >
            <option v-for="days in settings.windows" :key="days" :value="days">{{ days }} days</option>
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
