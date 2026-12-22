<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import AdminSidebar from '@/components/admin/AdminSidebar.vue'
import AppIcon from '@/components/AppIcon.vue'
import { useI18n } from 'vue-i18n'
import { useModalStack } from '@/composables/useModalStack'

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const stack = useModalStack()
const panel = ref<HTMLElement | null>(null)
let restore: HTMLElement | null = null

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && stack.isTop()) {
    emit('close')
  }
}

onMounted(() => {
  restore = document.activeElement instanceof HTMLElement ? document.activeElement : null
  stack.push()
  window.addEventListener('keydown', onKeydown)
  panel.value?.focus()
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  stack.pop()
  restore?.focus()
})
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex items-end bg-black/50 text-ink" @click.self="emit('close')">
      <div
        ref="panel"
        role="dialog"
        aria-modal="true"
        :aria-label="t('webui.admin.admin_nav_sheet.label')"
        tabindex="-1"
        class="relative max-h-[88dvh] w-full overflow-hidden rounded-t-tile bg-surface pb-[env(safe-area-inset-bottom)] shadow-dock outline-none"
      >
        <button
          type="button"
          :aria-label="t('webui.admin.admin_nav_sheet.close')"
          class="absolute top-4 right-4 z-10 flex size-9 items-center justify-center rounded-full bg-tile"
          @click="emit('close')"
        >
          <AppIcon name="close-outline" :size="22" />
        </button>
        <div class="max-h-[88dvh] overflow-y-auto">
          <AdminSidebar mode="sheet" @navigate="emit('close')" />
        </div>
      </div>
    </div>
  </Teleport>
</template>
