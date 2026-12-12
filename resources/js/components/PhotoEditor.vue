<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import FocusPicker from '@/components/FocusPicker.vue'
import FocusPreviews from '@/components/FocusPreviews.vue'
import PhotoRuler from '@/components/PhotoRuler.vue'
import { useModalStack } from '@/composables/useModalStack'
import { clampPoint, fromPoint, sameFocus, toPoint, type FocusPoint } from '@/lib/focus'
import { getErrorMessage } from '@/lib/http'
import {
  ADJUSTMENTS,
  ASPECTS,
  MAX_STRAIGHTEN,
  MIN_CROP,
  applyAffine,
  aspectRatio,
  clampCrop,
  clonePhotoEdits,
  cropPixels,
  defaultPhotoEdits,
  fitCrop,
  flipEdits,
  invertAffine,
  isPhotoEdited,
  orientedSize,
  outputSize,
  rotateLeft,
  sameEdits,
  sourceTransform,
  type AdjustKey,
  type PhotoAspect,
  type PhotoCrop,
  type PhotoEdits,
  type Size,
} from '@/lib/photoEdits'
import { PHOTO_FILTERS } from '@/lib/photoFilters'
import {
  createRenderer,
  exportPhoto,
  loadImage,
  scaledSource,
  type PhotoRenderer,
  type PhotoSource,
} from '@/lib/photoRender'
import type { MediaFocus } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

type Tool = 'crop' | 'filters' | 'adjust' | 'focus'
type Grip = 'move' | 'nw' | 'ne' | 'sw' | 'se'

const PREVIEW_MAX = 2048
const THUMB = 112
const CANVAS_PREVIEW_MAX = 900
const GROUP_MS = 1200
const FOCUS_PREVIEW_MAX = 320

interface Snapshot {
  edits: PhotoEdits
  focus: FocusPoint | null
}

const props = defineProps<{
  file: File
  url: string
  edits: PhotoEdits | null
  rules: { maxBytes: number; allowedTypes: string[] }
  exif: () => Promise<Uint8Array | null>
  focus?: MediaFocus | null
  hideFocus?: boolean
}>()

const emit = defineEmits<{
  close: []
  apply: [edits: PhotoEdits | null, file: File | null]
  focus: [focus: MediaFocus | null]
}>()

const TOOLS: { key: Tool; label: string; icon: IconName }[] = [
  { key: 'crop', label: 'Crop', icon: 'crop-outline' },
  { key: 'filters', label: 'Filters', icon: 'color-filter-outline' },
  { key: 'adjust', label: 'Adjust', icon: 'options-outline' },
  { key: 'focus', label: 'Focus', icon: 'locate-outline' },
]

const CORNERS: { key: Exclude<Grip, 'move'>; label: string; style: Record<string, string> }[] = [
  { key: 'nw', label: 'Top left corner', style: { left: '0', top: '0' } },
  { key: 'ne', label: 'Top right corner', style: { left: '100%', top: '0' } },
  { key: 'sw', label: 'Bottom left corner', style: { left: '0', top: '100%' } },
  { key: 'se', label: 'Bottom right corner', style: { left: '100%', top: '100%' } },
]

const stack = useModalStack()
const root = ref<HTMLElement | null>(null)
const area = ref<HTMLElement | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const strip = ref<HTMLElement | null>(null)
const discardButton = ref<HTMLButtonElement | null>(null)

const initial = clonePhotoEdits(props.edits ?? defaultPhotoEdits())
const draft = ref<PhotoEdits>(clonePhotoEdits(initial))
const focusSource = ref<FocusPoint | null>(null)
const history = ref<Snapshot[]>([])
let committed: Snapshot = { edits: clonePhotoEdits(initial), focus: null }
let lastGroup = ''
let lastAt = 0

const tool = ref<Tool>('filters')
const tools = computed(() => (props.hideFocus ? TOOLS.filter((option) => option.key !== 'focus') : TOOLS))
const active = ref<AdjustKey>('brightness')
const status = ref<'loading' | 'ready' | 'failed'>('loading')
const saving = ref(false)
const error = ref('')
const comparing = ref(false)
const confirming = ref(false)
const space = ref<Size>({ width: 0, height: 0 })
const sourceSize = ref<Size>({ width: 1, height: 1 })
const thumbs = ref<Record<string, string>>({})
const focusSnap = ref('')
const dragging = ref<Grip | null>(null)

const renderer = shallowRef<PhotoRenderer | null>(null)
let preview: PhotoSource | null = null
let thumbRenderer: PhotoRenderer | null = null
let thumbSource: PhotoSource | null = null
let thumbsFor = ''
let focusSnapTimer = 0
let frameRequest = 0
let observer: ResizeObserver | null = null
let restore: HTMLElement | null = null
let drag: { grip: Grip; x: number; y: number; crop: PhotoCrop } | null = null

const cropping = computed(() => tool.value === 'crop')
const frame = computed(() => orientedSize(sourceSize.value, draft.value.rotate))
const shown = computed(() => (cropping.value ? frame.value : cropPixels(draft.value, sourceSize.value)))
const box = computed(() => {
  const { width, height } = space.value
  if (width <= 0 || height <= 0) {
    return { width: 0, height: 0 }
  }
  const aspect = shown.value.width / shown.value.height
  const fitWidth = Math.min(width, height * aspect)
  return { width: Math.round(fitWidth), height: Math.round(fitWidth / aspect) }
})
const cropStyle = computed(() => {
  const crop = draft.value.crop
  return {
    left: `${crop.x * 100}%`,
    top: `${crop.y * 100}%`,
    width: `${crop.w * 100}%`,
    height: `${crop.h * 100}%`,
  }
})
const lockedRatio = computed(() => aspectRatio(draft.value.aspect, sourceSize.value, draft.value.rotate))
const activeAdjustment = computed(() => ADJUSTMENTS.find((item) => item.key === active.value) ?? ADJUSTMENTS[0])
const edited = computed(() => isPhotoEdited(draft.value))
const focusPoint = computed(() => {
  if (!focusSource.value) {
    return null
  }
  const inverse = invertAffine(sourceTransform(draft.value, sourceSize.value))
  return inverse ? clampPoint(applyAffine(inverse, focusSource.value)) : null
})
const focusValue = computed(() => fromPoint(focusPoint.value))
const editsChanged = computed(() => !sameEdits(draft.value, initial))
const focusChanged = computed(() => status.value === 'ready' && !sameFocus(focusValue.value, props.focus))
const changed = computed(() => editsChanged.value || focusChanged.value)

function sameSnapshot(a: Snapshot): boolean {
  const focus = focusSource.value
  return (
    sameEdits(draft.value, a.edits) &&
    (a.focus === focus || (!!a.focus && !!focus && a.focus.x === focus.x && a.focus.y === focus.y))
  )
}

function snapshot(): Snapshot {
  return { edits: clonePhotoEdits(draft.value), focus: focusSource.value ? { ...focusSource.value } : null }
}

function commit(group = '') {
  if (sameSnapshot(committed)) {
    return
  }
  const now = Date.now()
  if (!group || group !== lastGroup || now - lastAt > GROUP_MS || !history.value.length) {
    history.value.push(committed)
  }
  lastGroup = group
  lastAt = now
  committed = snapshot()
}

function undo() {
  const previous = history.value.pop()
  lastGroup = ''
  if (previous) {
    draft.value = clonePhotoEdits(previous.edits)
    focusSource.value = previous.focus ? { ...previous.focus } : null
    committed = { edits: clonePhotoEdits(previous.edits), focus: previous.focus ? { ...previous.focus } : null }
  }
}

function resetAll() {
  draft.value = defaultPhotoEdits()
  focusSource.value = null
  commit()
}

function setFocus(point: FocusPoint) {
  focusSource.value = applyAffine(sourceTransform(draft.value, sourceSize.value), clampPoint(point))
}

function centerFocus() {
  focusSource.value = null
  commit()
}

function schedule() {
  if (frameRequest) {
    return
  }
  frameRequest = requestAnimationFrame(() => {
    frameRequest = 0
    draw()
  })
}

function draw() {
  const current = renderer.value
  if (!current || box.value.width <= 0) {
    return
  }
  const density = current.kind === 'webgl' ? Math.min(window.devicePixelRatio || 1, 2) : 1
  const limit = current.kind === 'webgl' ? current.maxSize : CANVAS_PREVIEW_MAX
  const scale = Math.min(density, limit / Math.max(box.value.width, box.value.height))
  current.draw(draft.value, {
    width: Math.max(1, Math.round(box.value.width * scale)),
    height: Math.max(1, Math.round(box.value.height * scale)),
    full: cropping.value,
    plain: comparing.value,
  })
}

function geometryKey(edits: PhotoEdits): string {
  return JSON.stringify([edits.rotate, edits.flip, edits.straighten, edits.crop])
}

function renderThumbs() {
  if (!preview || status.value !== 'ready') {
    return
  }
  const key = geometryKey(draft.value)
  if (key === thumbsFor) {
    return
  }
  thumbsFor = key
  const current = thumbCanvas()
  if (!current) {
    return
  }
  const crop = cropPixels(draft.value, sourceSize.value)
  const side = Math.min(crop.width, crop.height)
  const w = side / frame.value.width
  const h = side / frame.value.height
  const base: PhotoEdits = {
    ...defaultPhotoEdits(),
    rotate: draft.value.rotate,
    flip: draft.value.flip,
    straighten: draft.value.straighten,
    crop: {
      x: draft.value.crop.x + (draft.value.crop.w - w) / 2,
      y: draft.value.crop.y + (draft.value.crop.h - h) / 2,
      w,
      h,
    },
  }
  const next: Record<string, string> = {}
  for (const filter of [null, ...PHOTO_FILTERS]) {
    current.draw({ ...base, filter: filter?.key ?? null }, { width: THUMB, height: THUMB })
    next[filter?.key ?? ''] = current.canvas.toDataURL('image/jpeg', 0.82)
  }
  thumbs.value = next
}

function thumbCanvas(): PhotoRenderer | null {
  if (!thumbRenderer && preview) {
    thumbSource = scaledSource(preview, THUMB * 3)
    thumbRenderer = createRenderer(document.createElement('canvas'), thumbSource, true)
  }
  return thumbRenderer
}

function renderFocusSnap() {
  focusSnapTimer = 0
  if (!preview || status.value !== 'ready' || tool.value !== 'focus') {
    return
  }
  const current = thumbCanvas()
  if (!current) {
    return
  }
  current.draw(draft.value, outputSize(draft.value, sourceSize.value, FOCUS_PREVIEW_MAX))
  focusSnap.value = current.canvas.toDataURL('image/jpeg', 0.85)
}

function scheduleFocusSnap() {
  if (focusSnapTimer) {
    clearTimeout(focusSnapTimer)
  }
  focusSnapTimer = window.setTimeout(renderFocusSnap, focusSnap.value ? 120 : 30)
}

function chooseTool(next: Tool) {
  tool.value = next
  comparing.value = false
  if (next === 'filters') {
    setTimeout(renderThumbs, 30)
  }
  if (next === 'focus') {
    scheduleFocusSnap()
  }
}

function chooseFilter(key: string | null) {
  if (draft.value.filter !== key) {
    draft.value.filter = key
    draft.value.strength = 100
    commit()
  }
}

function chooseAspect(key: PhotoAspect) {
  draft.value.aspect = key
  if (key !== 'free') {
    draft.value.crop = fitCrop(aspectRatio(key, sourceSize.value, draft.value.rotate), frame.value)
  }
  commit()
}

function rotate() {
  draft.value = rotateLeft(draft.value)
  commit()
}

function flip() {
  draft.value = flipEdits(draft.value)
  commit()
}

function resetAdjustment(key: AdjustKey) {
  if (draft.value.adjust[key] !== 0) {
    draft.value.adjust[key] = 0
    commit()
  }
}

function dialStyle(key: AdjustKey) {
  const value = draft.value.adjust[key]
  const degrees = Math.abs(value) * 3.6
  return {
    background: value
      ? `conic-gradient(${value > 0 ? '' : `from ${-degrees}deg, `}#f5f5f7 ${degrees}deg, rgba(255,255,255,.2) 0)`
      : 'rgba(255,255,255,.2)',
  }
}

function resize(grip: Exclude<Grip, 'move'>, start: PhotoCrop, dx: number, dy: number): PhotoCrop {
  const east = grip === 'ne' || grip === 'se'
  const south = grip === 'sw' || grip === 'se'
  const anchorX = east ? start.x : start.x + start.w
  const anchorY = south ? start.y : start.y + start.h
  const pointX = (east ? start.x + start.w : start.x) + dx
  const pointY = (south ? start.y + start.h : start.y) + dy
  const maxW = east ? 1 - anchorX : anchorX
  const maxH = south ? 1 - anchorY : anchorY
  let w = Math.max(0, east ? pointX - anchorX : anchorX - pointX)
  let h = Math.max(0, south ? pointY - anchorY : anchorY - pointY)
  const ratio = lockedRatio.value
  if (ratio) {
    const k = frame.value.width / (frame.value.height * ratio)
    if (h < w * k) {
      h = w * k
    } else {
      w = h / k
    }
    if (w > maxW) {
      w = maxW
      h = w * k
    }
    if (h > maxH) {
      h = maxH
      w = h / k
    }
    if (w < MIN_CROP || h < MIN_CROP) {
      const grow = Math.max(MIN_CROP / Math.max(w, 0.0001), MIN_CROP / Math.max(h, 0.0001))
      w = Math.min(maxW, w * grow)
      h = Math.min(maxH, h * grow)
    }
  } else {
    w = Math.min(maxW, Math.max(MIN_CROP, w))
    h = Math.min(maxH, Math.max(MIN_CROP, h))
  }
  return {
    x: east ? anchorX : anchorX - w,
    y: south ? anchorY : anchorY - h,
    w,
    h,
  }
}

function moveCrop(grip: Grip, start: PhotoCrop, dx: number, dy: number): PhotoCrop {
  if (grip === 'move') {
    return clampCrop({ ...start, x: start.x + dx, y: start.y + dy })
  }
  return resize(grip, start, dx, dy)
}

function startDrag(grip: Grip, event: PointerEvent) {
  if (event.button !== 0) {
    return
  }
  event.preventDefault()
  event.stopPropagation()
  ;(event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
  drag = { grip, x: event.clientX, y: event.clientY, crop: { ...draft.value.crop } }
  dragging.value = grip
}

function onDrag(event: PointerEvent) {
  if (!drag || box.value.width <= 0) {
    return
  }
  const dx = (event.clientX - drag.x) / box.value.width
  const dy = (event.clientY - drag.y) / box.value.height
  draft.value.crop = moveCrop(drag.grip, drag.crop, dx, dy)
}

function endDrag() {
  if (drag) {
    drag = null
    dragging.value = null
    commit()
  }
}

function nudge(grip: Grip, event: KeyboardEvent) {
  const step = event.shiftKey ? 0.05 : 0.01
  const dx = event.key === 'ArrowLeft' ? -step : event.key === 'ArrowRight' ? step : 0
  const dy = event.key === 'ArrowUp' ? -step : event.key === 'ArrowDown' ? step : 0
  if (!dx && !dy) {
    return
  }
  event.preventDefault()
  event.stopPropagation()
  draft.value.crop = moveCrop(grip, { ...draft.value.crop }, dx, dy)
  commit(`nudge:${grip}`)
}

function startCompare(event: PointerEvent | KeyboardEvent) {
  if (event instanceof KeyboardEvent && event.key !== ' ' && event.key !== 'Enter') {
    return
  }
  event.preventDefault()
  comparing.value = true
}

function stopCompare() {
  comparing.value = false
}

function cancel() {
  if (saving.value) {
    return
  }
  if (changed.value) {
    confirming.value = true
    void nextTick(() => discardButton.value?.focus())
  } else {
    emit('close')
  }
}

async function done() {
  if (saving.value || status.value !== 'ready') {
    return
  }
  if (focusChanged.value) {
    emit('focus', focusValue.value)
  }
  if (!edited.value) {
    if (props.edits) {
      emit('apply', null, null)
    } else {
      emit('close')
    }
    return
  }
  if (props.edits && !editsChanged.value) {
    emit('close')
    return
  }
  saving.value = true
  error.value = ''
  try {
    const exif = await props.exif()
    const file = await exportPhoto(props.file, props.url, draft.value, props.rules, exif)
    emit('apply', clonePhotoEdits(draft.value), file)
  } catch (failure) {
    error.value = getErrorMessage(failure, 'This photo could not be saved.')
  } finally {
    saving.value = false
  }
}

function onKeydown(event: KeyboardEvent) {
  if (!stack.isTop()) {
    return
  }
  if (event.key === 'Escape') {
    event.preventDefault()
    if (confirming.value) {
      confirming.value = false
    } else {
      cancel()
    }
  } else if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'z' && !event.shiftKey) {
    event.preventDefault()
    undo()
  }
}

async function load() {
  try {
    const image = await loadImage(props.url)
    preview = scaledSource(image, PREVIEW_MAX)
    sourceSize.value = { width: preview.width, height: preview.height }
    const start = toPoint(props.focus)
    focusSource.value = start ? applyAffine(sourceTransform(initial, sourceSize.value), start) : null
    committed = snapshot()
    await nextTick()
    if (!canvas.value) {
      return
    }
    renderer.value = createRenderer(canvas.value, preview)
    status.value = renderer.value ? 'ready' : 'failed'
    schedule()
    if (tool.value === 'filters') {
      setTimeout(renderThumbs, 60)
    }
  } catch {
    status.value = 'failed'
  }
}

watch([draft, cropping, comparing, box], schedule, { deep: true })

watch(
  draft,
  () => {
    if (tool.value === 'focus') {
      scheduleFocusSnap()
    }
  },
  { deep: true },
)

watch(
  () => draft.value.filter,
  async () => {
    await nextTick()
    strip.value
      ?.querySelector<HTMLElement>('[aria-checked="true"]')
      ?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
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
  void load()
})

onBeforeUnmount(() => {
  observer?.disconnect()
  if (frameRequest) {
    cancelAnimationFrame(frameRequest)
  }
  window.removeEventListener('keydown', onKeydown)
  if (focusSnapTimer) {
    clearTimeout(focusSnapTimer)
  }
  renderer.value?.dispose()
  thumbRenderer?.dispose()
  for (const source of [preview, thumbSource]) {
    if (source) {
      source.width = 0
      source.height = 0
    }
  }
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
      aria-label="Edit photo"
      tabindex="-1"
      data-vt-overlay
      data-photo-editor
      class="fixed inset-0 z-[60] flex flex-col bg-[#0b0b0c] text-[#f5f5f7] outline-none"
    >
      <header class="flex h-[60px] shrink-0 items-center px-3 pt-[env(safe-area-inset-top)] sm:px-5">
        <span class="flex-1">
          <button
            type="button"
            class="min-h-touch px-2 text-[15px] font-semibold text-[#d2d2d7] hover:text-white"
            @click="cancel"
          >
            Cancel
          </button>
        </span>
        <span class="flex items-center gap-1">
          <button
            type="button"
            aria-label="Undo"
            class="flex size-touch items-center justify-center rounded-full text-[#d2d2d7] hover:text-white disabled:opacity-35"
            :disabled="!history.length || saving"
            @click="undo"
          >
            <AppIcon name="arrow-undo-outline" :size="20" />
          </button>
          <button
            type="button"
            class="min-h-touch px-2 text-[14px] font-semibold text-[#d2d2d7] hover:text-white disabled:opacity-35"
            :disabled="(!edited && !focusSource) || saving"
            @click="resetAll"
          >
            Reset
          </button>
        </span>
        <span class="flex flex-1 justify-end">
          <button
            type="button"
            class="inline-flex h-[38px] items-center gap-2 rounded-full bg-[#f5f5f7] px-5 font-bold text-[#111113] disabled:opacity-40"
            :disabled="status !== 'ready' || saving"
            @click="done"
          >
            <span
              v-if="saving"
              aria-hidden="true"
              class="size-4 rounded-full border-2 border-[#111113]/25 border-t-[#111113] motion-safe:animate-spin"
            />
            {{ saving ? 'Saving' : 'Done' }}
          </button>
        </span>
      </header>

      <div ref="area" class="relative flex min-h-0 flex-1 items-center justify-center px-4 py-2 sm:px-8">
        <div
          class="relative select-none"
          :class="cropping ? 'overflow-visible' : 'overflow-hidden'"
          :style="{ width: `${box.width}px`, height: `${box.height}px` }"
        >
          <canvas
            ref="canvas"
            data-photo-canvas
            class="block size-full"
            :class="{ invisible: status !== 'ready' }"
            :aria-label="comparing ? 'The original photo' : 'Your edited photo'"
            role="img"
            @pointerdown="!cropping && startCompare($event)"
            @pointerup="stopCompare"
            @pointerleave="stopCompare"
            @pointercancel="stopCompare"
          />

          <div v-if="cropping && status === 'ready'" class="pointer-events-none absolute inset-0 overflow-hidden">
            <span class="absolute shadow-[0_0_0_9999px_rgba(11,11,12,.62)]" :style="cropStyle" />
          </div>
          <div
            v-if="cropping && status === 'ready'"
            class="absolute inset-0 touch-none"
            @pointermove="onDrag"
            @pointerup="endDrag"
            @pointercancel="endDrag"
          >
            <div
              data-crop-box
              tabindex="0"
              role="group"
              aria-label="Crop area, use the arrow keys to move it"
              class="absolute cursor-move shadow-[inset_0_0_0_1.5px_#fff] outline-none focus-visible:shadow-[inset_0_0_0_3px_#fff]"
              :style="cropStyle"
              @pointerdown="startDrag('move', $event)"
              @keydown="nudge('move', $event)"
            >
              <span class="pointer-events-none absolute inset-y-0 left-1/3 w-px bg-white/45" />
              <span class="pointer-events-none absolute inset-y-0 left-2/3 w-px bg-white/45" />
              <span class="pointer-events-none absolute inset-x-0 top-1/3 h-px bg-white/45" />
              <span class="pointer-events-none absolute inset-x-0 top-2/3 h-px bg-white/45" />
              <button
                v-for="corner in CORNERS"
                :key="corner.key"
                type="button"
                :aria-label="`${corner.label}, use the arrow keys to resize`"
                :data-crop-corner="corner.key"
                class="absolute flex size-11 -translate-x-1/2 -translate-y-1/2 items-center justify-center outline-none focus-visible:rounded-full focus-visible:bg-white/25"
                :class="corner.key === 'nw' || corner.key === 'se' ? 'cursor-nwse-resize' : 'cursor-nesw-resize'"
                :style="corner.style"
                @pointerdown="startDrag(corner.key, $event)"
                @keydown="nudge(corner.key, $event)"
              >
                <span
                  aria-hidden="true"
                  class="block size-[22px] border-white"
                  :class="{
                    'translate-x-[5px] translate-y-[5px] border-t-4 border-l-4': corner.key === 'nw',
                    '-translate-x-[5px] translate-y-[5px] border-t-4 border-r-4': corner.key === 'ne',
                    'translate-x-[5px] -translate-y-[5px] border-b-4 border-l-4': corner.key === 'sw',
                    '-translate-x-[5px] -translate-y-[5px] border-r-4 border-b-4': corner.key === 'se',
                  }"
                />
              </button>
            </div>
          </div>

          <FocusPicker
            v-if="tool === 'focus' && status === 'ready'"
            :model-value="focusPoint"
            @update:model-value="setFocus"
            @commit="commit($event === 'key' ? 'focus' : '')"
          />

          <span
            v-if="comparing"
            class="pointer-events-none absolute top-3 left-3 rounded-full bg-black/60 px-2.5 py-1 text-[12px] font-bold"
          >
            Original
          </span>
          <button
            v-if="!cropping && status === 'ready' && edited && tool !== 'focus'"
            type="button"
            aria-label="Hold to see the original"
            class="absolute right-3 bottom-3 flex size-10 items-center justify-center rounded-full bg-black/55 text-white"
            :aria-pressed="comparing"
            @pointerdown="startCompare"
            @pointerup="stopCompare"
            @pointerleave="stopCompare"
            @pointercancel="stopCompare"
            @keydown="startCompare"
            @keyup="stopCompare"
            @blur="stopCompare"
          >
            <AppIcon name="eye-outline" :size="18" />
          </button>
        </div>

        <div
          v-if="status === 'loading'"
          class="absolute inset-0 flex items-center justify-center"
          role="status"
          aria-label="Opening the photo"
        >
          <span class="size-[34px] rounded-full border-[3px] border-white/25 border-t-white motion-safe:animate-spin" />
        </div>
        <div
          v-else-if="status === 'failed'"
          class="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center"
          role="alert"
        >
          <AppIcon name="alert-circle-outline" :size="30" />
          <p class="max-w-[340px] text-[15px]">This browser can’t open this photo for editing.</p>
          <button
            type="button"
            class="inline-flex h-10 items-center rounded-full bg-[#f5f5f7] px-[18px] text-[14px] font-semibold text-[#111113]"
            @click="emit('close')"
          >
            Close
          </button>
        </div>
      </div>

      <div class="flex shrink-0 flex-col items-center gap-3.5 px-4 pt-3 pb-[max(1.25rem,env(safe-area-inset-bottom))]">
        <p v-if="error" role="alert" class="rounded-full bg-like/90 px-3.5 py-1.5 text-[13px] font-semibold text-white">
          {{ error }}
        </p>

        <div class="flex min-h-[132px] w-full max-w-[860px] flex-col items-center justify-end gap-3">
          <template v-if="tool === 'crop'">
            <div class="flex w-full items-center justify-center gap-3 sm:gap-5">
              <button
                type="button"
                class="flex flex-col items-center gap-1 text-[12px] font-semibold text-[#d2d2d7] hover:text-white sm:flex-row sm:gap-2 sm:text-[13px]"
                @click="rotate"
              >
                <AppIcon name="refresh-outline" :size="20" class="-scale-x-100" />
                Rotate
              </button>
              <PhotoRuler
                v-model="draft.straighten"
                label="Straighten"
                unit="°"
                :min="-MAX_STRAIGHTEN"
                :max="MAX_STRAIGHTEN"
                :step="0.5"
                @commit="commit('straighten')"
              />
              <button
                type="button"
                class="flex flex-col items-center gap-1 text-[12px] font-semibold text-[#d2d2d7] hover:text-white sm:flex-row sm:gap-2 sm:text-[13px]"
                @click="flip"
              >
                <AppIcon name="swap-horizontal-outline" :size="20" />
                Flip
              </button>
            </div>
            <div
              role="radiogroup"
              aria-label="Crop shape"
              class="-mx-4 flex max-w-[calc(100%+2rem)] gap-2 overflow-x-auto px-4 py-1 sm:flex-wrap sm:justify-center"
            >
              <button
                v-for="option in ASPECTS"
                :key="option.key"
                type="button"
                role="radio"
                :aria-checked="draft.aspect === option.key"
                :class="[
                  pill,
                  'h-8 shrink-0 px-3 text-[13px]',
                  draft.aspect === option.key ? 'bg-[#f5f5f7] text-[#111113]' : 'bg-white/[.12]',
                ]"
                @click="chooseAspect(option.key)"
              >
                {{ option.label }}
              </button>
            </div>
          </template>

          <template v-else-if="tool === 'filters'">
            <PhotoRuler
              v-if="draft.filter"
              v-model="draft.strength"
              label="Strength"
              :min="0"
              :max="100"
              @commit="commit('strength')"
            />
            <div
              ref="strip"
              role="radiogroup"
              aria-label="Filters"
              class="-mx-4 flex w-[calc(100%+2rem)] gap-2.5 overflow-x-auto [mask-image:linear-gradient(to_right,transparent,#000_16px,#000_calc(100%-16px),transparent)] px-4 pt-1 pb-1.5"
            >
              <button
                v-for="filter in [null, ...PHOTO_FILTERS]"
                :key="filter?.key ?? 'none'"
                type="button"
                role="radio"
                :aria-checked="draft.filter === (filter?.key ?? null)"
                :data-filter="filter?.key ?? 'none'"
                class="flex w-[68px] shrink-0 flex-col items-center gap-1.5"
                @click="chooseFilter(filter?.key ?? null)"
              >
                <span
                  class="block size-[64px] overflow-hidden rounded-lg bg-white/10"
                  :class="draft.filter === (filter?.key ?? null) ? 'shadow-[0_0_0_2px_#0b0b0c,0_0_0_4px_#f5f5f7]' : ''"
                >
                  <img
                    v-if="thumbs[filter?.key ?? '']"
                    :src="thumbs[filter?.key ?? '']"
                    alt=""
                    draggable="false"
                    class="size-full object-cover"
                  />
                </span>
                <span
                  class="max-w-full truncate text-[11px]"
                  :class="draft.filter === (filter?.key ?? null) ? 'font-bold text-[#f5f5f7]' : 'text-[#a1a1a6]'"
                >
                  {{ filter?.name ?? 'Original' }}
                </span>
              </button>
            </div>
          </template>

          <template v-else-if="tool === 'focus'">
            <div class="flex flex-wrap items-center justify-center gap-x-7 gap-y-3">
              <FocusPreviews :src="focusSnap" :point="focusPoint" tone="dark" />
              <span aria-hidden="true" class="hidden h-14 w-px bg-white/[.14] sm:block" />
              <button
                type="button"
                data-focus-center
                class="inline-flex h-9 items-center gap-2 rounded-full bg-white/[.12] px-3.5 text-[14px] font-semibold hover:bg-white/20 disabled:opacity-40"
                :disabled="!focusSource"
                @click="centerFocus"
              >
                <AppIcon name="refresh-outline" :size="16" />
                Center
              </button>
            </div>
            <p class="max-w-[440px] text-center text-[13px] text-[#8e8e93]">
              Drag the circle or tap the photo. Grids and crops keep this spot in view.
            </p>
          </template>

          <template v-else>
            <PhotoRuler
              v-model="draft.adjust[active]"
              :label="activeAdjustment.label"
              :min="activeAdjustment.min"
              :max="100"
              @commit="commit(`adjust:${active}`)"
            />
            <div
              role="radiogroup"
              aria-label="Adjustments"
              class="-mx-4 flex w-[calc(100%+2rem)] gap-1.5 overflow-x-auto px-4 py-1 sm:justify-center"
            >
              <button
                v-for="item in ADJUSTMENTS"
                :key="item.key"
                type="button"
                role="radio"
                :aria-checked="active === item.key"
                :aria-label="`${item.label}${draft.adjust[item.key] ? `, ${draft.adjust[item.key] > 0 ? '+' : ''}${draft.adjust[item.key]}` : ''}`"
                :data-adjust="item.key"
                class="flex w-[66px] shrink-0 flex-col items-center gap-1.5"
                @click="active = item.key"
                @dblclick="resetAdjustment(item.key)"
              >
                <span
                  class="flex size-[50px] items-center justify-center rounded-full p-[2px]"
                  :style="dialStyle(item.key)"
                  :class="active === item.key ? 'ring-2 ring-[#f5f5f7] ring-offset-2 ring-offset-[#0b0b0c]' : ''"
                >
                  <span
                    class="flex size-full items-center justify-center rounded-full bg-[#0b0b0c]"
                    :class="active === item.key || draft.adjust[item.key] ? 'text-[#f5f5f7]' : 'text-[#a1a1a6]'"
                  >
                    <AppIcon :name="item.icon" :size="21" />
                  </span>
                </span>
                <span class="text-[11px]" :class="active === item.key ? 'font-bold text-[#f5f5f7]' : 'text-[#a1a1a6]'">
                  {{ item.label }}
                </span>
              </button>
            </div>
          </template>
        </div>

        <div
          role="tablist"
          aria-label="Photo tools"
          class="grid w-full max-w-[440px]"
          :class="tools.length === 3 ? 'grid-cols-3' : 'grid-cols-4'"
        >
          <button
            v-for="option in tools"
            :key="option.key"
            type="button"
            role="tab"
            :aria-selected="tool === option.key"
            class="flex flex-col items-center gap-1 py-1 text-[12px] font-semibold"
            :class="tool === option.key ? 'text-[#f5f5f7]' : 'text-[#8e8e93] hover:text-[#d2d2d7]'"
            @click="chooseTool(option.key)"
          >
            <AppIcon :name="option.icon" :size="22" />
            {{ option.label }}
            <span
              aria-hidden="true"
              class="size-1 rounded-full"
              :class="tool === option.key ? 'bg-[#f5f5f7]' : 'bg-transparent'"
            />
          </button>
        </div>
      </div>

      <div
        v-if="confirming"
        class="absolute inset-0 z-10 flex items-end justify-center bg-black/55 p-4 sm:items-center"
        @click.self="confirming = false"
      >
        <div
          role="alertdialog"
          aria-modal="true"
          aria-labelledby="photo-discard-title"
          class="flex w-full max-w-[360px] flex-col gap-4 rounded-2xl bg-[#1c1c1e] p-5"
        >
          <div class="flex flex-col gap-1">
            <h2 id="photo-discard-title" class="text-[17px] font-bold">Discard your edits?</h2>
            <p class="text-[14px] text-[#a1a1a6]">The photo stays as it was before you opened the editor.</p>
          </div>
          <div class="flex justify-end gap-2">
            <button
              type="button"
              class="inline-flex h-10 items-center rounded-full bg-white/[.12] px-4 text-[14px] font-semibold"
              @click="confirming = false"
            >
              Keep editing
            </button>
            <button
              ref="discardButton"
              type="button"
              class="inline-flex h-10 items-center rounded-full bg-like px-4 text-[14px] font-semibold text-white"
              @click="emit('close')"
            >
              Discard
            </button>
          </div>
        </div>
      </div>
    </div>
  </Teleport>
</template>
