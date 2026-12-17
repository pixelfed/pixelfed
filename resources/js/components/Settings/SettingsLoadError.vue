<script setup lang="ts">
import { secondaryButton } from '@/utils/form'

withDefaults(
  defineProps<{
    message?: string
  }>(),
  {
    message: 'These settings did not load.',
  },
)

const emit = defineEmits<{
  retry: []
}>()
</script>

<template>
  <div class="flex flex-col items-start gap-3 py-6">
    <p class="text-mute">{{ message }}</p>
    <button type="button" :class="secondaryButton" @click="emit('retry')">Try again</button>
  </div>
</template>
