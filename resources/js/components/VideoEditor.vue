<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import { useModalStack } from '@/composables/useModalStack'
import {
  formatBytes,
  formatClock,
  needsEncode,
  outputFrame,
  planVideo,
  resolutionLabel,
  videoFrames,
  type VideoAspect,
  type VideoEdits,
  type VideoInfo,
  type VideoQuality,
  type VideoRotation,
} from '@/lib/videoTools'
import type { IconName } from '@/utils/ionicons'

type Tool = 'trim' | 'crop' | 'sound' | 'quality'

const FRAMES = 9
const MIN_LENGTH = 1

const props = defineProps<{
  file: File
  url: string
  info: VideoInfo
  edits: VideoEdits
  maxBytes: number
  allowedTypes: string[]
}>()

const emit = defineEmits<{
  close: []
  apply: [edits: VideoEdits]
}>()

const stack = useModalStack()
const root = ref<HTMLElement | null>(null)
const area = ref<HTMLElement | null>(null)
const strip = ref<HTMLElement | null>(null)
const video = ref<HTMLVideoElement | null>(null)
const tool = ref<Tool>('trim')
const draft = reactive<VideoEdits>({ ...props.edits })
const frames = ref<string[]>([])
const playing = ref(false)
const current = ref(draft.start)
const space = ref({ width: 0, height: 0 })
const dragging = ref<'start' | 'end' | null>(null)

let restore: HTMLElement | null = null
let observer: ResizeObserver | null = null

const TOOLS: { key: Tool; label: string; icon: IconName }[] = [
  { key: 'trim', label: 'Trim', icon: 'cut-outline' },
  { key: 'crop', label: 'Crop', icon: 'crop-outline' },
  { key: 'sound', label: 'Sound', icon: 'volume-high-outline' },
  { key: 'quality', label: 'Quality', icon: 'speedometer-outline' },
]

const ASPECTS: { key: VideoAspect; label: string; icon: IconName }[] = [
  { key: 'original', label: 'Original', icon: 'film-outline' },
  { key: 'square', label: 'Square', icon: 'square-outline' },
  { key: 'portrait', label: '4:5', icon: 'phone-portrait-outline' },
  { key: 'landscape', label: '16:9', icon: 'tablet-landscape-outline' },
]

const length = computed(() => draft.end - draft.start)
const turned = computed(() => draft.rotate === 90 || draft.rotate === 270)
const rotated = computed(() =>
  turned.value
    ? { width: props.info.height, height: props.info.width }
    : { width: props.info.width, height: props.info.height },
)
const box = computed(() => {
  const { width, height } = space.value
  if (width <= 0 || height <= 0) {
    return { width: 0, height: 0 }
  }
  const aspect = rotated.value.width / rotated.value.height
  const fitWidth = Math.min(width, height * aspect)
  return { width: fitWidth, height: fitWidth / aspect }
})
const videoStyle = computed(() => {
  const width = turned.value ? box.value.height : box.value.width
  const height = turned.value ? box.value.width : box.value.height
  return {
    width: `${width}px`,
    height: `${height}px`,
    left: `${(box.value.width - width) / 2}px`,
    top: `${(box.value.height - height) / 2}px`,
    transform: `rotate(${draft.rotate}deg)`,
  }
})
const cropStyle = computed(() => {
  const crop = outputFrame(props.info, draft, 'original').crop
  if (!crop) {
    return null
  }
  const scale = box.value.width / rotated.value.width
  return {
    left: `${crop.left * scale}px`,
    top: `${crop.top * scale}px`,
    width: `${crop.width * scale}px`,
    height: `${crop.height * scale}px`,
  }
})

const encode = computed(() => needsEncode(props.file, props.info, draft, props.maxBytes, props.allowedTypes))
const plans = computed(() =>
  (['smaller', 'balanced', 'original'] as VideoQuality[]).map((quality) =>
    planVideo(props.info, { ...draft, quality }, quality, props.maxBytes),
  ),
)
const estimate = computed(() => {
  if (!encode.value) {
    return { bytes: props.file.size, fits: props.file.size <= props.maxBytes, exact: true }
  }
  const plan = plans.value.find((entry) => entry.quality === draft.quality)
  return { bytes: plan?.bytes ?? 0, fits: !!plan?.fits, exact: false }
})
const meterWidth = computed(() => `${Math.min(100, (estimate.value.bytes / props.maxBytes) * 100)}%`)
const changed = computed(() =>
  (['start', 'end', 'aspect', 'rotate', 'mute', 'quality'] as const).some(
    (field) => draft[field] !== props.edits[field],
  ),
)

function qualityLabel(quality: VideoQuality, width: number, height: number): { title: string; sub: string } {
  const res = resolutionLabel(width, height)
  if (quality === 'smaller') {
    return { title: 'Smaller', sub: `${res}, quickest to upload` }
  }
  if (quality === 'balanced') {
    return { title: 'Balanced', sub: `${res}, recommended` }
  }
  return { title: 'Original', sub: `${res} as shot` }
}

function percent(time: number): string {
  return `${(time / Math.max(0.001, props.info.duration)) * 100}%`
}

function timeAt(clientX: number): number {
  const rect = strip.value?.getBoundingClientRect()
  if (!rect || rect.width === 0) {
    return 0
  }
  return Math.min(props.info.duration, Math.max(0, ((clientX - rect.left) / rect.width) * props.info.duration))
}

function seek(time: number) {
  const target = Math.min(draft.end, Math.max(draft.start, time))
  current.value = target
  if (video.value) {
    video.value.currentTime = target
  }
}

function startDrag(edge: 'start' | 'end', event: PointerEvent) {
  dragging.value = edge
  ;(event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
  video.value?.pause()
}

function onDrag(event: PointerEvent) {
  if (!dragging.value) {
    return
  }
  const time = timeAt(event.clientX)
  if (dragging.value === 'start') {
    draft.start = Math.min(time, draft.end - MIN_LENGTH)
    seek(draft.start)
  } else {
    draft.end = Math.max(time, draft.start + MIN_LENGTH)
    seek(draft.end - 0.05)
  }
}

function endDrag() {
  if (dragging.value === 'end') {
    seek(draft.start)
  }
  dragging.value = null
}

function nudge(edge: 'start' | 'end', event: KeyboardEvent) {
  const step = event.shiftKey ? 1 : 0.1
  const delta = event.key === 'ArrowLeft' ? -step : event.key === 'ArrowRight' ? step : 0
  if (!delta) {
    return
  }
  event.preventDefault()
  if (edge === 'start') {
    draft.start = Math.min(draft.end - MIN_LENGTH, Math.max(0, draft.start + delta))
    seek(draft.start)
  } else {
    draft.end = Math.max(draft.start + MIN_LENGTH, Math.min(props.info.duration, draft.end + delta))
    seek(draft.end - 0.05)
  }
}

function toggle() {
  const el = video.value
  if (!el) {
    return
  }
  if (el.paused) {
    if (el.currentTime < draft.start || el.currentTime >= draft.end - 0.05) {
      el.currentTime = draft.start
    }
    void el.play()
  } else {
    el.pause()
  }
}

function onTime() {
  const el = video.value
  if (!el) {
    return
  }
  current.value = el.currentTime
  if (el.currentTime >= draft.end) {
    el.currentTime = draft.start
    if (el.paused) {
      current.value = draft.start
    }
  }
}

function rotate() {
  draft.rotate = ((draft.rotate + 90) % 360) as VideoRotation
}

function done() {
  if (changed.value) {
    emit('apply', { ...draft })
  } else {
    emit('close')
  }
}

function onKeydown(event: KeyboardEvent) {
  if (!stack.isTop()) {
    return
  }
  if (event.key === 'Escape') {
    event.preventDefault()
    emit('close')
  } else if (event.key === ' ' && event.target === root.value) {
    event.preventDefault()
    toggle()
  }
}

watch(
  () => draft.mute,
  (mute) => {
    if (video.value) {
      video.value.muted = mute
    }
  },
)

onMounted(() => {
  restore = document.activeElement instanceof HTMLElement ? document.activeElement : null
  stack.push()
  window.addEventListener('keydown', onKeydown)
  root.value?.focus()
  if (area.value) {
    const rect = area.value.getBoundingClientRect()
    space.value = { width: rect.width, height: rect.height }
    observer = new ResizeObserver(([entry]) => {
      if (entry) {
        space.value = { width: entry.contentRect.width, height: entry.contentRect.height }
      }
    })
    observer.observe(area.value)
  }
  videoFrames(props.file, props.info, FRAMES, 112)
    .then((urls) => {
      frames.value = urls
    })
    .catch(() => {
      frames.value = []
    })
})

onBeforeUnmount(() => {
  observer?.disconnect()
  window.removeEventListener('keydown', onKeydown)
  frames.value.forEach((url) => url && URL.revokeObjectURL(url))
  stack.pop()
  restore?.focus()
})

const pill = 'inline-flex h-[38px] items-center gap-[7px] rounded-full px-3.5 text-[14px] font-semibold'
</script>

<template>
  <Teleport to="body">
    <div
      ref="root"
      role="dialog"
      aria-modal="true"
      aria-label="Edit video"
      tabindex="-1"
      data-vt-overlay
      class="fixed inset-0 z-[60] flex flex-col bg-[#0b0b0c] text-[#f5f5f7] outline-none"
    >
      <header class="flex h-[60px] shrink-0 items-center px-3 pt-[env(safe-area-inset-top)] sm:px-5">
        <span class="flex-1">
          <button
            type="button"
            class="min-h-touch px-2 text-[15px] font-semibold text-[#d2d2d7] hover:text-white"
            @click="emit('close')"
          >
            Cancel
          </button>
        </span>
        <h2 class="text-[16px] font-bold">Edit video</h2>
        <span class="flex flex-1 justify-end">
          <button
            type="button"
            class="inline-flex h-[38px] items-center rounded-full bg-[#f5f5f7] px-5 font-bold text-[#111113] disabled:opacity-40"
            :disabled="!estimate.fits"
            @click="done"
          >
            Done
          </button>
        </span>
      </header>

      <div class="relative flex min-h-0 flex-1 flex-col gap-3 px-4 sm:px-6">
        <div class="flex w-full justify-center sm:absolute sm:top-2 sm:right-6 sm:z-10 sm:w-[284px]">
          <div
            class="flex w-full max-w-[358px] flex-col gap-1.5 sm:rounded-xl sm:bg-black/65 sm:px-3 sm:py-2.5 sm:backdrop-blur"
            role="status"
          >
            <div class="flex justify-between text-[13px] font-semibold">
              <span>
                {{ estimate.exact ? '' : 'About ' }}{{ formatBytes(estimate.bytes) }} of {{ formatBytes(maxBytes) }}
              </span>
              <span class="inline-flex items-center gap-1" :class="estimate.fits ? 'text-[#30d158]' : 'text-like'">
                <AppIcon :name="estimate.fits ? 'checkmark-circle' : 'alert-circle-outline'" :size="15" />
                {{ estimate.fits ? 'Fits' : 'Too big' }}
              </span>
            </div>
            <div class="relative h-2 rounded-full bg-white/[.18]">
              <span
                class="absolute inset-y-0 left-0 rounded-full"
                :class="estimate.fits ? 'bg-[#30d158]' : 'bg-like'"
                :style="{ width: meterWidth }"
              />
            </div>
          </div>
        </div>

        <div ref="area" class="flex min-h-0 flex-1 items-center justify-center">
          <div
            class="relative overflow-hidden rounded-[10px] bg-black"
            :style="{ width: `${box.width}px`, height: `${box.height}px` }"
          >
            <video
              ref="video"
              :src="url"
              playsinline
              preload="auto"
              :muted="draft.mute"
              class="absolute max-w-none object-fill"
              :style="videoStyle"
              @timeupdate="onTime"
              @play="playing = true"
              @pause="playing = false"
              @loadedmetadata="seek(draft.start)"
              @click="toggle"
            />
            <span
              v-if="cropStyle"
              aria-hidden="true"
              class="pointer-events-none absolute shadow-[0_0_0_9999px_rgba(0,0,0,.55),inset_0_0_0_2px_#fff]"
              :style="cropStyle"
            >
              <span class="absolute inset-y-0 left-1/3 w-px bg-white/40" />
              <span class="absolute inset-y-0 left-2/3 w-px bg-white/40" />
              <span class="absolute inset-x-0 top-1/3 h-px bg-white/40" />
              <span class="absolute inset-x-0 top-2/3 h-px bg-white/40" />
            </span>
            <button
              v-if="!playing"
              type="button"
              aria-label="Play"
              class="absolute top-1/2 left-1/2 flex size-16 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-black/45 text-white"
              @click="toggle"
            >
              <AppIcon name="play" :size="30" class="ml-1" />
            </button>
            <button v-else type="button" aria-label="Pause" class="absolute inset-0 cursor-default" @click="toggle" />
            <span
              class="pointer-events-none absolute bottom-3.5 left-3.5 flex h-7 items-center rounded-full bg-black/55 px-2.5 text-[13px] font-semibold text-white tabular-nums"
            >
              {{ formatClock(current - draft.start) }} / {{ formatClock(length) }}
            </span>
          </div>
        </div>
      </div>

      <div class="flex shrink-0 flex-col items-center gap-3.5 px-4 pt-4 pb-[max(1.375rem,env(safe-area-inset-bottom))]">
        <div class="flex min-h-[88px] w-full max-w-[820px] flex-col justify-center gap-2.5">
          <template v-if="tool === 'trim'">
            <div
              ref="strip"
              class="relative h-[60px] touch-none select-none"
              @pointermove="onDrag"
              @pointerup="endDrag"
              @pointercancel="endDrag"
            >
              <div class="flex h-full overflow-hidden rounded-[10px] bg-white/10" @click="seek(timeAt($event.clientX))">
                <span v-for="index in FRAMES" :key="index" class="h-full min-w-0 flex-1 overflow-hidden">
                  <img
                    v-if="frames[index - 1]"
                    :src="frames[index - 1]"
                    alt=""
                    draggable="false"
                    class="size-full object-cover"
                  />
                </span>
              </div>
              <span
                aria-hidden="true"
                class="pointer-events-none absolute inset-y-0 left-0 rounded-l-[10px] bg-black/60"
                :style="{ width: percent(draft.start) }"
              />
              <span
                aria-hidden="true"
                class="pointer-events-none absolute inset-y-0 right-0 rounded-r-[10px] bg-black/60"
                :style="{ width: `calc(100% - ${percent(draft.end)})` }"
              />
              <span
                aria-hidden="true"
                class="pointer-events-none absolute -inset-y-[3px] border-y-[3px] border-[#f5f5f7]"
                :style="{ left: percent(draft.start), right: `calc(100% - ${percent(draft.end)})` }"
              />
              <button
                type="button"
                role="slider"
                aria-label="Trim start"
                :aria-valuemin="0"
                :aria-valuemax="Math.round(info.duration)"
                :aria-valuenow="Math.round(draft.start)"
                :aria-valuetext="formatClock(draft.start)"
                class="absolute -inset-y-[3px] flex w-3.5 -translate-x-full cursor-ew-resize items-center justify-center rounded-l-lg bg-[#f5f5f7]"
                :style="{ left: percent(draft.start) }"
                @pointerdown="startDrag('start', $event)"
                @keydown="nudge('start', $event)"
              >
                <span class="h-[18px] w-[3px] rounded-full bg-[#111113]" />
              </button>
              <button
                type="button"
                role="slider"
                aria-label="Trim end"
                :aria-valuemin="0"
                :aria-valuemax="Math.round(info.duration)"
                :aria-valuenow="Math.round(draft.end)"
                :aria-valuetext="formatClock(draft.end)"
                class="absolute -inset-y-[3px] flex w-3.5 cursor-ew-resize items-center justify-center rounded-r-lg bg-[#f5f5f7]"
                :style="{ left: percent(draft.end) }"
                @pointerdown="startDrag('end', $event)"
                @keydown="nudge('end', $event)"
              >
                <span class="h-[18px] w-[3px] rounded-full bg-[#111113]" />
              </button>
              <span
                aria-hidden="true"
                class="pointer-events-none absolute -inset-y-2 w-[3px] -translate-x-1/2 rounded-full bg-white shadow-[0_0_0_1px_rgba(0,0,0,.25)]"
                :style="{ left: percent(current) }"
              />
            </div>
            <div class="flex justify-between text-[13px] text-[#a1a1a6] tabular-nums">
              <span>{{ formatClock(draft.start) }}</span>
              <span class="font-semibold text-[#f5f5f7]">{{ formatClock(length) }} selected</span>
              <span>{{ formatClock(draft.end) }}</span>
            </div>
          </template>

          <div v-else-if="tool === 'crop'" class="flex flex-wrap items-center justify-center gap-2">
            <div role="radiogroup" aria-label="Frame" class="flex flex-wrap justify-center gap-2">
              <button
                v-for="option in ASPECTS"
                :key="option.key"
                type="button"
                role="radio"
                :aria-checked="draft.aspect === option.key"
                :class="[pill, draft.aspect === option.key ? 'bg-[#f5f5f7] text-[#111113]' : 'bg-white/[.12]']"
                @click="draft.aspect = option.key"
              >
                <AppIcon :name="option.icon" :size="17" />
                {{ option.label }}
              </button>
            </div>
            <button type="button" :class="[pill, 'bg-white/[.12]']" @click="rotate">
              <AppIcon name="refresh-outline" :size="17" />
              Rotate
            </button>
          </div>

          <div v-else-if="tool === 'sound'" class="flex justify-center">
            <button
              v-if="info.hasAudio"
              type="button"
              role="switch"
              :aria-checked="!draft.mute"
              class="flex min-h-14 w-full max-w-[420px] items-center justify-between gap-4 rounded-2xl bg-white/[.08] px-4"
              @click="draft.mute = !draft.mute"
            >
              <span class="flex items-center gap-2.5 text-[15px]">
                <AppIcon :name="draft.mute ? 'volume-mute-outline' : 'volume-high-outline'" :size="20" />
                Keep the sound
              </span>
              <span
                aria-hidden="true"
                class="relative block h-7 w-12 shrink-0 rounded-full transition-colors"
                :class="draft.mute ? 'bg-white/25' : 'bg-[#30d158]'"
              >
                <span
                  class="absolute top-[3px] left-[3px] size-[22px] rounded-full bg-white transition-transform"
                  :class="draft.mute ? '' : 'translate-x-5'"
                />
              </span>
            </button>
            <p v-else class="py-4 text-[15px] text-[#a1a1a6]">This video has no sound.</p>
          </div>

          <div v-else role="radiogroup" aria-label="Quality" class="grid gap-2 sm:grid-cols-3">
            <button
              v-for="plan in plans"
              :key="plan.quality"
              type="button"
              role="radio"
              :aria-checked="draft.quality === plan.quality"
              :disabled="!plan.fits"
              class="flex items-center gap-3 rounded-2xl px-3.5 py-3 text-left disabled:opacity-50"
              :class="draft.quality === plan.quality ? 'bg-white/[.16] ring-2 ring-[#f5f5f7]' : 'bg-white/[.08]'"
              @click="draft.quality = plan.quality"
            >
              <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="text-[15px] font-semibold">
                  {{ qualityLabel(plan.quality, plan.width, plan.height).title }}
                </span>
                <span class="text-[12px] text-[#a1a1a6]">
                  {{ qualityLabel(plan.quality, plan.width, plan.height).sub }}
                </span>
              </span>
              <span class="shrink-0 text-[13px] font-semibold" :class="plan.fits ? 'text-[#a1a1a6]' : 'text-like'">
                {{ plan.fits ? `about ${formatBytes(plan.bytes)}` : 'Over the limit' }}
              </span>
            </button>
          </div>
        </div>

        <div
          role="tablist"
          aria-label="Video tools"
          class="grid w-full max-w-[420px] grid-cols-4 sm:flex sm:w-auto sm:max-w-none sm:justify-center sm:gap-2"
        >
          <button
            v-for="option in TOOLS"
            :key="option.key"
            type="button"
            role="tab"
            :aria-selected="tool === option.key"
            class="flex flex-col items-center gap-1 py-1.5 text-[11px] font-semibold sm:h-[38px] sm:flex-row sm:gap-[7px] sm:rounded-full sm:px-3.5 sm:py-0 sm:text-[14px]"
            :class="
              tool === option.key
                ? 'text-[#f5f5f7] sm:bg-[#f5f5f7] sm:text-[#111113]'
                : 'text-[#a1a1a6] sm:bg-white/[.12] sm:text-[#f5f5f7]'
            "
            @click="tool = option.key"
          >
            <AppIcon :name="option.icon" :size="20" class="sm:size-[17px]" />
            {{ option.label }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
