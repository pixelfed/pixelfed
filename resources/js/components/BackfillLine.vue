<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'

defineProps<{
  checking: boolean
  text: string
}>()
</script>

<template>
  <p role="status" class="flex min-w-0 items-center gap-2 text-caption text-mute">
    <span
      v-if="checking"
      aria-hidden="true"
      class="size-3 shrink-0 rounded-full border-2 border-line border-t-ink-soft motion-safe:animate-spin"
    />
    <AppIcon v-else name="checkmark" :size="13" class="shrink-0" />
    <span class="min-w-0 truncate">{{ text }}</span>
  </p>
</template>
