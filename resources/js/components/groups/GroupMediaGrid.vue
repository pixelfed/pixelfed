<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import GifLoop from '@/components/GifLoop.vue'
import VideoStill from '@/components/VideoStill.vue'
import { useGroupMedia } from '@/composables/useGroups'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { groupPostRoute, isClip } from '@/utils/groups'
import { isGif, needsFrame } from '@/utils/media'

const props = defineProps<{
  groupId: string
}>()

const media = useGroupMedia(() => props.groupId)
const sentinel = ref<HTMLElement | null>(null)
const hovered = ref<string | null>(null)

const posts = computed(() =>
  (media.data.value?.pages.flatMap((page) => page.data) ?? []).filter((post) => post.media_attachments.length > 0),
)

useInfiniteScroll(sentinel, () => {
  if (media.hasNextPage.value && !media.isFetchingNextPage.value) {
    media.fetchNextPage()
  }
})
</script>

<template>
  <div class="@container flex flex-col">
    <div v-if="media.isPending.value" class="grid grid-cols-3 gap-1.5 @xl:grid-cols-4" aria-busy="true">
      <span v-for="index in 8" :key="index" class="aspect-square rounded-md bg-tile" />
    </div>

    <p v-else-if="media.isError.value" class="py-10 text-center text-mute">Photos did not load.</p>

    <p v-else-if="posts.length === 0" class="py-10 text-center text-mute">No photos shared yet.</p>

    <div v-else class="grid grid-cols-3 gap-1.5 @xl:grid-cols-4">
      <RouterLink
        v-for="post in posts"
        :key="post.id"
        :to="groupPostRoute(post.group_id, post.id)"
        :aria-label="`Post by ${post.account.acct}`"
        class="relative block aspect-square overflow-hidden rounded-md bg-tile"
        @pointerenter="hovered = $event.pointerType === 'mouse' ? post.id : null"
        @pointerleave="hovered = null"
      >
        <VideoStill v-if="needsFrame(post.media_attachments[0])" :src="post.media_attachments[0].url" />
        <img
          v-else
          :src="post.media_attachments[0].preview_url || post.media_attachments[0].url"
          :alt="post.media_attachments[0].description || ''"
          loading="lazy"
          class="size-full object-cover"
        />
        <GifLoop
          v-if="isGif(post.media_attachments[0])"
          :src="post.media_attachments[0].url"
          :hovered="hovered === post.id"
          :chip="post.media_attachments.length === 1"
          chip-class="top-2 right-2"
        />
        <span
          v-if="post.media_attachments.length > 1"
          class="absolute top-2 right-2 flex size-7 items-center justify-center rounded-lg bg-black/45 text-white"
        >
          <AppIcon name="images-outline" :size="16" />
          <span class="sr-only">{{ post.media_attachments.length }} photos</span>
        </span>
        <span
          v-else-if="isClip(post.media_attachments[0])"
          class="absolute top-2 right-2 flex size-7 items-center justify-center rounded-lg bg-black/45 text-white"
          data-group-video
        >
          <AppIcon name="play" :size="14" />
          <span class="sr-only">Video</span>
        </span>
      </RouterLink>
    </div>

    <p v-if="media.isFetchingNextPage.value" class="py-6 text-center text-small text-mute">Loading more</p>
    <div ref="sentinel" class="h-px" />
  </div>
</template>
