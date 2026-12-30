<script setup lang="ts">
import SwitchTrack from '@/components/SwitchTrack.vue'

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
    class="inline-block shrink-0 rounded-full align-middle disabled:opacity-40"
    @click="emit('toggle')"
  >
    <SwitchTrack :on="checked" size="sm" />
  </button>
</template>
