<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import { useGifPlayback } from '@/composables/useGifPlayback'
import type { MediaAttachment } from '@/types/pixelfed'
import { isKlipy, klipyFallback } from '@/utils/klipy'

const props = withDefaults(
  defineProps<{
    media: MediaAttachment
    fit?: 'cover' | 'contain'
    posterStyle?: Record<string, string>
    hero?: string
    openLabel?: string
    autoplay?: boolean
    active?: boolean
    held?: boolean
    focusable?: boolean
  }>(),
  {
    fit: 'contain',
    posterStyle: undefined,
    hero: undefined,
    openLabel: undefined,
    autoplay: undefined,
    active: true,
    held: false,
    focusable: true,
  },
)

const emit = defineEmits<{
  open: []
  loaded: []
}>()

const playback = useGifPlayback()

const root = ref<HTMLElement | null>(null)
const video = ref<HTMLVideoElement | null>(null)
const playButton = ref<HTMLButtonElement | null>(null)
const chipButton = ref<HTMLButtonElement | null>(null)
const inView = ref(false)
const mostly = ref(false)
const tapped = ref(false)
const hovering = ref(false)
const paused = ref(false)
const requested = ref(false)
const playing = ref(false)
const shown = ref(false)
const progress = ref(0)
const broken = ref(false)

let observer: IntersectionObserver | null = null
let frame = 0

const auto = computed(() => props.autoplay ?? playback.autoplay.value)
const autoWanted = computed(() => auto.value && !paused.value)
const wanted = computed(
  () =>
    props.active &&
    !props.held &&
    inView.value &&
    (tapped.value || hovering.value || (autoWanted.value && mostly.value)),
)
const showPlay = computed(() => !broken.value && !wanted.value && !autoWanted.value)
const loading = computed(() => wanted.value && !playing.value)
const objectClass = computed(() => (props.fit === 'cover' ? 'object-cover' : 'object-contain'))
const tabindex = computed(() => (props.focusable ? 0 : -1))
const klipy = computed(() => isKlipy(props.media))
const fallback = computed(() => klipyFallback(props.media))
const referrer = computed(() => (klipy.value ? 'no-referrer' : undefined))

function start() {
  paused.value = false
  tapped.value = true
}

function pause() {
  tapped.value = false
  hovering.value = false
  paused.value = true
}

function toggle() {
  if (wanted.value) {
    pause()
  } else {
    start()
  }
}

async function press(event: MouseEvent) {
  const focused = document.activeElement === event.currentTarget
  toggle()
  if (!focused) {
    return
  }
  await nextTick()
  const target = showPlay.value ? playButton.value : chipButton.value
  target?.focus()
}

function open() {
  pause()
  emit('open')
}

function onEnter(event: PointerEvent) {
  if (event.pointerType === 'mouse' && playback.hover.value && !auto.value) {
    hovering.value = true
  }
}

function onLeave() {
  hovering.value = false
}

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
  tapped.value = false
  hovering.value = false
  requested.value = false
  shown.value = false
  broken.value = !!fallback.value
}

watch(wanted, async (now) => {
  if (now) {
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

watch(
  () => props.media.id,
  () => {
    onStopped()
    tapped.value = false
    paused.value = false
    requested.value = false
    shown.value = false
    broken.value = false
    progress.value = 0
  },
)

onMounted(() => {
  if (!root.value) {
    return
  }
  observer = new IntersectionObserver(
    ([entry]) => {
      if (!entry) {
        return
      }
      inView.value = entry.isIntersecting
      mostly.value =
        entry.isIntersecting &&
        (entry.intersectionRatio >= 0.6 || entry.intersectionRect.height >= window.innerHeight * 0.6)
    },
    { threshold: [0, 0.3, 0.6, 0.9] },
  )
  observer.observe(root.value)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  cancelAnimationFrame(frame)
})

defineExpose({ pause })
</script>

<template>
  <div ref="root" data-gif class="absolute inset-0" @pointerenter="onEnter" @pointerleave="onLeave">
    <img
      :src="media.preview_url"
      :alt="media.description ?? ''"
      :data-hero="hero"
      loading="lazy"
      decoding="async"
      :referrerpolicy="referrer"
      class="absolute inset-0 size-full"
      :class="objectClass"
      :style="posterStyle"
      @load="emit('loaded')"
    />
    <img
      v-if="broken && fallback"
      :src="fallback"
      alt=""
      aria-hidden="true"
      data-gif-fallback
      referrerpolicy="no-referrer"
      class="pointer-events-none absolute inset-0 size-full"
      :class="objectClass"
      :style="posterStyle"
    />
    <video
      v-if="requested && !broken"
      ref="video"
      :src="media.url"
      muted
      loop
      playsinline
      disablepictureinpicture
      preload="auto"
      aria-hidden="true"
      tabindex="-1"
      class="pointer-events-none absolute inset-0 size-full"
      :class="[objectClass, shown ? 'opacity-100' : 'opacity-0']"
      :style="posterStyle"
      @playing="onPlaying"
      @pause="onStopped"
      @waiting="onStopped"
      @error="onError"
    />
    <button
      v-if="openLabel"
      type="button"
      class="absolute inset-0 cursor-zoom-in"
      :aria-label="openLabel"
      :tabindex="tabindex"
      @click="open"
    />
    <button v-else type="button" aria-hidden="true" tabindex="-1" class="absolute inset-0" @click="toggle" />
    <button
      v-if="showPlay"
      ref="playButton"
      type="button"
      data-gif-play
      aria-label="Play GIF"
      :tabindex="tabindex"
      class="absolute top-1/2 left-1/2 flex -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-1.5"
      @click.stop="press"
    >
      <span class="flex size-[62px] items-center justify-center rounded-full bg-black/55 text-white backdrop-blur-md">
        <AppIcon name="play" :size="26" />
      </span>
      <span class="text-[11px] font-extrabold tracking-[0.08em] text-white [text-shadow:0_1px_3px_rgba(0,0,0,0.6)]">
        GIF
      </span>
    </button>
    <div class="absolute bottom-2.5 left-2.5 flex gap-1.5">
      <KlipyMark v-if="klipy" :placed="false" class="self-center" />
      <slot name="chips" />
      <button
        v-if="!showPlay && !broken"
        ref="chipButton"
        type="button"
        data-gif-chip
        :aria-label="wanted ? 'Pause GIF' : 'Play GIF'"
        :data-loading="loading ? '' : undefined"
        :tabindex="tabindex"
        class="flex h-[22px] items-center gap-1 rounded-md bg-black/65 px-1.5 text-[11px] font-bold tracking-[0.04em] text-white hover:bg-black/80"
        @click.stop="press"
      >
        <span
          v-if="loading"
          aria-hidden="true"
          class="size-[9px] rounded-full border-2 border-white/35 border-t-white motion-safe:animate-spin"
        />
        GIF
      </button>
    </div>
    <span v-if="shown" aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-0 h-[3px] bg-white/25">
      <span class="block h-full bg-white" :style="{ width: `${progress * 100}%` }" />
    </span>
  </div>
</template>
