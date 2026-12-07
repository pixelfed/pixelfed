<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { measureMedia } from '@/composables/useMediaAspect'
import { useMediaViewer, type ViewerPost } from '@/composables/useMediaViewer'
import type { MediaAttachment } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { commentPhotoAspect } from '@/utils/commentPhoto'
import { isVideo, markLoaded } from '@/utils/media'

const props = defineProps<{
  status: ViewerPost
  item: MediaAttachment
}>()

const viewer = useMediaViewer()

watch(
  () => props.item,
  (item) => measureMedia(item),
  { immediate: true },
)

const aspect = computed(() => commentPhotoAspect(props.item))
const cover = computed(() => blurhashUrl(props.item.blurhash, aspect.value))
const loaded = ref(false)

function onLoad(event: Event) {
  markLoaded(event)
  loaded.value = true
}
</script>

<template>
  <button
    type="button"
    :aria-label="isVideo(item) ? 'Play video' : 'View photo'"
    :data-hero="`media:${item.id}`"
    data-comment-photo
    class="relative block w-full overflow-hidden bg-screen has-[img[data-loaded]]:bg-transparent"
    :style="{ aspectRatio: String(aspect) }"
    @click="viewer.open(status, 0)"
  >
    <img
      v-if="cover && !loaded"
      :src="cover"
      alt=""
      aria-hidden="true"
      class="absolute inset-0 size-full object-cover"
    />
    <img
      :src="isVideo(item) ? item.preview_url || item.url : item.url"
      :alt="item.description ?? ''"
      loading="lazy"
      decoding="async"
      class="absolute inset-0 size-full object-cover"
      @load="onLoad"
    />
    <span
      v-if="item.description"
      aria-hidden="true"
      class="absolute bottom-2 left-2 flex h-[18px] items-center rounded-[5px] bg-black/60 px-1.5 text-[10px] font-bold tracking-[0.04em] text-white"
    >
      ALT
    </span>
  </button>
</template>
