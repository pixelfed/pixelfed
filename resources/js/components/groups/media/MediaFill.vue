<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import GifLoop from '@/components/GifLoop.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import VideoStill from '@/components/VideoStill.vue'
import { useGifPlayback } from '@/composables/useGifPlayback'
import { formatClock } from '@/lib/videoTools'
import type { MediaAttachment } from '@/types/pixelfed'
import { fallBack, isKlipy, klipyFallback } from '@/utils/klipy'
import { isGif, isVideo, markLoaded, needsFrame } from '@/utils/media'

const props = withDefaults(
  defineProps<{
    item: MediaAttachment
    large?: boolean
    fit?: 'cover' | 'contain'
  }>(),
  {
    large: false,
    fit: 'cover',
  },
)

const playback = useGifPlayback()
const hovered = ref(false)

const gif = computed(() => isGif(props.item))
const clip = computed(() => isVideo(props.item) && !gif.value)
const klipy = computed(() => isKlipy(props.item))
const fallback = computed(() => klipyFallback(props.item))
const referrer = computed(() => (klipy.value ? 'no-referrer' : undefined))
const src = computed(() =>
  gif.value || clip.value
    ? props.item.preview_url || props.item.url
    : props.large
      ? props.item.url || props.item.preview_url
      : props.item.preview_url || props.item.url,
)
const still = computed(() => (needsFrame(props.item) ? props.item.url : null))
const length = computed(() => {
  const seconds = Number(props.item.meta?.original?.duration)
  return clip.value && Number.isFinite(seconds) && seconds > 0 ? formatClock(seconds) : ''
})
const badge = computed(() => gif.value && !playback.autoplay.value && !(hovered.value && playback.hover.value))
</script>

<template>
  <VideoStill v-if="still" :src="still" :fit="fit" :data-hero="`media:${item.id}`" @load="markLoaded" />
  <template v-else-if="fit === 'contain'">
    <img
      :src="item.preview_url || item.url"
      alt=""
      aria-hidden="true"
      loading="lazy"
      class="absolute inset-0 size-full scale-110 object-cover opacity-60 blur-2xl"
    />
    <img
      :src="src"
      :alt="item.description ?? ''"
      :data-hero="`media:${item.id}`"
      loading="lazy"
      decoding="async"
      :referrerpolicy="referrer"
      class="absolute inset-0 size-full object-contain"
      @load="markLoaded"
      @error="fallBack($event, gif ? null : fallback)"
    />
  </template>
  <img
    v-else
    :src="src"
    :alt="item.description ?? ''"
    :data-hero="`media:${item.id}`"
    loading="lazy"
    decoding="async"
    :referrerpolicy="referrer"
    class="absolute inset-0 size-full object-cover"
    @load="markLoaded"
    @error="fallBack($event, gif ? null : fallback)"
  />
  <span
    v-if="gif"
    data-group-gif
    class="@container absolute inset-0"
    @pointerenter="hovered = $event.pointerType === 'mouse'"
    @pointerleave="hovered = false"
  >
    <GifLoop
      :src="item.url"
      :hovered="hovered"
      :fit="fit"
      :chip="playback.autoplay.value && !klipy"
      :fallback="fallback"
      chip-class="bottom-2.5 left-2.5"
    />
    <template v-if="badge">
      <span
        aria-hidden="true"
        class="pointer-events-none absolute top-1/2 left-1/2 hidden -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-1.5 @min-[150px]:flex"
      >
        <span class="flex size-[52px] items-center justify-center rounded-full bg-black/55 text-white backdrop-blur-md">
          <AppIcon name="play" :size="22" />
        </span>
        <span class="text-[11px] font-extrabold tracking-[0.08em] text-white [text-shadow:0_1px_3px_rgba(0,0,0,0.6)]">
          GIF
        </span>
      </span>
      <span
        aria-hidden="true"
        class="pointer-events-none absolute bottom-1.5 left-1.5 flex h-[18px] items-center rounded-[5px] bg-black/65 px-1 text-[10px] font-bold tracking-[0.04em] text-white @min-[150px]:hidden"
      >
        GIF
      </span>
    </template>
  </span>
  <span v-if="clip" aria-hidden="true" class="@container pointer-events-none absolute inset-0" data-group-video>
    <span
      class="absolute top-1/2 left-1/2 flex size-9 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-white backdrop-blur-md @min-[150px]:size-[52px]"
    >
      <AppIcon name="play" :size="18" class="ml-0.5" />
    </span>
    <span
      v-if="length"
      class="absolute bottom-2 left-2 hidden h-[18px] items-center rounded-[5px] bg-black/60 px-1.5 text-[11px] font-semibold text-white @min-[150px]:flex"
    >
      {{ length }}
    </span>
  </span>
  <KlipyMark v-if="klipy" />
</template>
