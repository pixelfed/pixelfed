<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterView, useRoute } from 'vue-router'
import AdminNavSheet from '@/components/admin/AdminNavSheet.vue'
import AdminSearch from '@/components/admin/AdminSearch.vue'
import AdminSettingsModal from '@/components/admin/AdminSettingsModal.vue'
import AdminSidebar from '@/components/admin/AdminSidebar.vue'
import AdminTopbar from '@/components/admin/AdminTopbar.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useAdminSidebar } from '@/composables/useAdminSidebar'
import { useAdminTabSync } from '@/composables/useAdminTabSync'
import { openModalCount } from '@/composables/useModalStack'
import { appConfig } from '@/lib/config'

const { t } = useI18n()
const route = useRoute()
const sidebar = useAdminSidebar()
const { session } = useAdminSession()
const searchOpen = ref(false)
const settingsOpen = ref(false)

useAdminTabSync()

function onFocusOut(event: FocusEvent) {
  const next = event.relatedTarget as Node | null
  if (!next || !(event.currentTarget as HTMLElement).contains(next)) {
    sidebar.release()
  }
}

function onKeydown(event: KeyboardEvent) {
  const mod = event.metaKey || event.ctrlKey
  if (mod && event.key.toLowerCase() === 'k') {
    event.preventDefault()
    searchOpen.value = !searchOpen.value
    return
  }
  if (openModalCount.value > 0) {
    return
  }
  if (mod && event.key === '\\') {
    event.preventDefault()
    sidebar.togglePin()
    return
  }
  if (event.key === 'Escape' && sidebar.floating.value) {
    sidebar.close()
    ;(document.activeElement as HTMLElement | null)?.blur()
  }
}

watch(
  () => route.fullPath,
  () => {
    sidebar.close()
    sidebar.sheetOpen.value = false
  },
)

watch(
  () => [route.meta.title, session.value] as const,
  ([title]) => {
    document.title = t('webui.layouts.admin_title', {
      title: typeof title === 'string' ? title : t('webui.common.admin'),
      domain: appConfig.domain,
    })
  },
  { immediate: true },
)

onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
  <div class="flex min-h-dvh bg-bg text-ink">
    <div
      v-if="!sidebar.compact.value"
      class="relative z-30 shrink-0 transition-[width] duration-200 motion-reduce:transition-none"
      :class="sidebar.pinned.value ? 'w-[264px]' : 'w-rail'"
    >
      <div
        data-vt-nav
        class="sticky top-0 h-dvh border-r border-line bg-bg transition-[width,box-shadow] duration-200 motion-reduce:transition-none"
        :class="[
          sidebar.open.value ? 'w-[264px]' : 'w-rail',
          sidebar.floating.value ? 'shadow-[24px_0_48px_rgb(0_0_0/0.08)] dark:shadow-[24px_0_48px_rgb(0_0_0/0.5)]' : '',
        ]"
        @mouseenter="sidebar.peek()"
        @mouseleave="sidebar.release()"
        @focusin="sidebar.peekNow()"
        @focusout="onFocusOut"
      >
        <AdminSidebar />
      </div>
    </div>

    <div class="flex min-w-0 flex-1 flex-col">
      <AdminTopbar
        :compact="sidebar.compact.value"
        @search="searchOpen = true"
        @menu="sidebar.sheetOpen.value = true"
        @settings="settingsOpen = true"
      />
      <main class="min-w-0 flex-1 px-4 pt-6 pb-16 sm:px-10 sm:pt-8">
        <RouterView />
      </main>
    </div>

    <AdminNavSheet v-if="sidebar.compact.value && sidebar.sheetOpen.value" @close="sidebar.sheetOpen.value = false" />
    <AdminSearch v-if="searchOpen" @close="searchOpen = false" />
    <AdminSettingsModal v-if="settingsOpen" @close="settingsOpen = false" />
  </div>
</template>
