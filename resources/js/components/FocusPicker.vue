<script setup lang="ts">
import { computed, ref } from 'vue'
import type { FocusPoint } from '@/lib/focus'

const props = withDefaults(
  defineProps<{
    modelValue: FocusPoint | null
    label?: string
  }>(),
  {
    label: 'Focal point',
  },
)

const emit = defineEmits<{
  'update:modelValue': [point: FocusPoint]
  commit: [source: 'pointer' | 'key']
}>()

const layer = ref<HTMLElement | null>(null)
const handle = ref<HTMLButtonElement | null>(null)
const dragging = ref(false)

const point = computed(() => props.modelValue ?? { x: 0.5, y: 0.5 })
const description = computed(
  () =>
    `${props.label}, ${Math.round(point.value.x * 100)}% from the left, ${Math.round(point.value.y * 100)}% from the top. Use the arrow keys to move it.`,
)

function fromEvent(event: PointerEvent): FocusPoint | null {
  const rect = layer.value?.getBoundingClientRect()
  if (!rect || rect.width <= 0 || rect.height <= 0) {
    return null
  }
  return {
    x: Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width)),
    y: Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height)),
  }
}

function start(event: PointerEvent) {
  if (event.button !== 0) {
    return
  }
  event.preventDefault()
  const next = fromEvent(event)
  if (!next) {
    return
  }
  dragging.value = true
  layer.value?.setPointerCapture?.(event.pointerId)
  emit('update:modelValue', next)
  handle.value?.focus({ preventScroll: true })
}

function move(event: PointerEvent) {
  if (!dragging.value) {
    return
  }
  const next = fromEvent(event)
  if (next) {
    emit('update:modelValue', next)
  }
}

function end() {
  if (dragging.value) {
    dragging.value = false
    emit('commit', 'pointer')
  }
}

function nudge(event: KeyboardEvent) {
  const step = event.shiftKey ? 0.1 : 0.02
  const moves: Record<string, [number, number]> = {
    ArrowLeft: [-step, 0],
    ArrowRight: [step, 0],
    ArrowUp: [0, -step],
    ArrowDown: [0, step],
  }
  const delta = moves[event.key]
  if (!delta) {
    return
  }
  event.preventDefault()
  emit('update:modelValue', {
    x: Math.min(1, Math.max(0, point.value.x + delta[0])),
    y: Math.min(1, Math.max(0, point.value.y + delta[1])),
  })
}

function release(event: KeyboardEvent) {
  if (event.key.startsWith('Arrow')) {
    emit('commit', 'key')
  }
}
</script>

<template>
  <div
    ref="layer"
    data-focus-picker
    class="absolute inset-0 cursor-crosshair touch-none select-none"
    @pointerdown="start"
    @pointermove="move"
    @pointerup="end"
    @pointercancel="end"
  >
    <button
      ref="handle"
      type="button"
      data-focus-handle
      :aria-label="description"
      class="group absolute size-12 -translate-x-1/2 -translate-y-1/2 rounded-full outline-none"
      :class="dragging ? 'cursor-grabbing' : 'cursor-grab'"
      :style="{ left: `${point.x * 100}%`, top: `${point.y * 100}%` }"
      @keydown="nudge"
      @keyup="release"
    >
      <span
        aria-hidden="true"
        class="absolute inset-1 rounded-full bg-white/15 shadow-[0_0_0_2px_#fff,0_0_0_4px_rgba(0,0,0,.28),inset_0_0_0_1px_rgba(0,0,0,.22)] transition-transform group-focus-visible:shadow-[0_0_0_3px_#fff,0_0_0_6px_rgba(0,0,0,.4)]"
        :class="dragging ? 'scale-110' : ''"
      />
      <span
        aria-hidden="true"
        class="absolute top-1/2 left-1/2 size-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-white shadow-[0_0_0_1px_rgba(0,0,0,.3)]"
      />
    </button>
  </div>
</template>
