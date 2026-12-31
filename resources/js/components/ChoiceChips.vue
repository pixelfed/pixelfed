<script setup lang="ts" generic="T extends string">
defineProps<{
  label: string
  options: { value: T; label: string }[]
}>()

const model = defineModel<T>({ required: true })
</script>

<template>
  <div role="group" :aria-label="label" :data-setting="label" class="flex gap-1.5">
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      :aria-pressed="model === option.value"
      class="inline-flex h-9 shrink-0 items-center rounded-full px-3.5 text-[14px] font-semibold"
      :class="model === option.value ? 'bg-primary text-on-primary' : 'bg-tile hover:bg-screen'"
      @click="model = option.value"
    >
      {{ option.label }}
    </button>
  </div>
</template>
