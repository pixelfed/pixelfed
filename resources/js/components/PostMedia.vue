<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import { hasAspect, measureMedia, mediaAspect } from '@/composables/useMediaAspect'
import { useMediaFit } from '@/composables/useMediaFit'
import { useMediaViewer } from '@/composables/useMediaViewer'
import type { MediaAttachment, Status } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { frameAspect, isVideo } from '@/utils/media'

const props = withDefaults(
  defineProps<{
    status: Status
    rounded?: string
    fill?: boolean
  }>(),
  {
    rounded: 'rounded-md',
    fill: false,
  },
)

const { fit } = useMediaFit()
const viewer = useMediaViewer()

const index = ref(0)
const revealed = ref(false)
const track = ref<HTMLElement | null>(null)
let frame = 0

const media = computed(() => props.status.media_attachments ?? [])
const count = computed(() => media.value.length)
const hidden = computed(() => !!props.status.sensitive && !revealed.value)
const mode = computed(() => (props.fill ? 'fill' : fit.value))
const aspect = computed(() => frameAspect(media.value.map(mediaAspect), fit.value))
const frameStyle = computed(() =>
  props.fill
    ? undefined
    : {
        aspectRatio: String(aspect.value),
        maxHeight: fit.value === 'shape' ? '80dvh' : undefined,
      },
)
const objectClass = computed(() => (mode.value === 'crop' ? 'object-cover' : 'object-contain'))

watch(
  [media, mode],
  ([items, current]) => {
    const needed = current === 'shape' ? items : items.slice(0, 1)
    needed.forEach((item) => measureMedia(item))
  },
  { immediate: true },
)

function placeholder(item: MediaAttachment): string | null {
  return blurhashUrl(item.blurhash, mediaAspect(item))
}

function needsFill(item: MediaAttachment): boolean {
  return mode.value === 'fit' && (!hasAspect(item) || Math.abs(mediaAspect(item) - aspect.value) > 0.01)
}

function viewLabel(position: number): string {
  return count.value > 1 ? `View photo ${position + 1} of ${count.value} full size` : 'View photo full size'
}

function onScroll() {
  cancelAnimationFrame(frame)
  frame = requestAnimationFrame(() => {
    const el = track.value
    if (!el || el.clientWidth === 0) {
      return
    }
    index.value = Math.min(count.value - 1, Math.max(0, Math.round(Math.abs(el.scrollLeft) / el.clientWidth)))
  })
}

function go(position: number) {
  const el = track.value
  const target = Math.min(count.value - 1, Math.max(0, position))
  if (!el) {
    index.value = target
    return
  }
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  const direction = getComputedStyle(el).direction === 'rtl' ? -1 : 1
  el.scrollTo({ left: direction * target * el.clientWidth, behavior: reduced ? 'auto' : 'smooth' })
  index.value = target
}

onBeforeUnmount(() => cancelAnimationFrame(frame))
</script>

<template>
  <div
    v-if="count > 0"
    class="relative w-full overflow-hidden"
    :class="[rounded, fill ? 'h-full bg-surface' : 'bg-tile']"
    :style="frameStyle"
  >
    <div
      v-if="!hidden"
      ref="track"
      class="absolute inset-0 flex snap-x snap-mandatory [scrollbar-width:none] overflow-x-auto overflow-y-hidden overscroll-x-contain [&::-webkit-scrollbar]:hidden"
      @scroll.passive="onScroll"
    >
      <div
        v-for="(item, position) in media"
        :key="item.id"
        class="relative h-full w-full shrink-0 snap-center snap-always overflow-hidden"
        :aria-hidden="position !== index"
      >
        <video
          v-if="isVideo(item)"
          :src="item.url"
          :poster="item.preview_url"
          controls
          playsinline
          preload="metadata"
          class="absolute inset-0 size-full object-contain"
        />
        <template v-else>
          <template v-if="needsFill(item)">
            <img
              v-if="placeholder(item)"
              :src="placeholder(item) ?? undefined"
              alt=""
              aria-hidden="true"
              class="absolute inset-0 size-full object-cover"
            />
            <img
              :src="item.url"
              alt=""
              aria-hidden="true"
              loading="lazy"
              decoding="async"
              class="absolute inset-0 size-full scale-125 object-cover blur-2xl saturate-[1.15]"
            />
          </template>
          <img
            v-if="placeholder(item)"
            :src="placeholder(item) ?? undefined"
            alt=""
            aria-hidden="true"
            class="absolute inset-0 size-full"
            :class="objectClass"
          />
          <img
            :src="item.url"
            :alt="item.description ?? ''"
            loading="lazy"
            decoding="async"
            class="absolute inset-0 size-full"
            :class="objectClass"
          />
          <button
            type="button"
            class="absolute inset-0 cursor-zoom-in"
            :aria-label="viewLabel(position)"
            :tabindex="position === index ? 0 : -1"
            @click="viewer.open(status, position)"
          />
        </template>
      </div>
    </div>

    <button
      v-else
      type="button"
      class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-mute"
      @click="revealed = true"
    >
      <AppIcon name="eye-off-outline" :size="28" />
      <span class="text-label text-ink">Sensitive content</span>
      <span class="text-small">{{ status.spoiler_text || 'Select to show' }}</span>
    </button>

    <template v-if="count > 1 && !hidden">
      <span
        class="pointer-events-none absolute top-2.5 right-2.5 rounded-full bg-black/60 px-2 py-0.5 text-caption font-semibold text-white"
      >
        {{ index + 1 }}/{{ count }}
      </span>
      <button
        v-if="index > 0"
        type="button"
        aria-label="Previous photo"
        class="absolute top-1/2 left-2 flex size-touch -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white"
        @click="go(index - 1)"
      >
        <AppIcon name="chevron-back" :size="20" />
      </button>
      <button
        v-if="index < count - 1"
        type="button"
        aria-label="Next photo"
        class="absolute top-1/2 right-2 flex size-touch -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white"
        @click="go(index + 1)"
      >
        <AppIcon name="chevron-forward" :size="20" />
      </button>
      <div
        aria-hidden="true"
        class="pointer-events-none absolute bottom-2.5 left-1/2 flex -translate-x-1/2 gap-[5px] rounded-full bg-black/25 px-1.5 py-1"
      >
        <span
          v-for="(item, position) in media"
          :key="item.id"
          class="size-1.5 rounded-full"
          :class="position === index ? 'bg-white' : 'bg-white/50'"
        />
      </div>
    </template>
  </div>
</template>
