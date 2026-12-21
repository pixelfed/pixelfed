<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import ArchiveList from '@/components/ArchiveList.vue'
import { useLayout } from '@/composables/useLayout'

const { t } = useI18n()
const { active } = useLayout()
</script>

<template>
  <div class="flex flex-col" :class="active === 'dock' ? 'gap-8' : ''">
    <header v-if="active === 'dock'" class="flex flex-col items-center gap-2 text-center">
      <h1 class="font-display text-display">{{ t('webui.archive.title') }}</h1>
      <p class="flex items-center gap-1.5 text-[15px] text-mute">
        <AppIcon name="lock-closed-outline" :size="16" />
        {{ t('webui.archive.only_you') }}
      </p>
    </header>

    <header v-else class="flex flex-col gap-1 pt-3.5 pb-4">
      <h1 class="font-display text-title">{{ t('webui.archive.title') }}</h1>
      <p class="flex items-center gap-1.5 text-caption text-mute">
        <AppIcon name="lock-closed-outline" :size="14" />
        {{ t('webui.archive.only_you') }}
      </p>
    </header>

    <ArchiveList />
  </div>
</template>
