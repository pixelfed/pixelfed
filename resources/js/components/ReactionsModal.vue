<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AccountRow from '@/components/AccountRow.vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FollowButton from '@/components/FollowButton.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import PostLink from '@/components/PostLink.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import { useQuotes, useReactions, useReactionsModal } from '@/composables/useReactions'
import { useSession } from '@/composables/useSession'
import { cropSrc, cropStyle } from '@/lib/focus'
import { formatCount } from '@/utils/format'
import { plainText } from '@/utils/statuses'

const route = useRoute()
const { user } = useSession()
const { status, kind, noun, close } = useReactionsModal()

const text = ref('')
const query = ref('')
const scroller = ref<HTMLElement | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined

const statusId = computed(() => status.value?.id ?? '')
const list = useReactions(statusId, kind, query)
const tab = ref<'shares' | 'quotes'>('shares')
const quoteCount = computed(() => status.value?.quotes_count ?? 0)
const tabbed = computed(() => kind.value === 'shares' && noun.value === 'post' && quoteCount.value > 0)
const showQuotes = computed(() => tabbed.value && tab.value === 'quotes')
const quotes = useQuotes(statusId, showQuotes)
const quoteItems = computed(() => quotes.data.value?.pages.flatMap((page) => page.data) ?? [])
const tabs = computed(() => [
  { key: 'shares' as const, label: `Shares ${formatCount(status.value?.reblogs_count ?? 0)}` },
  { key: 'quotes' as const, label: `Quotes ${formatCount(quoteCount.value)}` },
])

watch(
  () => [statusId.value, kind.value],
  () => {
    tab.value = (status.value?.reblogs_count ?? 0) === 0 && quoteCount.value > 0 ? 'quotes' : 'shares'
  },
  { immediate: true },
)

const accounts = computed(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const title = computed(() => (kind.value === 'shares' ? 'Shares' : 'Likes'))
const verb = computed(() => (kind.value === 'shares' ? 'shared' : 'liked'))
const empty = computed(() => {
  if (query.value) {
    return `No one matching “${query.value}” ${verb.value} this ${noun.value}.`
  }
  return kind.value === 'shares' ? `No one has shared this ${noun.value} yet.` : `No likes on this ${noun.value} yet.`
})

function loadMore() {
  if (showQuotes.value) {
    if (quotes.hasNextPage.value && !quotes.isFetchingNextPage.value) {
      quotes.fetchNextPage()
    }
    return
  }
  if (list.hasNextPage.value && !list.isFetchingNextPage.value) {
    list.fetchNextPage()
  }
}

function onScroll() {
  const el = scroller.value
  if (el && el.scrollHeight - el.scrollTop - el.clientHeight <= 200) {
    loadMore()
  }
}

watch(text, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    query.value = value.trim()
  }, 250)
})

watch(
  () => accounts.value.length,
  async () => {
    await nextTick()
    onScroll()
  },
)

watch(
  () => route.fullPath,
  () => close(),
)

onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <ModalShell v-if="status" :label="title" panel="w-full max-w-[420px]" @close="close">
    <div class="flex h-[min(640px,calc(100dvh-3rem))] w-full flex-col overflow-hidden rounded-2xl bg-surface">
      <header class="relative flex h-14 shrink-0 items-center justify-center border-b border-line">
        <h2 class="text-[16px] font-semibold">{{ title }}</h2>
        <span class="absolute top-1.5 right-1.5">
          <IconButton icon="close" label="Close" @click="close" />
        </span>
      </header>

      <div v-if="tabbed" class="flex shrink-0 px-4 pt-3">
        <SegmentedTabs v-model="tab" :options="tabs" label="Shares and quotes" variant="pill" />
      </div>

      <div v-if="showQuotes" class="shrink-0 pt-1"></div>
      <div v-else-if="user" class="shrink-0 px-4 pt-3 pb-1">
        <label class="flex h-10 items-center gap-2 rounded-full bg-tile px-3.5 text-mute">
          <AppIcon name="search-outline" :size="16" />
          <input
            v-model="text"
            type="search"
            placeholder="Search"
            :aria-label="`Search people who ${verb} this ${noun}`"
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute [&::-webkit-search-cancel-button]:hidden"
          />
          <button
            v-if="text"
            type="button"
            aria-label="Clear search"
            class="-mr-2 flex size-8 items-center justify-center rounded-full hover:bg-screen"
            @click="text = ''"
          >
            <AppIcon name="close" :size="16" />
          </button>
        </label>
      </div>
      <div v-else class="shrink-0 px-4 pt-3 pb-1"></div>

      <div ref="scroller" class="flex min-h-0 flex-1 flex-col overflow-y-auto px-4 pb-2" @scroll.passive="onScroll">
        <template v-if="showQuotes">
          <div
            v-if="quotes.isPending.value"
            class="flex animate-pulse flex-col gap-4 py-3 motion-reduce:animate-none"
            aria-hidden="true"
          >
            <div v-for="n in 4" :key="n" class="flex items-center gap-3">
              <span class="size-9 rounded-full bg-tile" />
              <span class="h-3.5 flex-1 rounded-full bg-tile" />
            </div>
          </div>
          <div v-else-if="quotes.isError.value" class="flex flex-col items-center gap-2 py-8 text-center text-mute">
            <p>Quotes did not load.</p>
            <button type="button" class="min-h-touch font-semibold text-accent" @click="quotes.refetch()">
              Try again
            </button>
          </div>
          <p v-else-if="quoteItems.length === 0" class="py-8 text-center text-pretty text-mute">
            No quotes you can see yet.
          </p>
          <ul v-else class="flex flex-col" data-quote-list>
            <li v-for="item in quoteItems" :key="item.id" class="border-t border-line first:border-t-0">
              <PostLink :status="item" class="flex items-start gap-3 py-3">
                <Avatar :src="item.account.avatar" :name="item.account.username" :size="36" />
                <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                  <span class="truncate font-semibold">{{ item.account.acct }}</span>
                  <span class="line-clamp-2 text-[14px] leading-[1.4] text-ink-soft">
                    <EmojiText :text="plainText(item)" :emojis="item.emojis" />
                  </span>
                </span>
                <img
                  v-if="item.media_attachments?.[0]"
                  :src="cropSrc(item.media_attachments[0])"
                  alt=""
                  loading="lazy"
                  class="size-13 shrink-0 rounded-md object-cover"
                  :style="cropStyle(item.media_attachments[0])"
                />
              </PostLink>
            </li>
          </ul>
          <div
            v-if="quotes.isFetchingNextPage.value"
            role="status"
            aria-label="Loading more"
            class="flex justify-center py-3"
          >
            <span
              aria-hidden="true"
              class="size-[18px] animate-spin rounded-full border-2 border-line border-t-mute motion-reduce:animate-none"
            />
          </div>
        </template>
        <div
          v-else-if="list.isPending.value"
          class="flex animate-pulse flex-col gap-4 py-3 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <div v-for="n in 6" :key="n" class="flex items-center gap-3">
            <span class="size-11 rounded-full bg-tile" />
            <span class="h-3.5 flex-1 rounded-full bg-tile" />
          </div>
        </div>

        <div v-else-if="list.isError.value" class="flex flex-col items-center gap-2 py-8 text-center text-mute">
          <p>{{ title }} did not load.</p>
          <button type="button" class="min-h-touch font-semibold text-accent" @click="list.refetch()">Try again</button>
        </div>

        <p v-else-if="accounts.length === 0" class="py-8 text-center text-pretty text-mute">{{ empty }}</p>

        <ul v-else class="flex flex-col">
          <li v-for="item in accounts" :key="item.id">
            <AccountRow
              :name="item.acct"
              :avatar="item.avatar"
              :sub="item.display_name"
              :emojis="item.emojis"
              :to="{ name: 'profile', params: { username: item.acct } }"
              :size="44"
              class="min-h-[60px]"
            >
              <FollowButton v-if="user && item.id !== user.id" :account="item" variant="pill" class="shrink-0" />
            </AccountRow>
          </li>
        </ul>

        <div
          v-if="list.isFetchingNextPage.value"
          role="status"
          aria-label="Loading more"
          class="flex justify-center py-3"
        >
          <span
            aria-hidden="true"
            class="size-[18px] animate-spin rounded-full border-2 border-line border-t-mute motion-reduce:animate-none"
          />
        </div>
      </div>
    </div>
  </ModalShell>
</template>
