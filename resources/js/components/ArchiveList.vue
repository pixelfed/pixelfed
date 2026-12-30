<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import ArchiveGrid from '@/components/ArchiveGrid.vue'
import PostGridSkeleton from '@/components/PostGridSkeleton.vue'
import { useArchives } from '@/composables/useArchive'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'

withDefaults(
  defineProps<{
    note?: boolean
  }>(),
  {
    note: false,
  },
)

const sentinel = ref<HTMLElement | null>(null)
const archives = useArchives()
const posts = computed(() => archives.data.value?.pages.flatMap((page) => page.data) ?? [])

useInfiniteScroll(sentinel, () => {
  if (archives.hasNextPage.value && !archives.isFetchingNextPage.value) {
    archives.fetchNextPage()
  }
})
</script>

<template>
  <div class="flex flex-col" data-archive-list>
    <p v-if="note" class="flex items-center justify-center gap-1.5 pt-1 pb-3.5 text-caption text-mute">
      <AppIcon name="lock-closed-outline" :size="14" />
      Hidden from your profile and feeds. Only you can see this tab.
    </p>

    <PostGridSkeleton v-if="archives.isPending.value" />

    <p v-else-if="archives.isError.value" class="py-10 text-center text-mute">Your archive did not load.</p>

    <p v-else-if="posts.length === 0" class="py-10 text-center text-pretty text-mute">
      Nothing archived. Archive a post from its menu to hide it from your profile without deleting it.
    </p>

    <ArchiveGrid v-else :statuses="posts" />

    <div ref="sentinel" class="h-px" />
  </div>
</template>
