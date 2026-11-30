<script setup lang="ts">
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import SettingsSidebar from '@/components/Settings/SettingsSidebar.vue'
import { useLayout } from '@/composables/useLayout'
import type { SaveStatus } from '@/composables/useSettings'
import type { SettingsPageKey } from '@/types/settings'

withDefaults(
  defineProps<{
    page: SettingsPageKey
    title: string
    description?: string
    back?: { to: RouteLocationRaw; label: string } | null
    status?: SaveStatus
  }>(),
  {
    description: '',
    back: null,
    status: null,
  },
)

const { active } = useLayout()

const isDock = computed(() => active.value === 'dock')
</script>

<template>
  <div class="flex" :class="isDock ? 'flex-col gap-8' : 'flex-col items-start gap-x-16 md:flex-row'">
    <SettingsSidebar :page="page" :is-dock="isDock" />

    <section
      :aria-label="title"
      class="flex w-full min-w-0 flex-col gap-5 pb-8"
      :class="isDock ? 'mx-auto max-w-[520px]' : 'max-w-[520px] flex-1'"
    >
      <header v-if="!isDock" class="-mb-2 flex h-16 items-center gap-1">
        <RouterLink
          v-if="back"
          :to="back.to"
          :aria-label="`Back to ${back.label}`"
          class="-ml-2.5 flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile"
        >
          <AppIcon name="chevron-back" :size="24" />
        </RouterLink>
        <h2 class="min-w-0 flex-1 truncate font-display text-title">{{ title }}</h2>
        <span
          v-if="status"
          role="status"
          class="max-w-[60%] truncate text-small"
          :class="status.tone === 'like' ? 'text-like' : 'text-mute'"
        >
          {{ status.label }}
        </span>
      </header>

      <div v-else-if="back || status" class="-mb-2 flex min-h-touch items-center justify-between gap-3">
        <RouterLink v-if="back" :to="back.to" class="-ml-1.5 flex h-touch items-center gap-1 text-[15px] font-semibold">
          <AppIcon name="chevron-back" :size="20" />
          {{ back.label }}
        </RouterLink>
        <span
          v-if="status"
          role="status"
          class="ml-auto truncate text-small"
          :class="status.tone === 'like' ? 'text-like' : 'text-mute'"
        >
          {{ status.label }}
        </span>
      </div>

      <p v-if="description" class="text-pretty text-mute">{{ description }}</p>

      <slot />
    </section>
  </div>
</template>
