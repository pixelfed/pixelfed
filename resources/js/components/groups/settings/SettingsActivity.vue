<script setup lang="ts">
import { computed, ref } from 'vue'
import Avatar from '@/components/Avatar.vue'
import { useGroupActivity } from '@/composables/useGroupAdmin'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import type { Group } from '@/types/groups'
import { timeAgo } from '@/utils/format'
import { activityParts } from '@/utils/groups'

const props = defineProps<{
  group: Group
}>()

const activity = useGroupActivity(() => props.group.id)
const sentinel = ref<HTMLElement | null>(null)

const list = computed(() =>
  (activity.data.value?.pages.flatMap((page) => page.data) ?? []).map((entry) => ({
    entry,
    parts: activityParts(entry),
  })),
)

useInfiniteScroll(sentinel, () => {
  if (activity.hasNextPage.value && !activity.isFetchingNextPage.value) {
    activity.fetchNextPage()
  }
})
</script>

<template>
  <div class="flex flex-col gap-4">
    <p class="text-[15px] text-pretty text-ink-soft">
      Joins, moderation and settings changes. Only admins can see this.
    </p>

    <div v-if="activity.isPending.value" class="flex flex-col gap-4" aria-busy="true">
      <div v-for="index in 6" :key="index" class="flex items-center gap-3">
        <span class="size-9 rounded-full bg-tile" />
        <span class="h-3.5 w-3/5 rounded-full bg-tile" />
      </div>
    </div>

    <p v-else-if="activity.isError.value" class="py-6 text-mute">Activity did not load.</p>

    <p v-else-if="list.length === 0" class="rounded-tile bg-tile px-5 py-8 text-center text-mute">No activity yet.</p>

    <ol v-else class="flex flex-col">
      <li v-for="{ entry, parts } in list" :key="entry.id" class="flex items-start gap-3 border-b border-line py-3">
        <Avatar :src="entry.account.avatar" :name="entry.account.username" :size="36" />
        <span class="flex min-w-0 flex-1 flex-col gap-0.5 leading-[1.35]">
          <span class="text-[15px] text-pretty wrap-anywhere">
            <strong class="font-semibold">{{ entry.account.acct }}</strong>
            {{ parts.verb }}
            <strong v-if="entry.target" class="font-semibold">{{ entry.target.acct }}</strong>
            <template v-if="parts.suffix">{{ ' ' + parts.suffix }}</template>
          </span>
          <time :datetime="entry.created_at" class="text-caption text-mute">{{ timeAgo(entry.created_at) }}</time>
        </span>
      </li>
    </ol>

    <p v-if="activity.isFetchingNextPage.value" class="py-4 text-center text-small text-mute">Loading more</p>
    <div ref="sentinel" class="h-px" />
  </div>
</template>
