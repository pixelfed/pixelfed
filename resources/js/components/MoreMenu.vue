<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AccountSwitcherList from '@/components/AccountSwitcherList.vue'
import AppIcon from '@/components/AppIcon.vue'
import EveryColorIcon from '@/components/every-color/EveryColorIcon.vue'
import { useAppearance } from '@/composables/useAppearance'
import { useLinkedAccounts } from '@/composables/useLinkedAccounts'
import { useLogout, useSession } from '@/composables/useSession'
import { useYearReviewConfig } from '@/composables/useYearReview'
import { usePwaInstall } from '@/lib/pwa'

withDefaults(
  defineProps<{
    placement?: 'right-end' | 'bottom-end' | 'bottom-center'
    accounts?: boolean
  }>(),
  {
    placement: 'right-end',
    accounts: true,
  },
)

const emit = defineEmits<{
  close: []
}>()

const root = ref<HTMLElement | null>(null)
const appearance = useAppearance()
const logout = useLogout()
const { user } = useSession()
const linked = useLinkedAccounts()
const install = usePwaInstall()
const { t } = useI18n()
const { openYear } = useYearReviewConfig()

const PLACEMENTS = {
  'right-end': 'bottom-0 left-full ml-2',
  'bottom-end': 'top-full right-0 mt-2',
  'bottom-center': 'top-full left-1/2 mt-2 -translate-x-1/2',
}

const item = 'flex h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-[15px] hover:bg-tile'

function onDocumentClick(event: MouseEvent) {
  const parent = root.value?.parentElement
  if (parent && !parent.contains(event.target as Node)) {
    emit('close')
  }
}

function openAppearance() {
  emit('close')
  appearance.open()
}

function installApp() {
  emit('close')
  install.install()
}

onMounted(() => document.addEventListener('click', onDocumentClick))
onBeforeUnmount(() => document.removeEventListener('click', onDocumentClick))
</script>

<template>
  <div
    ref="root"
    role="menu"
    aria-label="More"
    class="absolute z-30 flex w-[272px] flex-col rounded-2xl border border-line bg-surface p-1.5 text-ink shadow-dock"
    :class="PLACEMENTS[placement]"
    @keydown.esc="emit('close')"
  >
    <template v-if="$slots.top">
      <slot name="top" :item="item" :close="() => emit('close')" />
      <div class="mx-3 my-1.5 h-px bg-line" />
    </template>
    <template v-if="accounts && user">
      <AccountSwitcherList :item="item" />
      <div class="mx-3 my-1.5 h-px bg-line" />
    </template>
    <RouterLink
      v-if="user && openYear"
      :to="{ name: 'everyColor', params: { year: openYear } }"
      role="menuitem"
      :class="item"
      data-every-color-link
      @click="emit('close')"
    >
      <EveryColorIcon />
      {{ t('webui.every_color.title', { year: openYear }) }}
    </RouterLink>
    <RouterLink to="/settings" role="menuitem" :class="item" @click="emit('close')">
      <AppIcon name="settings-outline" :size="22" />
      Settings
    </RouterLink>
    <button type="button" role="menuitem" :class="item" @click="openAppearance">
      <AppIcon name="contrast-outline" :size="22" />
      Appearance
    </button>
    <RouterLink to="/bookmarks" role="menuitem" :class="item" @click="emit('close')">
      <AppIcon name="bookmark-outline" :size="22" />
      Bookmarks
    </RouterLink>
    <RouterLink to="/i/archive" role="menuitem" :class="item" @click="emit('close')">
      <AppIcon name="archive-outline" :size="22" />
      Archive
    </RouterLink>
    <button
      v-if="install.available.value"
      type="button"
      role="menuitem"
      :class="item"
      data-install-app
      @click="installApp"
    >
      <AppIcon name="download-outline" :size="22" />
      Install app
    </button>
    <RouterLink
      v-if="user?.is_admin || user?.is_staff"
      to="/i/admin/dashboard"
      role="menuitem"
      :class="item"
      @click="emit('close')"
    >
      <AppIcon name="shield-checkmark-outline" :size="22" />
      Admin
    </RouterLink>
    <div class="mx-3 my-1.5 h-px bg-line" />
    <template v-if="accounts && linked.others.value.length > 0 && linked.active.value">
      <button
        type="button"
        role="menuitem"
        :class="item"
        :disabled="linked.leaving.value"
        data-logout-current
        @click="linked.logoutCurrent()"
      >
        <AppIcon name="log-out-outline" :size="22" />
        <span class="min-w-0 truncate">Log out @{{ linked.active.value.username }}</span>
      </button>
      <button
        type="button"
        role="menuitem"
        :class="item"
        :disabled="logout.isPending.value"
        data-logout-all
        @click="logout.mutate()"
      >
        <AppIcon name="log-out-outline" :size="22" />
        Log out of all accounts
      </button>
    </template>
    <button
      v-else
      type="button"
      role="menuitem"
      :class="item"
      :disabled="logout.isPending.value"
      @click="logout.mutate()"
    >
      <AppIcon name="log-out-outline" :size="22" />
      Log out
    </button>
  </div>
</template>
