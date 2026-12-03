<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, onMounted, ref, watch, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import type { NotificationFilter } from '@/api/notifications'
import AppIcon from '@/components/AppIcon.vue'
import AvatarPair from '@/components/AvatarPair.vue'
import FollowRequestsModal from '@/components/FollowRequestsModal.vue'
import NotificationRow from '@/components/NotificationRow.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import { seedFollowState } from '@/composables/useFollow'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useLayout } from '@/composables/useLayout'
import { useFollowRequests, useNotifications } from '@/composables/useNotifications'
import { readNotifications, useUnreadCounts } from '@/composables/useUnreadCounts'
import { formatBadge, formatCount } from '@/utils/format'
import { groupNotifications } from '@/utils/notifications'

const FILTERS: { key: NotificationFilter; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'mentions', label: 'Mentions' },
  { key: 'follows', label: 'Follows' },
]

const { active } = useLayout()
const route = useRoute()
const router = useRouter()
const queryClient = useQueryClient()

const filter = ref<NotificationFilter>('all')
const sentinel = ref<HTMLElement | null>(null)
const requestsOpen = ref(route.query.requests === '1')

const notifications = useNotifications(filter)
const followRequests = useFollowRequests()
const counts = useUnreadCounts()
const fresh = ref(0)
let reading = false

const items = computed(() => notifications.data.value?.pages.flatMap((page) => page.data) ?? [])
const sections = computed(() => groupNotifications(items.value))
const requests = computed(() => followRequests.data.value ?? [])
const requestCount = computed(() => Math.max(requests.value.length, counts.data.value?.follow_requests ?? 0))
const requestSummary = computed(() => {
  const [first, ...rest] = requests.value
  if (!first) {
    return ''
  }
  if (rest.length === 0) {
    return first.acct
  }
  return `${first.acct} and ${formatCount(rest.length)} ${rest.length === 1 ? 'other' : 'others'}`
})

watchEffect(() => {
  for (const item of items.value) {
    if (item.type === 'follow' && item.account) {
      seedFollowState(item.account.id, item.relationship)
    }
  }
})

async function catchUp() {
  if (reading) {
    return
  }
  reading = true
  const unread = await readNotifications(queryClient)
  reading = false
  if (unread > 0) {
    fresh.value += unread
    if (!notifications.isFetching.value) {
      queryClient.invalidateQueries({ queryKey: keys.notifications() })
    }
  }
}

onMounted(catchUp)

watch(
  () => counts.data.value?.notifications ?? 0,
  (unread) => {
    if (unread > 0) {
      catchUp()
    }
  },
)

function closeRequests() {
  requestsOpen.value = false
  if (route.query.requests) {
    const query = { ...route.query }
    delete query.requests
    router.replace({ query })
  }
}

useInfiniteScroll(sentinel, () => {
  if (notifications.hasNextPage.value && !notifications.isFetchingNextPage.value) {
    notifications.fetchNextPage()
  }
})
</script>

<template>
  <div class="mx-auto flex w-full flex-col" :class="active === 'dock' ? 'max-w-[680px]' : 'max-w-[600px]'">
    <header v-if="active !== 'dock'" class="flex h-16 items-center">
      <h1 class="font-display text-title">Notifications</h1>
    </header>

    <SegmentedTabs
      v-model="filter"
      :options="FILTERS"
      label="Notification type"
      :variant="active === 'dock' ? 'pill' : 'underline'"
    />

    <button
      v-if="requests.length > 0"
      type="button"
      class="mt-2 flex items-center gap-3.5 border-b border-line py-1.5 text-left"
      :class="active === 'dock' ? 'min-h-[72px]' : 'min-h-[60px]'"
      @click="requestsOpen = true"
    >
      <AvatarPair :accounts="requests" :size="active === 'dock' ? 52 : 44" />
      <span class="flex min-w-0 flex-1 flex-col">
        <span class="font-semibold" :class="active === 'dock' ? 'text-[15px]' : ''">Follow requests</span>
        <span class="truncate text-caption text-mute">{{ requestSummary }}</span>
      </span>
      <span class="flex items-center gap-1.5 text-mute">
        <span
          class="flex h-[22px] min-w-[22px] items-center justify-center rounded-full bg-badge px-[7px] text-caption font-bold text-white tabular-nums"
        >
          {{ formatBadge(requestCount) }}
        </span>
        <AppIcon name="chevron-forward" :size="18" />
      </span>
    </button>

    <div
      v-if="notifications.isPending.value"
      class="flex animate-pulse flex-col gap-4 pt-8 motion-reduce:animate-none"
      aria-hidden="true"
    >
      <div v-for="n in 5" :key="n" class="flex items-center gap-3.5">
        <span class="size-11 rounded-full bg-tile" />
        <span class="h-3.5 flex-1 rounded-full bg-tile" />
        <span class="size-11 rounded-md bg-tile" />
      </div>
    </div>

    <div v-else-if="notifications.isError.value" class="flex flex-col items-start gap-3 py-10">
      <p class="text-mute">Notifications did not load.</p>
      <button
        type="button"
        class="h-touch rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
        @click="notifications.refetch()"
      >
        Try again
      </button>
    </div>

    <p v-else-if="sections.length === 0" class="py-10 text-mute">
      {{ filter === 'all' ? 'Nothing here yet.' : 'Nothing matches this filter yet.' }}
    </p>

    <template v-else>
      <div
        v-if="fresh > 0 && filter === 'all'"
        class="flex items-center gap-2.5 pt-5 text-small font-semibold text-accent"
      >
        <span aria-hidden="true" class="h-px flex-1 bg-accent/40" />
        {{ formatBadge(fresh) }} new
        <span aria-hidden="true" class="h-px flex-1 bg-accent/40" />
      </div>
      <section v-for="section in sections" :key="section.key" :aria-label="section.label" class="flex flex-col">
        <h2 class="pt-6 pb-1.5 text-[16px] font-semibold">{{ section.label }}</h2>
        <NotificationRow v-for="entry in section.entries" :key="entry.key" :entry="entry" :variant="active" />
      </section>
    </template>

    <div ref="sentinel" class="h-px" />
  </div>

  <FollowRequestsModal v-if="requestsOpen" :requests="requests" @close="closeRequests" />
</template>
