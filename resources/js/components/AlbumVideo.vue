<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { MediaAttachment } from '@/types/pixelfed'
import { posterUrl, videoSrc } from '@/utils/media'
import { durationLabel } from '@/utils/remoteVideo'

const props = defineProps<{
  media: MediaAttachment
  hero: string
  active: boolean
  held: boolean
}>()

const emit = defineEmits<{
  open: []
}>()

const video = ref<HTMLVideoElement | null>(null)
const started = ref(false)
const playing = ref(false)
const waiting = ref(false)
const muted = ref(false)
const broken = ref(false)
const time = ref(0)
const duration = ref(0)

const live = computed(() => props.active && !props.held)
const tabindex = computed(() => (props.active ? 0 : -1))
const progress = computed(() => (duration.value > 0 ? Math.min(100, (time.value / duration.value) * 100) : 0))
const left = computed(() => durationLabel(Math.ceil(duration.value - time.value)) ?? '0:00')
const position = computed(
  () => `${durationLabel(time.value) ?? '0:00'} of ${durationLabel(duration.value) ?? 'unknown length'}`,
)

watch(live, (value) => {
  if (!value) {
    video.value?.pause()
  }
})

function play() {
  started.value = true
  video.value?.play().catch((error: unknown) => {
    if (error instanceof DOMException && error.name === 'NotSupportedError') {
      broken.value = true
    }
  })
}

function toggle() {
  if (broken.value) {
    return
  }
  if (video.value?.paused) {
    play()
  } else {
    video.value?.pause()
  }
}

function seek(event: Event) {
  const value = Number((event.target as HTMLInputElement).value)
  time.value = value
  if (video.value) {
    video.value.currentTime = value
  }
}

function measure() {
  const length = video.value?.duration ?? 0
  duration.value = Number.isFinite(length) ? length : 0
}

function end() {
  started.value = false
  time.value = 0
}

const control = 'flex size-9 shrink-0 items-center justify-center rounded-full bg-black/60 text-white hover:bg-black/80'
</script>

<template>
  <video
    ref="video"
    :src="videoSrc(media)"
    :poster="posterUrl(media)"
    :data-hero="hero"
    :aria-label="media.description || 'Video'"
    :controls="broken"
    :muted="muted"
    playsinline
    preload="metadata"
    class="absolute inset-0 size-full object-contain"
    data-album-video
    @click="toggle"
    @loadedmetadata="measure"
    @durationchange="measure"
    @timeupdate="time = video?.currentTime ?? 0"
    @play="playing = true"
    @pause="playing = false"
    @waiting="waiting = true"
    @playing="waiting = false"
    @ended="end"
  />

  <button
    v-if="!started && !broken"
    type="button"
    aria-label="Play video"
    :tabindex="tabindex"
    class="absolute top-1/2 left-1/2 flex size-14 -translate-1/2 items-center justify-center rounded-full bg-black/55 text-white hover:bg-black/75"
    @click="play"
  >
    <AppIcon name="play" :size="26" class="translate-x-px" />
  </button>

  <span
    v-else-if="waiting && playing && !broken"
    aria-hidden="true"
    class="pointer-events-none absolute top-1/2 left-1/2 size-9 -translate-1/2 rounded-full border-[3px] border-white/30 border-t-white motion-safe:animate-spin"
  />

  <div
    v-if="!broken"
    class="absolute inset-x-3 bottom-3 flex items-center gap-2.5 text-white"
    :class="started ? '' : 'justify-end'"
  >
    <template v-if="started">
      <button
        type="button"
        :class="control"
        :aria-label="playing ? 'Pause' : 'Play'"
        :tabindex="tabindex"
        @click="toggle"
      >
        <AppIcon :name="playing ? 'pause' : 'play'" :size="18" />
      </button>
      <span class="relative flex h-9 min-w-0 flex-1 items-center rounded-full has-focus-visible:outline-2">
        <span class="h-1 w-full overflow-hidden rounded-full bg-white/40 shadow-[0_0_3px_rgb(0_0_0/0.4)]">
          <span class="block h-full bg-white" :style="{ width: `${progress}%` }" />
        </span>
        <input
          type="range"
          min="0"
          step="0.1"
          :max="duration"
          :value="time"
          aria-label="Seek"
          :aria-valuetext="position"
          :tabindex="tabindex"
          class="absolute inset-0 m-0 size-full cursor-pointer opacity-0"
          @input="seek"
        />
      </span>
    </template>
    <span
      v-if="duration > 0"
      class="flex h-6 shrink-0 items-center rounded-full bg-black/60 px-2.5 text-caption font-semibold tabular-nums"
    >
      {{ left }}
    </span>
    <template v-if="started">
      <button
        type="button"
        :class="control"
        :aria-label="muted ? 'Turn sound on' : 'Mute'"
        :tabindex="tabindex"
        @click="muted = !muted"
      >
        <AppIcon :name="muted ? 'volume-mute-outline' : 'volume-high-outline'" :size="18" />
      </button>
      <button
        type="button"
        :class="control"
        aria-label="View video full size"
        :tabindex="tabindex"
        @click="emit('open')"
      >
        <AppIcon name="expand-outline" :size="17" />
      </button>
    </template>
  </div>
</template>
