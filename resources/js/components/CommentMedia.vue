<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import GifLoop from '@/components/GifLoop.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import VideoStill from '@/components/VideoStill.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { measureMedia, mediaAspect } from '@/composables/useMediaAspect'
import { useMediaViewer, type ViewerPost } from '@/composables/useMediaViewer'
import { motionReduced } from '@/composables/useMotion'
import { cropStyle } from '@/lib/focus'
import type { MediaAttachment, Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { fallBack, isKlipy, klipyFallback } from '@/utils/klipy'
import { isGif, isVideo, markLoaded, needsFrame } from '@/utils/media'

const MIN_ASPECT = 0.5
const MAX_ASPECT = 2

const props = withDefaults(
  defineProps<{
    status: ViewerPost & Pick<Status, 'sensitive' | 'spoiler_text'>
    height?: number
    bleed?: number
  }>(),
  {
    height: 180,
    bleed: 0,
  },
)

const viewer = useMediaViewer()
const { settings } = useFeedSettings()

const track = ref<HTMLElement | null>(null)
const revealed = ref(false)
const atStart = ref(true)
const atEnd = ref(true)
const loaded = ref<Record<string, true>>({})
const hovered = ref<string | null>(null)

function onLoad(event: Event, item: MediaAttachment) {
  markLoaded(event)
  loaded.value = { ...loaded.value, [item.id]: true }
}
let observer: ResizeObserver | null = null

const media = computed(() => props.status.media_attachments ?? [])
const blurred = computed(
  () =>
    settings.value.blurSensitive && !!props.status.sensitive && !props.status.spoiler_text?.trim() && !revealed.value,
)

watch(media, (items) => items.forEach((item) => measureMedia(item)), { immediate: true })

function widthOf(item: MediaAttachment): number {
  const aspect = Math.min(MAX_ASPECT, Math.max(MIN_ASPECT, mediaAspect(item)))
  return Math.round(props.height * aspect)
}

function duration(item: MediaAttachment): string {
  const seconds = Number(item.meta?.original?.duration)
  if (!Number.isFinite(seconds) || seconds <= 0) {
    return ''
  }
  const total = Math.round(seconds)
  return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`
}

function label(item: MediaAttachment, position: number): string {
  const what = isGif(item) ? 'View GIF' : isVideo(item) ? 'Play video' : 'View photo'
  return media.value.length > 1 ? `${what} ${position + 1} of ${media.value.length}` : what
}

function update() {
  const el = track.value
  if (!el) {
    return
  }
  const left = Math.abs(el.scrollLeft)
  atStart.value = left <= 2
  atEnd.value = left + el.clientWidth >= el.scrollWidth - 2
}

function scrollBy(direction: 1 | -1) {
  const el = track.value
  if (!el) {
    return
  }
  const reduced = motionReduced()
  el.scrollBy({ left: direction * el.clientWidth * 0.8, behavior: reduced ? 'auto' : 'smooth' })
}

watch(track, (el) => {
  observer?.disconnect()
  if (el) {
    observer = new ResizeObserver(update)
    observer.observe(el)
    update()
  }
})

onBeforeUnmount(() => observer?.disconnect())

const arrow =
  'absolute top-1/2 z-10 hidden size-9 -translate-y-1/2 items-center justify-center rounded-full bg-surface text-ink shadow-dock group-hover/strip:flex [@media(hover:none)]:hidden'
</script>

<template>
  <div
    v-if="media.length"
    class="group/strip relative py-1.5"
    :style="bleed ? { marginRight: `-${bleed}px` } : undefined"
  >
    <div
      ref="track"
      class="flex snap-x [scrollbar-width:none] gap-1.5 overflow-x-auto overscroll-x-contain [&::-webkit-scrollbar]:hidden"
      @scroll.passive="update"
    >
      <button
        v-for="(item, position) in media"
        :key="item.id"
        type="button"
        :aria-label="label(item, position)"
        :data-hero="`media:${item.id}`"
        class="relative shrink-0 snap-start overflow-hidden rounded-xl bg-tile shadow-[inset_0_0_0_1px_rgb(0_0_0/0.06)] last:snap-end has-[img[data-loaded]]:bg-transparent"
        :style="{ width: `${widthOf(item)}px`, height: `${height}px` }"
        @click="blurred ? (revealed = true) : viewer.open(status, position)"
        @pointerenter="hovered = item.id"
        @pointerleave="hovered = null"
      >
        <img
          v-if="blurhashUrl(item.blurhash, mediaAspect(item)) && !loaded[item.id]"
          :src="blurhashUrl(item.blurhash, mediaAspect(item)) ?? undefined"
          alt=""
          aria-hidden="true"
          class="absolute inset-0 size-full object-cover"
          :style="cropStyle(item)"
        />
        <VideoStill
          v-if="needsFrame(item)"
          :src="item.url"
          :position="cropStyle(item)?.objectPosition"
          :class="blurred ? 'scale-110 blur-xl' : ''"
          @load="onLoad($event, item)"
        />
        <img
          v-else
          :src="isVideo(item) ? item.preview_url || item.url : item.url"
          :alt="item.description ?? ''"
          loading="lazy"
          decoding="async"
          :referrerpolicy="isKlipy(item) ? 'no-referrer' : undefined"
          class="absolute inset-0 size-full object-cover"
          :class="blurred ? 'scale-110 blur-xl' : ''"
          :style="cropStyle(item)"
          @load="onLoad($event, item)"
          @error="fallBack($event, isVideo(item) ? null : klipyFallback(item))"
        />
        <template v-if="blurred">
          <span class="absolute inset-0 flex flex-col items-center justify-center gap-1.5 bg-black/30 text-white">
            <AppIcon name="eye-off-outline" :size="22" />
            <span class="text-caption font-semibold">Sensitive</span>
            <span
              class="flex h-[26px] items-center rounded-full bg-white/90 px-3 text-caption font-semibold text-[#111113]"
            >
              Show
            </span>
          </span>
        </template>
        <template v-else-if="isKlipy(item)">
          <GifLoop
            v-if="isGif(item)"
            :src="item.url"
            :hovered="hovered === item.id"
            :chip="false"
            :fallback="klipyFallback(item)"
          />
          <span
            v-else-if="isVideo(item)"
            aria-hidden="true"
            class="absolute top-1/2 left-1/2 flex size-11 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-white"
          >
            <AppIcon name="play" :size="20" />
          </span>
          <KlipyMark />
        </template>
        <span
          v-else-if="isGif(item)"
          aria-hidden="true"
          class="absolute top-1/2 left-1/2 flex -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-1"
        >
          <span class="flex size-11 items-center justify-center rounded-full bg-black/55 text-white">
            <AppIcon name="play" :size="20" />
          </span>
          <span class="text-[10px] font-extrabold tracking-[0.08em] text-white [text-shadow:0_1px_3px_rgba(0,0,0,0.6)]">
            GIF
          </span>
        </span>
        <template v-else-if="isVideo(item)">
          <span
            aria-hidden="true"
            class="absolute top-1/2 left-1/2 flex size-11 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-white"
          >
            <AppIcon name="play" :size="20" />
          </span>
          <span
            v-if="duration(item)"
            aria-hidden="true"
            class="absolute bottom-2 left-2 flex h-[18px] items-center rounded-[5px] bg-black/60 px-1.5 text-[11px] font-semibold text-white"
          >
            {{ duration(item) }}
          </span>
        </template>
        <span
          v-else-if="item.description"
          aria-hidden="true"
          class="absolute bottom-2 left-2 flex h-[18px] items-center rounded-[5px] bg-black/60 px-1.5 text-[10px] font-bold tracking-[0.04em] text-white"
        >
          ALT
        </span>
      </button>
    </div>

    <button
      v-if="!atStart"
      type="button"
      aria-label="Previous photos"
      :class="arrow"
      class="left-2"
      @click="scrollBy(-1)"
    >
      <AppIcon name="chevron-back" :size="18" />
    </button>
    <button v-if="!atEnd" type="button" aria-label="Next photos" :class="arrow" class="right-2" @click="scrollBy(1)">
      <AppIcon name="chevron-forward" :size="18" />
    </button>
  </div>
</template>
