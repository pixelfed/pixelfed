<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import { selectClass } from '@/utils/form'

withDefaults(
  defineProps<{
    id: string
    options: { value: string; label: string }[]
    disabled?: boolean
    placeholder?: string
  }>(),
  {
    disabled: false,
    placeholder: '',
  },
)

const model = defineModel<string>({ required: true })
</script>

<template>
  <div class="relative">
    <select :id="id" v-model="model" :disabled="disabled" :class="selectClass">
      <option v-if="placeholder" value="" disabled>{{ placeholder }}</option>
      <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
    </select>
    <AppIcon
      name="chevron-down"
      :size="18"
      class="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-mute"
    />
  </div>
</template>
