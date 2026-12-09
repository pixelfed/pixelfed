<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useGifPlayback } from '@/composables/useGifPlayback'

const props = withDefaults(
  defineProps<{
    src: string
    hovered?: boolean
    fit?: 'cover' | 'contain'
    position?: string
    chip?: boolean
    chipClass?: string
    fallback?: string | null
  }>(),
  {
    hovered: false,
    fit: 'cover',
    position: undefined,
    chip: true,
    chipClass: 'top-2.5 right-2.5',
    fallback: null,
  },
)

const playback = useGifPlayback()

const root = ref<HTMLElement | null>(null)
const video = ref<HTMLVideoElement | null>(null)
const visible = ref(false)
const requested = ref(false)
const playing = ref(false)
const shown = ref(false)
const progress = ref(0)
const broken = ref(false)

let observer: IntersectionObserver | null = null
let frame = 0

const wanted = computed(() => (props.hovered && playback.hover.value) || (playback.autoplay.value && visible.value))
const loading = computed(() => wanted.value && !playing.value)

function tick() {
  const el = video.value
  if (el && el.duration > 0) {
    progress.value = el.currentTime / el.duration
  }
  frame = requestAnimationFrame(tick)
}

function onPlaying() {
  playing.value = true
  shown.value = true
  cancelAnimationFrame(frame)
  frame = requestAnimationFrame(tick)
}

function onStopped() {
  playing.value = false
  cancelAnimationFrame(frame)
}

function onError() {
  onStopped()
  requested.value = false
  shown.value = false
  broken.value = !!props.fallback
}

watch(
  () => props.src,
  () => {
    broken.value = false
  },
)

watch(wanted, async (now) => {
  if (now && !broken.value) {
    requested.value = true
    await nextTick()
  }
  const el = video.value
  if (!el) {
    return
  }
  if (now) {
    el.muted = true
    el.play().catch(() => onStopped())
  } else {
    el.pause()
  }
})

onMounted(() => {
  if (!root.value) {
    return
  }
  observer = new IntersectionObserver(
    ([entry]) => {
      visible.value = !!entry && entry.isIntersecting && entry.intersectionRatio >= 0.6
    },
    { threshold: [0, 0.6] },
  )
  observer.observe(root.value)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  cancelAnimationFrame(frame)
})
</script>

<template>
  <span ref="root" data-gif-loop aria-hidden="true" class="pointer-events-none absolute inset-0">
    <img
      v-if="broken && fallback"
      :src="fallback"
      alt=""
      data-gif-fallback
      referrerpolicy="no-referrer"
      class="absolute inset-0 size-full"
      :class="fit === 'cover' ? 'object-cover' : 'object-contain'"
      :style="position ? { objectPosition: position } : undefined"
    />
    <video
      v-else-if="requested"
      ref="video"
      :src="src"
      muted
      loop
      playsinline
      disablepictureinpicture
      preload="auto"
      tabindex="-1"
      class="absolute inset-0 size-full"
      :class="[fit === 'cover' ? 'object-cover' : 'object-contain', shown && wanted ? 'opacity-100' : 'opacity-0']"
      :style="position ? { objectPosition: position } : undefined"
      @playing="onPlaying"
      @pause="onStopped"
      @waiting="onStopped"
      @error="onError"
    />
    <span
      v-if="chip"
      data-gif-chip
      class="absolute flex h-[22px] items-center gap-1 rounded-md px-1.5 text-[11px] font-bold tracking-[0.04em]"
      :class="[chipClass, playing && wanted ? 'bg-white text-black' : 'bg-black/65 text-white']"
    >
      <span
        v-if="loading"
        class="size-[9px] rounded-full border-2 border-white/35 border-t-white motion-safe:animate-spin"
      />
      GIF
    </span>
    <span v-if="shown && wanted" class="absolute inset-x-0 bottom-0 h-[3px] bg-white/25">
      <span class="block h-full bg-white" :style="{ width: `${progress * 100}%` }" />
    </span>
  </span>
</template>
