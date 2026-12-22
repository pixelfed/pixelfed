<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import ModalShell from '@/components/ModalShell.vue'
import PhotoEditor from '@/components/PhotoEditor.vue'
import { workingPhoto, type WorkingPhoto } from '@/lib/imageDecode'
import type { PhotoEdits } from '@/lib/photoEdits'

export interface AvatarDraft {
  original: WorkingPhoto
  edited: WorkingPhoto | null
  edits: PhotoEdits | null
  zoom: number
  x: number
  y: number
  rotation: number
}

export interface AvatarResult {
  file: File
  url: string
  draft: AvatarDraft
}

const OUTPUT = 400
const MAX_ZOOM = 4
const EDIT_RULES = { maxBytes: 15 * 1024 * 1024, allowedTypes: ['image/jpeg', 'image/png'] }
const PREVIEWS = [
  { size: 88, label: 'webui.common.profile' },
  { size: 36, label: 'webui.common.posts' },
  { size: 24, label: 'webui.settings.avatar_editor.preview_comments' },
]

const props = defineProps<{
  draft: AvatarDraft
  name: string
  username: string
}>()

const emit = defineEmits<{
  close: []
  apply: [result: AvatarResult]
}>()

const { t } = useI18n()
const frame = ref<HTMLElement | null>(null)
const image = ref<HTMLImageElement | null>(null)
const frameSize = ref(320)
const edited = shallowRef<WorkingPhoto | null>(props.draft.edited)
const edits = shallowRef<PhotoEdits | null>(props.draft.edits)
const zoom = ref(props.draft.zoom)
const x = ref(props.draft.x)
const y = ref(props.draft.y)
const rotation = ref(props.draft.rotation)
const dragging = ref(false)
const editing = ref(false)
const working = ref(false)
const failure = ref('')
const pointers = new Map<number, { x: number; y: number }>()
const created = new Set<string>()
let observer: ResizeObserver | null = null
let pinch: { distance: number; mid: { x: number; y: number } } | null = null
let applied = false

const photo = computed(() => edited.value ?? props.draft.original)
const shortSide = computed(() => Math.min(photo.value.width, photo.value.height))
const turned = computed(() => rotation.value % 180 !== 0)
const zoomLabel = computed(() => `${Math.round(zoom.value * 100)}%`)

function limits() {
  const width = (turned.value ? photo.value.height : photo.value.width) / shortSide.value
  const height = (turned.value ? photo.value.width : photo.value.height) / shortSide.value
  return { x: Math.max(0, (width * zoom.value - 1) / 2), y: Math.max(0, (height * zoom.value - 1) / 2) }
}

function clamp() {
  zoom.value = Math.min(MAX_ZOOM, Math.max(1, zoom.value))
  const bound = limits()
  x.value = Math.min(bound.x, Math.max(-bound.x, x.value))
  y.value = Math.min(bound.y, Math.max(-bound.y, y.value))
}

function imageStyle(size: number) {
  const scale = (size / shortSide.value) * zoom.value
  return {
    width: `${photo.value.width * scale}px`,
    height: `${photo.value.height * scale}px`,
    transform: `translate(-50%, -50%) translate(${x.value * size}px, ${y.value * size}px) rotate(${rotation.value}deg)`,
  }
}

function setZoom(next: number, anchor?: { x: number; y: number }) {
  const before = zoom.value
  zoom.value = Math.min(MAX_ZOOM, Math.max(1, next))
  if (anchor && before) {
    const ratio = zoom.value / before
    x.value = anchor.x - (anchor.x - x.value) * ratio
    y.value = anchor.y - (anchor.y - y.value) * ratio
  }
  clamp()
}

function relative(event: { clientX: number; clientY: number }) {
  const rect = frame.value?.getBoundingClientRect()
  if (!rect || !rect.width) {
    return { x: 0, y: 0 }
  }
  return {
    x: (event.clientX - rect.left - rect.width / 2) / rect.width,
    y: (event.clientY - rect.top - rect.height / 2) / rect.height,
  }
}

function pinchState() {
  const [a, b] = [...pointers.values()]
  return {
    distance: Math.hypot(a.x - b.x, a.y - b.y),
    mid: relative({ clientX: (a.x + b.x) / 2, clientY: (a.y + b.y) / 2 }),
  }
}

function onPointerDown(event: PointerEvent) {
  ;(event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
  pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
  dragging.value = true
  pinch = pointers.size === 2 ? pinchState() : null
}

function onPointerMove(event: PointerEvent) {
  const last = pointers.get(event.pointerId)
  if (!last) {
    return
  }
  const size = frameSize.value || 1
  if (pointers.size === 1) {
    x.value += (event.clientX - last.x) / size
    y.value += (event.clientY - last.y) / size
    pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
    clamp()
    return
  }
  pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
  const next = pinchState()
  if (pinch && pinch.distance > 0) {
    x.value += next.mid.x - pinch.mid.x
    y.value += next.mid.y - pinch.mid.y
    setZoom(zoom.value * (next.distance / pinch.distance), next.mid)
  }
  pinch = next
}

function onPointerUp(event: PointerEvent) {
  pointers.delete(event.pointerId)
  pinch = pointers.size === 2 ? pinchState() : null
  dragging.value = pointers.size > 0
}

function onWheel(event: WheelEvent) {
  setZoom(zoom.value * Math.exp(-event.deltaY * 0.0015), relative(event))
}

function onKeydown(event: KeyboardEvent) {
  const step = event.shiftKey ? 0.08 : 0.02
  const moves: Record<string, [number, number]> = {
    ArrowLeft: [-step, 0],
    ArrowRight: [step, 0],
    ArrowUp: [0, -step],
    ArrowDown: [0, step],
  }
  if (moves[event.key]) {
    event.preventDefault()
    x.value += moves[event.key][0]
    y.value += moves[event.key][1]
    clamp()
  } else if (event.key === '+' || event.key === '=') {
    event.preventDefault()
    setZoom(zoom.value + 0.1)
  } else if (event.key === '-') {
    event.preventDefault()
    setZoom(zoom.value - 0.1)
  }
}

function onSlider(event: Event) {
  setZoom(Number((event.target as HTMLInputElement).value))
}

function rotate() {
  rotation.value = (rotation.value + 270) % 360
  const swap = x.value
  x.value = y.value
  y.value = -swap
  clamp()
}

function reset() {
  zoom.value = 1
  x.value = 0
  y.value = 0
  rotation.value = 0
}

function release(item: WorkingPhoto | null) {
  if (item && created.has(item.url)) {
    URL.revokeObjectURL(item.url)
    created.delete(item.url)
  }
}

async function onEdited(nextEdits: PhotoEdits | null, file: File | null) {
  editing.value = false
  failure.value = ''
  if (!file) {
    if (!nextEdits) {
      release(edited.value)
      edited.value = null
      edits.value = null
      clamp()
    }
    return
  }
  working.value = true
  try {
    const ready = await workingPhoto(file)
    created.add(ready.url)
    release(edited.value)
    edited.value = ready
    edits.value = nextEdits
    clamp()
  } catch (error) {
    failure.value = error instanceof Error ? error.message : t('webui.settings.avatar_editor.edit_failed')
  } finally {
    working.value = false
  }
}

async function render(): Promise<File> {
  const source = image.value
  if (!source) {
    throw new Error('missing')
  }
  await source.decode().catch(() => undefined)
  const png = photo.value.file.type === 'image/png'
  const canvas = document.createElement('canvas')
  canvas.width = OUTPUT
  canvas.height = OUTPUT
  const context = canvas.getContext('2d')
  if (!context) {
    throw new Error('canvas')
  }
  if (!png) {
    context.fillStyle = '#ffffff'
    context.fillRect(0, 0, OUTPUT, OUTPUT)
  }
  context.imageSmoothingEnabled = true
  context.imageSmoothingQuality = 'high'
  context.translate(OUTPUT / 2 + x.value * OUTPUT, OUTPUT / 2 + y.value * OUTPUT)
  context.rotate((rotation.value * Math.PI) / 180)
  const scale = (OUTPUT / shortSide.value) * zoom.value
  const width = photo.value.width * scale
  const height = photo.value.height * scale
  context.drawImage(source, -width / 2, -height / 2, width, height)
  const type = png ? 'image/png' : 'image/jpeg'
  const blob = await new Promise<Blob>((resolve, reject) =>
    canvas.toBlob((value) => (value ? resolve(value) : reject(new Error('blob'))), type, 0.92),
  )
  return new File([blob], png ? 'avatar.png' : 'avatar.jpg', { type, lastModified: Date.now() })
}

async function usePhoto() {
  if (working.value) {
    return
  }
  working.value = true
  failure.value = ''
  try {
    const file = await render()
    applied = true
    emit('apply', {
      file,
      url: URL.createObjectURL(file),
      draft: {
        original: props.draft.original,
        edited: edited.value,
        edits: edits.value,
        zoom: zoom.value,
        x: x.value,
        y: y.value,
        rotation: rotation.value,
      },
    })
  } catch {
    failure.value = t('webui.settings.avatar_editor.prepare_failed')
  } finally {
    working.value = false
  }
}

function measure() {
  if (frame.value?.clientWidth) {
    frameSize.value = frame.value.clientWidth
  }
}

onMounted(() => {
  measure()
  clamp()
  if (frame.value && typeof ResizeObserver !== 'undefined') {
    observer = new ResizeObserver(measure)
    observer.observe(frame.value)
  }
})

onBeforeUnmount(() => {
  observer?.disconnect()
  if (!applied) {
    created.forEach((url) => URL.revokeObjectURL(url))
  }
})

function noExif(): Promise<Uint8Array | null> {
  return Promise.resolve(null)
}

const tool =
  'inline-flex h-10 items-center gap-1.5 rounded-full px-3 text-[13px] font-semibold hover:bg-hover disabled:opacity-40'
</script>

<template>
  <ModalShell
    :label="t('webui.settings.avatar_editor.title')"
    padding="p-0 sm:p-6"
    panel="h-full w-full sm:h-auto sm:max-w-[680px]"
    @close="emit('close')"
  >
    <div class="flex h-full w-full flex-col overflow-hidden bg-surface sm:rounded-[22px]" data-avatar-editor>
      <header class="flex h-14 shrink-0 items-center justify-between gap-3 border-b border-line px-3 sm:h-16 sm:pl-6">
        <button type="button" class="min-h-touch px-2 text-[15px] font-semibold sm:hidden" @click="emit('close')">
          {{ t('webui.common.cancel') }}
        </button>
        <h2 class="text-[17px] font-semibold">{{ t('webui.settings.avatar_editor.title') }}</h2>
        <button
          type="button"
          class="min-h-touch px-2 text-[15px] font-semibold text-accent disabled:opacity-40 sm:hidden"
          :disabled="working"
          @click="usePhoto"
        >
          {{ t('webui.settings.avatar_editor.use') }}
        </button>
        <button
          type="button"
          :aria-label="t('webui.common.close')"
          class="hidden size-10 items-center justify-center rounded-full hover:bg-hover sm:flex"
          @click="emit('close')"
        >
          <AppIcon name="close" :size="22" />
        </button>
      </header>

      <div class="flex min-h-0 flex-1 flex-col overflow-y-auto sm:flex-row">
        <div class="relative aspect-square w-full shrink-0 overflow-hidden bg-black select-none sm:w-[400px]">
          <img
            ref="image"
            :src="photo.url"
            alt=""
            draggable="false"
            class="pointer-events-none absolute top-1/2 left-1/2 max-w-none"
            :style="imageStyle(frameSize)"
          />
          <div
            ref="frame"
            role="application"
            tabindex="0"
            :aria-label="t('webui.settings.avatar_editor.frame_label')"
            class="absolute inset-[10%] cursor-grab touch-none rounded-full shadow-[0_0_0_9999px_rgba(0,0,0,0.55)] outline-none focus-visible:ring-2 focus-visible:ring-white active:cursor-grabbing"
            data-avatar-frame
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerUp"
            @pointercancel="onPointerUp"
            @wheel.prevent="onWheel"
            @keydown="onKeydown"
          >
            <span class="pointer-events-none absolute inset-0 rounded-full ring-2 ring-white/90 ring-inset" />
            <span
              v-if="dragging"
              class="pointer-events-none absolute inset-0 rounded-full bg-[linear-gradient(90deg,transparent_calc(33.33%-0.5px),rgba(255,255,255,0.35)_calc(33.33%-0.5px),rgba(255,255,255,0.35)_calc(33.33%+0.5px),transparent_calc(33.33%+0.5px),transparent_calc(66.66%-0.5px),rgba(255,255,255,0.35)_calc(66.66%-0.5px),rgba(255,255,255,0.35)_calc(66.66%+0.5px),transparent_calc(66.66%+0.5px)),linear-gradient(180deg,transparent_calc(33.33%-0.5px),rgba(255,255,255,0.35)_calc(33.33%-0.5px),rgba(255,255,255,0.35)_calc(33.33%+0.5px),transparent_calc(33.33%+0.5px),transparent_calc(66.66%-0.5px),rgba(255,255,255,0.35)_calc(66.66%-0.5px),rgba(255,255,255,0.35)_calc(66.66%+0.5px),transparent_calc(66.66%+0.5px))]"
            />
          </div>
          <span
            v-if="!dragging"
            class="pointer-events-none absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full bg-black/60 px-3 py-1.5 text-[12px] font-semibold whitespace-nowrap text-white"
          >
            {{ t('webui.settings.avatar_editor.drag_hint') }}
          </span>
        </div>

        <div class="flex flex-1 flex-col gap-4 p-4 sm:p-5">
          <span class="text-caption font-semibold text-mute">{{ t('webui.common.preview') }}</span>
          <div class="flex flex-row flex-wrap items-center gap-4 sm:flex-col sm:items-start">
            <div v-for="item in PREVIEWS" :key="item.size" class="flex items-center gap-3" data-avatar-preview>
              <span
                class="relative shrink-0 overflow-hidden rounded-full bg-tile"
                :style="{ width: `${item.size}px`, height: `${item.size}px` }"
              >
                <img
                  :src="photo.url"
                  alt=""
                  draggable="false"
                  class="pointer-events-none absolute top-1/2 left-1/2 max-w-none"
                  :style="imageStyle(item.size)"
                />
              </span>
              <span class="hidden min-w-0 flex-col sm:flex">
                <span v-if="item.size > 60" class="truncate text-[14px] font-semibold">{{ name || username }}</span>
                <span v-else-if="item.size > 30" class="truncate text-[13px] font-semibold">{{ username }}</span>
                <span class="text-caption text-mute">{{ t(item.label) }}</span>
              </span>
            </div>
          </div>
          <p v-if="failure" role="alert" class="text-caption text-like">{{ failure }}</p>
        </div>
      </div>

      <div class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-t border-line px-4 py-3 sm:px-5">
        <label class="flex min-w-[200px] flex-1 items-center gap-3">
          <AppIcon name="remove-outline" :size="18" class="shrink-0 text-mute" />
          <input
            type="range"
            min="1"
            :max="MAX_ZOOM"
            step="0.01"
            :value="zoom"
            :aria-label="t('webui.settings.avatar_editor.zoom')"
            :aria-valuetext="zoomLabel"
            class="min-w-0 flex-1 accent-ink"
            data-avatar-zoom
            @input="onSlider"
          />
          <AppIcon name="add-outline" :size="18" class="shrink-0 text-mute" />
        </label>
        <div class="flex items-center gap-1">
          <button type="button" :class="tool" data-avatar-rotate @click="rotate">
            <AppIcon name="refresh-outline" :size="16" class="-scale-x-100" />
            {{ t('webui.settings.avatar_editor.rotate') }}
          </button>
          <button type="button" :class="tool" :disabled="working" data-avatar-edit @click="editing = true">
            <AppIcon name="options-outline" :size="16" />
            {{ t('webui.common.edit') }}
          </button>
          <button type="button" :class="[tool, 'text-mute']" @click="reset">{{ t('webui.common.reset') }}</button>
        </div>
      </div>

      <div class="hidden justify-end gap-2 px-5 pb-5 sm:flex">
        <button
          type="button"
          class="inline-flex h-touch items-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold"
          @click="emit('close')"
        >
          {{ t('webui.common.cancel') }}
        </button>
        <button
          type="button"
          class="inline-flex h-touch items-center rounded-full bg-ink px-[22px] text-[15px] font-semibold text-bg disabled:opacity-40"
          :disabled="working"
          data-avatar-use
          @click="usePhoto"
        >
          {{ working ? t('webui.settings.avatar_editor.preparing') : t('webui.settings.avatar_editor.use_photo') }}
        </button>
      </div>
    </div>

    <PhotoEditor
      v-if="editing"
      :file="draft.original.file"
      :url="draft.original.url"
      :edits="edits"
      :rules="EDIT_RULES"
      :exif="noExif"
      hide-focus
      @close="editing = false"
      @apply="onEdited"
    />
  </ModalShell>
</template>
