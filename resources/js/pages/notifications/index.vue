<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, onMounted, ref, watch, watchEffect } from 'vue'
import { useI18n } from 'vue-i18n'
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
import { useProtectedCommentsAvailable } from '@/composables/useProtectedComments'
import { readNotifications, useUnreadCounts } from '@/composables/useUnreadCounts'
import { formatBadge, formatCount } from '@/utils/format'
import { groupNotifications, idAfter, type NotificationEntry } from '@/utils/notifications'

const { t } = useI18n()
const FILTERS = computed<{ key: NotificationFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'mentions', label: t('webui.notifications.mentions') },
  { key: 'follows', label: t('webui.notifications.follows') },
])

const protectedAvailable = useProtectedCommentsAvailable()
const filters = computed(() =>
  protectedAvailable.value
    ? [
        ...FILTERS.value,
        { key: 'comment_requests' as NotificationFilter, label: t('webui.notifications.comment_requests') },
      ]
    : FILTERS.value,
)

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
const since = ref<string | null>(null)
let opened = false
let reading = false

const items = computed(() => notifications.data.value?.pages.flatMap((page) => page.data) ?? [])
const sections = computed(() => groupNotifications(items.value, Date.now(), t))
const caughtUpAfter = computed(() => {
  const entries = sections.value.flatMap((section) => section.entries)
  for (let index = entries.length - 1; index >= 0; index--) {
    if (isUnread(entries[index])) {
      return index === entries.length - 1 && notifications.hasNextPage.value ? null : entries[index].key
    }
  }
  return null
})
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
  return t('webui.notifications.requests_summary', { acct: first.acct, count: formatCount(rest.length) }, rest.length)
})

watchEffect(() => {
  for (const item of items.value) {
    if (item.type === 'follow' && item.account) {
      seedFollowState(item.account.id, item.relationship)
    }
  }
})

function isUnread(entry: NotificationEntry): boolean {
  return since.value !== null && idAfter(entry.newestId, since.value)
}

async function catchUp() {
  if (reading) {
    return
  }
  reading = true
  const marker = await readNotifications(queryClient)
  reading = false
  if (!marker) {
    return
  }
  if (!opened) {
    opened = true
    since.value = marker.previous_read_id
  }
  if (marker.previous_read_id !== marker.last_read_id && !notifications.isFetching.value) {
    queryClient.invalidateQueries({ queryKey: keys.notifications() })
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

const { recheck } = useInfiniteScroll(sentinel, () => {
  if (notifications.hasNextPage.value && !notifications.isFetchingNextPage.value) {
    notifications.fetchNextPage()
  }
})

watch(() => notifications.data.value?.pages.length ?? 0, recheck, { flush: 'post' })
</script>

<template>
  <div class="mx-auto flex w-full flex-col" :class="active === 'dock' ? 'max-w-[680px]' : 'max-w-[600px]'">
    <header v-if="active !== 'dock'" class="flex h-16 items-center">
      <h1 class="font-display text-title">{{ t('webui.notifications.title') }}</h1>
    </header>

    <SegmentedTabs
      v-model="filter"
      :options="filters"
      :label="t('webui.notifications.type_label')"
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
        <span class="font-semibold" :class="active === 'dock' ? 'text-[15px]' : ''">
          {{ t('webui.notifications.follow_requests') }}
        </span>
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
      <p class="text-mute">{{ t('webui.notifications.load_failed') }}</p>
      <button
        type="button"
        class="h-touch rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
        @click="notifications.refetch()"
      >
        {{ t('webui.common.try_again') }}
      </button>
    </div>

    <p v-else-if="sections.length === 0" class="py-10 text-mute">
      {{ filter === 'all' ? t('webui.notifications.empty') : t('webui.notifications.empty_filtered') }}
    </p>

    <section v-for="section in sections" v-else :key="section.key" :aria-label="section.label" class="flex flex-col">
      <h2 class="pt-6 pb-1.5 text-[16px] font-semibold">{{ section.label }}</h2>
      <template v-for="entry in section.entries" :key="entry.key">
        <NotificationRow :entry="entry" :variant="active" :unread="isUnread(entry)" />
        <p
          v-if="entry.key === caughtUpAfter"
          class="flex items-center gap-2.5 pt-3.5 pb-0.5 text-small font-semibold text-mute"
        >
          <span aria-hidden="true" class="h-px flex-1 bg-line" />
          <AppIcon name="checkmark-circle" :size="18" class="text-accent" />
          {{ t('webui.notifications.caught_up') }}
          <span aria-hidden="true" class="h-px flex-1 bg-line" />
        </p>
      </template>
    </section>

    <div ref="sentinel" class="h-px" />
  </div>

  <FollowRequestsModal v-if="requestsOpen" :requests="requests" @close="closeRequests" />
</template>
