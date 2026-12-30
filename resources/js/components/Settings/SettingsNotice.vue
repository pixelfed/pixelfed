<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import type { IconName } from '@/utils/ionicons'

withDefaults(
  defineProps<{
    icon?: IconName | null
    tone?: 'default' | 'danger'
  }>(),
  {
    icon: 'alert-circle-outline',
    tone: 'default',
  },
)
</script>

<template>
  <div class="flex items-start gap-3 rounded-2xl bg-tile p-4 text-small" :class="tone === 'danger' ? 'text-like' : ''">
    <AppIcon v-if="icon" :name="icon" :size="20" class="mt-px shrink-0" />
    <div class="flex min-w-0 flex-1 flex-col gap-2 text-pretty">
      <slot />
    </div>
  </div>
</template>
