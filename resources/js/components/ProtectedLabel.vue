<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
</script>

<template>
  <span
    class="inline-flex items-center gap-1 rounded-full bg-tile px-2 py-0.5 text-caption font-semibold text-ink normal-case"
    data-protected-label
  >
    <AppIcon name="lock-closed-outline" :size="12" />
    Protected comments
  </span>
</template>
