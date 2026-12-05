<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { CollectionSyncState } from '@/types/pixelfed'

const props = defineProps<{
  state: CollectionSyncState
  domain: string
  resolved: number
  total: number
}>()

const busy = computed(() => props.state === 'checking' || props.state === 'filling')
const label = computed(() => {
  switch (props.state) {
    case 'checking':
      return 'Checking for updates'
    case 'filling':
      return `Getting posts from ${props.domain} · ${props.resolved} of ${props.total}`
    case 'updated':
      return 'Updated just now'
    case 'unchanged':
      return 'Up to date'
    case 'failed':
      return `Couldn’t reach ${props.domain}`
    default:
      return ''
  }
})
</script>

<template>
  <Transition
    enter-active-class="transition-opacity duration-300 motion-reduce:transition-none"
    leave-active-class="transition-opacity duration-500 motion-reduce:transition-none"
    enter-from-class="opacity-0"
    leave-to-class="opacity-0"
  >
    <span
      v-if="state !== 'idle'"
      role="status"
      data-sync-chip
      :data-state="state"
      class="inline-flex h-6 max-w-full min-w-0 items-center gap-1.5 rounded-full bg-tile px-2.5 text-caption font-semibold"
      :class="state === 'updated' ? 'text-accent' : 'text-mute'"
    >
      <span
        v-if="busy"
        aria-hidden="true"
        class="size-3 shrink-0 rounded-full border-2 border-line border-t-mute motion-safe:animate-spin"
      />
      <AppIcon v-else :name="state === 'failed' ? 'cloud-offline-outline' : 'checkmark'" :size="13" />
      <span class="truncate">{{ label }}</span>
    </span>
  </Transition>
</template>
