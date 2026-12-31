<script setup lang="ts" generic="T extends string | number">
import AppIcon from '@/components/AppIcon.vue'

withDefaults(
  defineProps<{
    options: { value: T; label: string; hint?: string }[]
    name: string
    legend?: string
    disabled?: boolean
  }>(),
  {
    legend: '',
    disabled: false,
  },
)

const model = defineModel<T | null>({ required: true })
</script>

<template>
  <fieldset class="flex flex-col" :disabled="disabled">
    <legend v-if="legend" class="pb-2 text-small font-semibold text-mute">{{ legend }}</legend>
    <label
      v-for="option in options"
      :key="String(option.value)"
      class="-mx-3 flex min-h-14 cursor-pointer items-center gap-3 rounded-xl px-3 py-2 hover:bg-tile has-[:disabled]:cursor-default has-[:disabled]:opacity-50 has-[:focus-visible]:bg-tile"
    >
      <input v-model="model" type="radio" :name="name" :value="option.value" class="peer sr-only" />
      <span class="flex min-w-0 flex-1 flex-col gap-0.5">
        <span class="text-[15px]">{{ option.label }}</span>
        <span v-if="option.hint" class="text-caption text-pretty text-mute">{{ option.hint }}</span>
      </span>
      <span
        aria-hidden="true"
        class="flex size-[22px] shrink-0 items-center justify-center rounded-full border-[1.5px] border-edge peer-checked:border-primary peer-checked:bg-primary peer-checked:text-on-primary"
      >
        <AppIcon v-if="model === option.value" name="checkmark" :size="14" />
      </span>
    </label>
  </fieldset>
</template>
