<script setup lang="ts">
const SIDES = {
  right: 'top-1/2 left-full ml-3 -translate-y-1/2',
  top: 'bottom-full left-1/2 mb-3 -translate-x-1/2',
  bottom: 'top-full left-1/2 mt-2 -translate-x-1/2',
}

withDefaults(
  defineProps<{
    label: string
    side?: 'right' | 'top' | 'bottom'
  }>(),
  {
    side: 'right',
  },
)
</script>

<template>
  <span
    aria-hidden="true"
    data-tip
    class="pointer-events-none absolute z-50 rounded-lg bg-ink px-2.5 py-1.5 text-small leading-none font-semibold whitespace-nowrap text-bg opacity-0 transition-opacity duration-100 group-hover/tip:opacity-100 group-hover/tip:delay-300 group-focus-visible/tip:opacity-100 group-focus-visible/tip:delay-0 group-aria-expanded/tip:hidden motion-reduce:transition-none"
    :class="SIDES[side]"
  >
    {{ label }}
  </span>
</template>
