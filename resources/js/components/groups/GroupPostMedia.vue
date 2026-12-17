<script setup lang="ts">
import { computed } from 'vue'
import CommentMedia from '@/components/CommentMedia.vue'
import MediaCarousel from '@/components/groups/media/MediaCarousel.vue'
import MediaCollage from '@/components/groups/media/MediaCollage.vue'
import MediaStack from '@/components/groups/media/MediaStack.vue'
import MediaThumbs from '@/components/groups/media/MediaThumbs.vue'
import { useLayout } from '@/composables/useLayout'
import { useMediaViewer } from '@/composables/useMediaViewer'
import type { GroupMediaLayout, GroupPost } from '@/types/groups'

const props = withDefaults(
  defineProps<{
    post: GroupPost
    layout?: GroupMediaLayout | null
    detail?: boolean
  }>(),
  {
    layout: null,
    detail: false,
  },
)

const SIZES: Record<GroupMediaLayout, { feed: [number, number]; detail: [number, number] }> = {
  strip: { feed: [300, 240], detail: [420, 340] },
  collage: { feed: [360, 280], detail: [520, 400] },
  carousel: { feed: [420, 320], detail: [540, 400] },
  thumbnails: { feed: [112, 84], detail: [0, 0] },
  photo: { feed: [480, 360], detail: [0, 0] },
}

const { active } = useLayout()
const viewer = useMediaViewer()

const mode = computed<GroupMediaLayout>(() => props.layout ?? props.post.group?.media_layout ?? 'strip')
const size = computed(() => {
  const pair = SIZES[mode.value][props.detail ? 'detail' : 'feed']
  return active.value === 'dock' ? pair[1] : pair[0]
})
const stripPost = computed(() => ({ ...props.post, sensitive: false }))

function open(index: number) {
  viewer.open(props.post, index)
}
</script>

<template>
  <CommentMedia v-if="mode === 'strip'" :status="stripPost" :height="size" class="-my-1.5" />
  <MediaCollage
    v-else-if="mode === 'collage'"
    :media="post.media_attachments"
    :height="size"
    :large="detail"
    @open="open"
  />
  <MediaCarousel
    v-else-if="mode === 'carousel'"
    :media="post.media_attachments"
    :height="size"
    :strip="detail"
    @open="open"
  />
  <MediaThumbs
    v-else-if="mode === 'thumbnails'"
    :media="post.media_attachments"
    :size="size"
    :grid="detail"
    @open="open"
  />
  <MediaStack v-else :media="post.media_attachments" :height="size" :all="detail" @open="open" />
</template>
