<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw } from 'vue-router'

defineProps<{
  label: string
  items: { key: string; label: string; to: RouteLocationRaw; active: boolean; badge?: number; dot?: boolean }[]
}>()

const { t } = useI18n()
</script>

<template>
  <nav
    :aria-label="label"
    class="flex [scrollbar-width:none] gap-1 self-start overflow-x-auto bg-tile p-1 rail:rounded-full dock:-mr-4 dock:max-w-[calc(100%+1rem)] dock:self-stretch dock:rounded-l-full"
  >
    <RouterLink
      v-for="item in items"
      :key="item.key"
      :to="item.to"
      :aria-current="item.active ? 'page' : undefined"
      class="flex h-10 shrink-0 items-center gap-1.5 rounded-full px-[18px] text-label text-mute hover:text-ink aria-[current=page]:bg-surface aria-[current=page]:text-ink aria-[current=page]:shadow-[0_1px_3px_rgb(0_0_0/0.08)] dark:aria-[current=page]:bg-screen"
    >
      {{ item.label }}
      <span
        v-if="item.badge"
        class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-like px-1.5 text-micro font-bold text-white"
      >
        {{ item.badge > 99 ? '99+' : item.badge }}
        <span class="sr-only">{{ t('webui.groups.group_pills.badge_new') }}</span>
      </span>
      <span v-else-if="item.dot" class="size-2 rounded-full bg-accent" data-pill-dot>
        <span class="sr-only">{{ t('webui.groups.group_pills.new_posts') }}</span>
      </span>
    </RouterLink>
  </nav>
</template>
