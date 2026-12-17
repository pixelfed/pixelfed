<script setup lang="ts">
import { computed } from 'vue'

/**
 * The visual part of a switch. Every size is in px so the knob stays centered
 * whatever the root font size is (Firefox's default font size, text-only zoom).
 * With forced colors (Windows contrast themes, Firefox's color override) it
 * draws with system colors so it doesn't vanish.
 */
const props = withDefaults(
  defineProps<{
    on: boolean
    size?: 'md' | 'sm'
    tone?: 'app' | 'media'
  }>(),
  {
    size: 'md',
    tone: 'app',
  },
)

const track = computed(() => [
  props.size === 'sm' ? 'h-[26px] w-[44px]' : 'h-[28px] w-[48px]',
  props.tone === 'media' ? (props.on ? 'bg-[#30d158]' : 'bg-white/25') : props.on ? 'bg-switch-on' : 'bg-switch-off',
  props.on
    ? 'forced-colors:bg-[color:Highlight]'
    : 'forced-colors:bg-[color:Canvas] forced-colors:shadow-[inset_0_0_0_1px_CanvasText]',
])

const knob = computed(() => [
  props.size === 'sm' ? 'size-[20px]' : 'size-[22px]',
  props.on ? (props.size === 'sm' ? 'translate-x-[18px]' : 'translate-x-[20px]') : '',
  props.tone === 'media' ? 'bg-white' : 'bg-switch-knob',
  props.on ? 'forced-colors:bg-[color:HighlightText]' : 'forced-colors:bg-[color:CanvasText]',
])
</script>

<template>
  <span
    aria-hidden="true"
    data-switch-track
    class="relative block shrink-0 rounded-full transition-colors motion-reduce:transition-none forced-colors:forced-color-adjust-none"
    :class="track"
  >
    <span
      class="absolute top-[3px] left-[3px] rounded-full transition-transform motion-reduce:transition-none"
      :class="knob"
    />
  </span>
</template>
