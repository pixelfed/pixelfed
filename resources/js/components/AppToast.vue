<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import { useToast } from '@/composables/useToast'
import { useAppUpdate } from '@/lib/appUpdate'

const toast = useToast()
const update = useAppUpdate()

function act() {
  const action = toast.current.value?.action
  toast.dismiss()
  action?.run()
}
</script>

<template>
  <div
    class="pointer-events-none fixed inset-x-0 z-[70] flex justify-center px-4"
    :class="
      update.visible.value
        ? 'bottom-[calc(84px+env(safe-area-inset-bottom))] dock:bottom-[calc(172px+env(safe-area-inset-bottom))]'
        : 'bottom-[calc(1.5rem+env(safe-area-inset-bottom))] dock:bottom-[calc(7rem+env(safe-area-inset-bottom))]'
    "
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
        v-if="toast.current.value"
        :key="toast.current.value.id"
        class="pointer-events-auto flex min-h-12 max-w-full items-center gap-4 rounded-full border border-line bg-surface pr-2 pl-[18px] text-ink shadow-dock"
        @mouseenter="toast.hold"
        @mouseleave="toast.release"
        @focusin="toast.hold"
        @focusout="toast.release"
      >
        <span class="flex min-w-0 items-center gap-2">
          <AppIcon v-if="toast.current.value.icon" :name="toast.current.value.icon" :size="18" />
          <span class="truncate">{{ toast.current.value.message }}</span>
        </span>
        <button
          v-if="toast.current.value.action"
          type="button"
          class="min-h-touch shrink-0 px-2.5 text-small font-semibold text-accent"
          @click="act"
        >
          {{ toast.current.value.action.label }}
        </button>
        <span v-else class="w-2.5" />
      </div>
    </Transition>
  </div>
</template>
