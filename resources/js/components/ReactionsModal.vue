<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AccountRow from '@/components/AccountRow.vue'
import AppIcon from '@/components/AppIcon.vue'
import FollowButton from '@/components/FollowButton.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useReactions, useReactionsModal } from '@/composables/useReactions'
import { useSession } from '@/composables/useSession'

const route = useRoute()
const { user } = useSession()
const { status, kind, noun, close } = useReactionsModal()

const text = ref('')
const query = ref('')
const scroller = ref<HTMLElement | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined

const statusId = computed(() => status.value?.id ?? '')
const list = useReactions(statusId, kind, query)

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

      <div v-if="user" class="shrink-0 px-4 pt-3 pb-1">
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
        <div
          v-if="list.isPending.value"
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
