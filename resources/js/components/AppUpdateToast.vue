<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import { useAppUpdate } from '@/lib/appUpdate'

const update = useAppUpdate()
</script>

<template>
  <div
    class="pointer-events-none fixed inset-x-0 bottom-[calc(1.5rem+env(safe-area-inset-bottom))] z-[69] flex justify-center px-4 dock:bottom-[calc(7rem+env(safe-area-inset-bottom))]"
    role="status"
    aria-live="polite"
  >
    <Transition
      enter-active-class="motion-safe:transition motion-safe:duration-200"
      leave-active-class="motion-safe:transition motion-safe:duration-150"
      enter-from-class="translate-y-2 opacity-0"
      leave-to-class="translate-y-2 opacity-0"
    >
      <div
        v-if="update.visible.value"
        class="pointer-events-auto flex min-h-12 max-w-full items-center gap-2 rounded-full border border-line bg-surface pr-1.5 pl-[18px] text-ink shadow-dock"
        data-app-update
      >
        <span class="flex min-w-0 items-center gap-2 pr-1">
          <AppIcon name="sparkles-outline" :size="18" class="shrink-0 text-accent" />
          <span class="truncate">A new version is ready</span>
        </span>
        <button
          type="button"
          class="inline-flex h-9 shrink-0 items-center rounded-full bg-primary px-4 text-small font-semibold text-on-primary"
          data-app-update-refresh
          @click="update.refresh"
        >
          Refresh
        </button>
        <button
          type="button"
          aria-label="Not now"
          class="flex size-9 shrink-0 items-center justify-center rounded-full text-mute hover:bg-tile hover:text-ink"
          data-app-update-dismiss
          @click="update.dismiss"
        >
          <AppIcon name="close" :size="18" />
        </button>
      </div>
    </Transition>
  </div>
</template>
