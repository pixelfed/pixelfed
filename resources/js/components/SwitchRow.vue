<script setup lang="ts">
import SwitchTrack from '@/components/SwitchTrack.vue'

withDefaults(
  defineProps<{
    label: string
    hint?: string
    disabled?: boolean
  }>(),
  {
    hint: '',
    disabled: false,
  },
)

const model = defineModel<boolean>({ required: true })
</script>

<template>
  <button
    type="button"
    role="switch"
    :aria-checked="model"
    :disabled="disabled"
    :data-setting="label"
    class="flex min-h-14 w-full items-center justify-between gap-4 py-2 text-left disabled:opacity-50"
    @click="model = !model"
  >
    <span class="flex min-w-0 flex-col gap-0.5">
      <span class="text-[15px]">{{ label }}</span>
      <span v-if="hint" class="text-caption text-mute">{{ hint }}</span>
    </span>
    <SwitchTrack :on="model" />
  </button>
</template>
