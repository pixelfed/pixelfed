<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    label: string
    min: number
    max: number
    step?: number
    unit?: string
  }>(),
  {
    step: 1,
    unit: '',
  },
)

const value = defineModel<number>({ required: true })

const emit = defineEmits<{
  commit: []
}>()

const TICKS = 41

const span = computed(() => props.max - props.min)
const zero = computed(() => ((Math.min(props.max, Math.max(props.min, 0)) - props.min) / span.value) * 100)
const position = computed(() => ((value.value - props.min) / span.value) * 100)
const text = computed(() => {
  const rounded = Math.round(value.value * 10) / 10
  const shown = Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(1)
  return `${rounded > 0 && props.min < 0 ? '+' : ''}${shown}${props.unit}`
})

function onInput(event: Event) {
  value.value = Number((event.target as HTMLInputElement).value)
}

function reset() {
  value.value = Math.min(props.max, Math.max(props.min, 0))
  emit('commit')
}
</script>

<template>
  <div class="flex w-full max-w-[520px] flex-col items-center gap-1.5">
    <span class="flex items-baseline gap-2 text-[13px]">
      <span class="text-[#a1a1a6]">{{ label }}</span>
      <span class="font-bold text-[#f5f5f7] tabular-nums" aria-hidden="true">{{ text }}</span>
    </span>
    <div
      class="relative h-9 w-full rounded-md has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-[#f5f5f7]/70"
      @dblclick="reset"
    >
      <span
        v-for="index in TICKS"
        :key="index"
        aria-hidden="true"
        class="absolute bottom-1.5 w-px"
        :class="(index - 1) % 5 === 0 ? 'h-3.5 bg-white/55' : 'h-2 bg-white/25'"
        :style="{ left: `${((index - 1) / (TICKS - 1)) * 100}%` }"
      />
      <span
        aria-hidden="true"
        class="absolute bottom-1.5 h-[3px] rounded-full bg-[#f5f5f7]/80"
        :style="{ left: `${Math.min(zero, position)}%`, width: `${Math.abs(position - zero)}%` }"
      />
      <span
        aria-hidden="true"
        class="absolute bottom-0 h-7 w-[3px] -translate-x-1/2 rounded-full bg-[#f5f5f7] shadow-[0_0_0_1px_rgba(0,0,0,.35)]"
        :style="{ left: `${position}%` }"
      />
      <input
        type="range"
        :min="min"
        :max="max"
        :step="step"
        :value="value"
        :aria-label="label"
        :aria-valuetext="text"
        class="absolute inset-0 m-0 size-full cursor-ew-resize opacity-0"
        @input="onInput"
        @change="emit('commit')"
      />
    </div>
  </div>
</template>
