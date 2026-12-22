<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GifLoop from '@/components/GifLoop.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import VideoStill from '@/components/VideoStill.vue'
import { measureMedia } from '@/composables/useMediaAspect'
import { useMediaViewer, type ViewerPost } from '@/composables/useMediaViewer'
import type { MediaAttachment } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { commentPhotoAspect } from '@/utils/commentPhoto'
import { fallBack, isKlipy, klipyFallback } from '@/utils/klipy'
import { isGif, isVideo, markLoaded, needsFrame } from '@/utils/media'

const props = defineProps<{
  status: ViewerPost
  item: MediaAttachment
}>()

const { t } = useI18n()
const viewer = useMediaViewer()

watch(
  () => props.item,
  (item) => measureMedia(item),
  { immediate: true },
)

const aspect = computed(() => commentPhotoAspect(props.item))
const cover = computed(() => blurhashUrl(props.item.blurhash, aspect.value))
const loaded = ref(false)
const hovered = ref(false)
const klipy = computed(() => isKlipy(props.item))

function onLoad(event: Event) {
  markLoaded(event)
  loaded.value = true
}
</script>

<template>
  <button
    type="button"
    :aria-label="
      isGif(item)
        ? t('webui.groups.group_comment_photo.view_gif')
        : isVideo(item)
          ? t('webui.groups.group_comment_photo.play_video')
          : t('webui.groups.group_comment_photo.view_photo')
    "
    :data-hero="`media:${item.id}`"
    data-comment-photo
    class="relative block w-full overflow-hidden bg-screen has-[img[data-loaded]]:bg-transparent"
    :style="{ aspectRatio: String(aspect) }"
    @click="viewer.open(status, 0)"
    @pointerenter="hovered = true"
    @pointerleave="hovered = false"
  >
    <img
      v-if="cover && !loaded"
      :src="cover"
      alt=""
      aria-hidden="true"
      class="absolute inset-0 size-full object-cover"
    />
    <VideoStill v-if="needsFrame(item)" :src="item.url" @load="onLoad" />
    <img
      v-else
      :src="isVideo(item) ? item.preview_url || item.url : item.url"
      :alt="item.description ?? ''"
      loading="lazy"
      decoding="async"
      :referrerpolicy="klipy ? 'no-referrer' : undefined"
      class="absolute inset-0 size-full object-cover"
      @load="onLoad"
      @error="fallBack($event, isVideo(item) ? null : klipyFallback(item))"
    />
    <template v-if="klipy">
      <GifLoop v-if="isGif(item)" :src="item.url" :hovered="hovered" :chip="false" :fallback="klipyFallback(item)" />
      <span
        v-else-if="isVideo(item)"
        aria-hidden="true"
        class="pointer-events-none absolute top-1/2 left-1/2 flex size-11 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-white"
      >
        <AppIcon name="play" :size="20" />
      </span>
      <KlipyMark />
    </template>
    <span
      v-else-if="isGif(item)"
      aria-hidden="true"
      class="pointer-events-none absolute top-1/2 left-1/2 flex -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-1"
    >
      <span class="flex size-11 items-center justify-center rounded-full bg-black/55 text-white">
        <AppIcon name="play" :size="20" />
      </span>
      <span class="text-[10px] font-extrabold tracking-[0.08em] text-white [text-shadow:0_1px_3px_rgba(0,0,0,0.6)]">
        GIF
      </span>
    </span>
    <span
      v-if="item.description && !klipy"
      aria-hidden="true"
      class="absolute bottom-2 left-2 flex h-[18px] items-center rounded-[5px] bg-black/60 px-1.5 text-[10px] font-bold tracking-[0.04em] text-white"
    >
      {{ t('webui.groups.group_comment_photo.alt_badge') }}
    </span>
  </button>
</template>
