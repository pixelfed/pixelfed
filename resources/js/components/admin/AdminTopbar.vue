<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import markUrl from '@/assets/pixelfed-mark.png'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import NavTip from '@/components/NavTip.vue'
import { useSession } from '@/composables/useSession'

defineProps<{
  compact: boolean
}>()

const emit = defineEmits<{
  search: []
  menu: []
  settings: []
}>()

const { t } = useI18n()
const { user } = useSession()
const isMac = /Mac|iPhone|iPad/.test(navigator.platform)
const shortcut = isMac ? '⌘K' : 'Ctrl K'
const profilePath = computed(() => (user.value ? `/@${user.value.username}` : '/'))
</script>

<template>
  <header class="flex h-[76px] shrink-0 items-center gap-3 border-b border-line px-4 sm:gap-5 sm:px-10">
    <template v-if="compact">
      <button
        type="button"
        :aria-label="t('webui.admin.admin_topbar.menu')"
        aria-haspopup="dialog"
        class="flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile"
        @click="emit('menu')"
      >
        <AppIcon name="menu-outline" :size="24" />
      </button>
      <img :src="markUrl" alt="" class="size-7 shrink-0 dark:invert" />
    </template>

    <button
      type="button"
      aria-haspopup="dialog"
      :aria-label="t('webui.admin.admin_topbar.search_label')"
      class="flex h-touch min-w-0 flex-1 items-center gap-2.5 rounded-full bg-tile px-4 text-left text-mute sm:max-w-[440px]"
      @click="emit('search')"
    >
      <AppIcon name="search-outline" :size="18" />
      <span class="min-w-0 flex-1 truncate text-[15px]">
        <span class="sm:hidden">{{ t('webui.common.search') }}</span>
        <span class="hidden sm:inline">{{ t('webui.admin.admin_topbar.search_placeholder') }}</span>
      </span>
      <kbd
        class="hidden shrink-0 rounded-md bg-surface px-1.5 py-0.5 font-sans text-caption font-semibold text-ink-soft sm:inline"
      >
        {{ shortcut }}
      </kbd>
    </button>

    <span class="hidden flex-1 sm:block" />

    <RouterLink to="/" class="hidden shrink-0 font-semibold md:inline">
      <div class="flex items-center gap-2">
        <AppIcon name="home-outline" :size="20" />
        {{ t('webui.common.home') }}
      </div>
    </RouterLink>
    <button
      type="button"
      :aria-label="t('webui.admin.admin_topbar.settings')"
      aria-haspopup="dialog"
      class="group/tip relative flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile sm:-mx-2"
      @click="emit('settings')"
    >
      <AppIcon name="settings-outline" :size="22" />
      <NavTip :label="t('webui.admin.admin_topbar.settings')" side="bottom" />
    </button>
    <RouterLink
      :to="profilePath"
      :aria-label="t('webui.admin.admin_topbar.profile_label', { username: user?.username ?? '' })"
      class="shrink-0"
    >
      <Avatar :src="user?.avatar" :name="user?.username" :size="36" />
    </RouterLink>
  </header>
</template>
