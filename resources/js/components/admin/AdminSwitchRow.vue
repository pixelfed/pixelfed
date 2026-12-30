<script setup lang="ts">
import AdminSwitch from '@/components/admin/AdminSwitch.vue'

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
  <div class="flex items-center gap-3.5 border-t border-line py-3">
    <span class="flex min-w-0 flex-1 flex-col">
      <span class="font-semibold">{{ label }}</span>
      <span v-if="hint" class="text-small text-mute">{{ hint }}</span>
      <slot />
    </span>
    <AdminSwitch :checked="model" :label="label" :disabled="disabled" @toggle="model = !model" />
  </div>
</template>
