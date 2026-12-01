<script setup lang="ts">
withDefaults(
  defineProps<{
    checked: boolean
    label: string
    disabled?: boolean
  }>(),
  {
    disabled: false,
  },
)

const emit = defineEmits<{
  toggle: []
}>()
</script>

<template>
  <button
    type="button"
    role="switch"
    :aria-checked="checked"
    :aria-label="label"
    :disabled="disabled"
    class="relative inline-block h-[26px] w-11 shrink-0 rounded-full align-middle transition-colors disabled:opacity-40 motion-reduce:transition-none"
    :class="checked ? 'bg-ink' : 'bg-faint'"
    @click="emit('toggle')"
  >
    <span
      class="absolute top-[3px] size-5 rounded-full bg-bg transition-[left] motion-reduce:transition-none"
      :class="checked ? 'left-[21px]' : 'left-[3px]'"
    />
  </button>
</template>
