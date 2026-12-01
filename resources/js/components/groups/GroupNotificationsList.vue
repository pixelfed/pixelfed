<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import { useGroupNotifications, useMarkGroupNotificationsRead } from '@/composables/useGroupAdmin'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { timeAgo } from '@/utils/format'
import { notificationRoute, notificationText } from '@/utils/groups'

const notifications = useGroupNotifications()
const markRead = useMarkGroupNotificationsRead()
const sentinel = ref<HTMLElement | null>(null)
const marked = ref(false)

const list = computed(() => notifications.data.value?.pages.flatMap((page) => page.data) ?? [])

function markOnce() {
  if (!marked.value && list.value.some((item) => !item.read)) {
    marked.value = true
    markRead.mutate()
  }
}

onMounted(markOnce)
watch(list, markOnce)

useInfiniteScroll(sentinel, () => {
  if (notifications.hasNextPage.value && !notifications.isFetchingNextPage.value) {
    notifications.fetchNextPage()
  }
})
</script>

<template>
  <div class="flex flex-col">
    <div v-if="notifications.isPending.value" class="flex flex-col gap-4" aria-busy="true">
      <div v-for="index in 5" :key="index" class="flex items-center gap-3">
        <span class="size-11 rounded-full bg-tile" />
        <span class="h-3.5 w-3/5 rounded-full bg-tile" />
      </div>
    </div>

    <p v-else-if="notifications.isError.value" class="py-10 text-center text-mute">Notifications did not load.</p>

    <div
      v-else-if="list.length === 0"
      class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center"
    >
      <AppIcon name="notifications-outline" :size="32" class="text-mute" />
      <p class="font-semibold">Nothing new</p>
      <p class="max-w-[320px] text-small text-pretty text-mute">
        Likes, comments and join requests from your groups show up here.
      </p>
    </div>

    <ul v-else class="flex flex-col">
      <li v-for="item in list" :key="item.id">
        <RouterLink
          :to="notificationRoute(item)"
          class="-mx-3 flex items-start gap-3 rounded-2xl px-3 py-3 hover:bg-tile"
        >
          <span class="relative shrink-0">
            <Avatar :src="item.account.avatar" :name="item.account.username" :size="44" />
            <GroupAvatar
              :src="item.group.avatar"
              :name="item.group.name"
              :size="22"
              class="absolute -right-1 -bottom-1 ring-2 ring-bg"
            />
          </span>
          <span class="flex min-w-0 flex-1 flex-col gap-0.5 pt-0.5 leading-[1.35]">
            <span class="text-[15px] text-pretty">
              <strong class="font-semibold">{{ item.account.acct }}</strong>
              {{ notificationText(item) }}
              <strong class="font-semibold">{{ item.group.name }}</strong>
            </span>
            <span v-if="item.excerpt" class="line-clamp-2 text-small text-ink-soft">{{ item.excerpt }}</span>
            <time :datetime="item.created_at" class="text-caption text-mute">{{ timeAgo(item.created_at) }}</time>
          </span>
          <span v-if="!item.read" class="mt-2 size-2.5 shrink-0 rounded-full bg-accent">
            <span class="sr-only">New</span>
          </span>
        </RouterLink>
      </li>
    </ul>

    <p v-if="notifications.isFetchingNextPage.value" class="py-6 text-center text-small text-mute">Loading more</p>
    <div ref="sentinel" class="h-px" />
  </div>
</template>
