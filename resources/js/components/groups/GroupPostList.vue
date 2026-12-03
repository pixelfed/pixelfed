<script setup lang="ts">
import { computed, ref } from 'vue'
import GroupPostCard from '@/components/groups/GroupPostCard.vue'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import type { GroupMediaLayout, GroupPost } from '@/types/groups'
import type { CursorPage } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    pages: CursorPage<GroupPost>[] | undefined
    pending: boolean
    error: boolean
    hasNext: boolean
    fetchingNext: boolean
    canInteract?: boolean
    canModerate?: boolean
    showGroup?: boolean
    empty?: string
    layout?: GroupMediaLayout | null
    canComment?: boolean
  }>(),
  {
    layout: null,
    canComment: false,
    canInteract: false,
    canModerate: false,
    showGroup: false,
    empty: 'No posts yet.',
  },
)

const emit = defineEmits<{
  more: []
}>()

const sentinel = ref<HTMLElement | null>(null)
const posts = computed(() => props.pages?.flatMap((page) => page.data) ?? [])

useInfiniteScroll(sentinel, () => {
  if (props.hasNext && !props.fetchingNext) {
    emit('more')
  }
})
</script>

<template>
  <div class="flex flex-col">
    <div v-if="pending" class="flex flex-col gap-8" aria-busy="true" aria-label="Loading posts">
      <div v-for="index in 3" :key="index" class="flex flex-col gap-3">
        <div class="flex items-center gap-3">
          <span class="size-10 rounded-full bg-tile" />
          <span class="flex flex-col gap-1.5">
            <span class="h-3.5 w-28 rounded-full bg-tile" />
            <span class="h-3 w-16 rounded-full bg-tile" />
          </span>
        </div>
        <span class="h-3.5 w-4/5 rounded-full bg-tile" />
        <span class="h-3.5 w-3/5 rounded-full bg-tile" />
      </div>
    </div>

    <p v-else-if="error" class="py-10 text-center text-mute">Posts did not load.</p>

    <div v-else-if="posts.length === 0" class="py-10 text-center text-mute">
      <slot name="empty">{{ empty }}</slot>
    </div>

    <template v-else>
      <GroupPostCard
        v-for="(post, index) in posts"
        :key="post.id"
        :post="post"
        :can-interact="canInteract"
        :can-moderate="canModerate"
        :show-group="showGroup"
        :layout="layout"
        :can-comment="canComment"
        :class="index < posts.length - 1 ? 'mb-5 border-b border-line pb-5' : ''"
      />
      <p v-if="fetchingNext" class="py-6 text-center text-small text-mute">Loading more</p>
    </template>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
