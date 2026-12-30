<script setup lang="ts">
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import { useLayout } from '@/composables/useLayout'
import { useSettingHighlight } from '@/composables/useSettingHighlight'
import type { SaveStatus } from '@/composables/useSettings'
import { settingsParent } from '@/lib/settingsNav'
import type { SettingsPageKey } from '@/types/settings'

const props = withDefaults(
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
const backLink = computed(() => props.back ?? settingsParent(props.page))

useSettingHighlight()
</script>

<template>
  <section
    :aria-label="title"
    data-settings-page
    class="mx-auto flex w-full max-w-[560px] min-w-0 flex-col gap-5 pb-8"
    :class="isDock ? '' : 'pt-2'"
  >
    <header v-if="!isDock" class="flex min-h-16 flex-col justify-end gap-0.5">
      <RouterLink
        v-if="backLink"
        :to="backLink.to"
        data-settings-back
        data-page-back
        class="-ml-1 inline-flex min-h-touch items-center gap-1 self-start text-small font-semibold text-mute hover:text-ink"
      >
        <AppIcon name="chevron-back" :size="16" />
        {{ backLink.label }}
      </RouterLink>
      <div class="flex items-center justify-between gap-3">
        <h1 class="min-w-0 flex-1 truncate font-display text-title">{{ title }}</h1>
        <span
          v-if="status"
          role="status"
          class="max-w-[60%] truncate text-small"
          :class="status.tone === 'like' ? 'text-like' : 'text-mute'"
        >
          {{ status.label }}
        </span>
      </div>
    </header>

    <div
      v-else-if="backLink || status"
      class="-mb-2 flex min-h-touch items-center justify-between gap-3"
      :data-page-back="status ? undefined : ''"
    >
      <RouterLink
        v-if="backLink"
        :to="backLink.to"
        data-settings-back
        data-page-back
        class="-ml-1.5 flex h-touch items-center gap-1 text-[15px] font-semibold"
      >
        <AppIcon name="chevron-back" :size="20" />
        {{ backLink.label }}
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
</template>
