<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import { useLayout } from '@/composables/useLayout'
import type { IconName } from '@/utils/ionicons'
import { useI18n } from 'vue-i18n'
const { t } = useI18n()

defineProps<{
  label: string
  items: {
    key: string
    label: string
    icon: IconName
    activeIcon: IconName
    to: RouteLocationRaw
    active: boolean
    dot?: boolean
  }[]
}>()

const { active: layout } = useLayout()
</script>

<template>
  <nav
    :aria-label="label"
    class="flex gap-1 bg-tile p-1 rail:self-start rail:rounded-full dock:gap-0.5 dock:rounded-[20px]"
    data-groups-tabs
  >
    <RouterLink
      v-for="item in items"
      :key="item.key"
      :to="item.to"
      :aria-current="item.active ? 'page' : undefined"
      class="flex shrink-0 items-center rounded-full text-mute hover:text-ink aria-[current=page]:bg-surface aria-[current=page]:text-ink aria-[current=page]:shadow-[0_1px_3px_rgb(0_0_0/0.08)] dark:aria-[current=page]:bg-screen rail:h-10 rail:gap-2 rail:px-[18px] rail:text-label dock:h-[58px] dock:min-w-0 dock:flex-1 dock:flex-col dock:justify-center dock:gap-[3px] dock:rounded-2xl dock:text-[13px] dock:font-semibold"
      :data-groups-tab="item.key"
    >
      <span class="relative flex">
        <AppIcon :name="item.active ? item.activeIcon : item.icon" :size="layout === 'dock' ? 22 : 18" />
        <span
          v-if="item.dot && layout === 'dock'"
          aria-hidden="true"
          class="absolute -top-0.5 -right-1 size-2 rounded-full bg-accent ring-2 ring-tile"
        />
      </span>
      <span class="max-w-full truncate">{{ item.label }}</span>
      <span v-if="item.dot && layout !== 'dock'" aria-hidden="true" class="size-2 rounded-full bg-accent" />
      <span v-if="item.dot" class="sr-only">{{ t('webui.groups.group_tabs.new_posts') }}</span>
    </RouterLink>
  </nav>
</template>
