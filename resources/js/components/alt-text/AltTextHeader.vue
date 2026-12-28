<script setup lang="ts">
import { computed, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import { useAltTextLayout } from '@/composables/useAltText'
import { useLayout } from '@/composables/useLayout'
import { settingsRoute } from '@/lib/settingsNav'
import type { AltTextLayout } from '@/types/altText'
import type { IconName } from '@/utils/ionicons'

withDefaults(defineProps<{ switcher?: boolean }>(), { switcher: true })

const { t } = useI18n()
const { active } = useLayout()
const layout = useAltTextLayout()

const isDock = computed(() => active.value === 'dock')
const options = computed<{ key: AltTextLayout; label: string; icon: IconName }[]>(() => [
  { key: 'list', label: t('webui.alt_text.layout_list'), icon: 'list-outline' },
  { key: 'split', label: t('webui.alt_text.layout_split'), icon: 'view-split' },
  { key: 'focus', label: t('webui.alt_text.layout_focus'), icon: 'view-focus' },
])

function step(by: number) {
  const at = options.value.findIndex((option) => option.key === layout.value)
  layout.value = options.value[(at + by + options.value.length) % options.value.length].key
  void nextTick(() => document.querySelector<HTMLElement>('[data-alt-layout] [aria-checked="true"]')?.focus())
}

function onKeydown(event: KeyboardEvent) {
  const by = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 }[event.key]
  if (by) {
    event.preventDefault()
    step(by)
  }
}
</script>

<template>
  <header class="flex min-w-0 flex-col" :class="isDock ? 'mb-4' : 'mb-6'">
    <RouterLink
      :to="settingsRoute('Accessibility')"
      data-settings-back
      data-page-back
      class="-ml-1 inline-flex min-h-touch items-center gap-1 self-start text-small font-semibold text-mute hover:text-ink"
    >
      <AppIcon name="chevron-back" :size="16" />
      {{ t('webui.alt_text.accessibility') }}
    </RouterLink>
    <div class="flex items-center justify-between gap-3">
      <h1 v-if="!isDock" class="min-w-0 flex-1 truncate font-display text-title">{{ t('webui.alt_text.title') }}</h1>
      <div
        v-if="switcher"
        role="radiogroup"
        :aria-label="t('webui.alt_text.layout')"
        class="inline-flex shrink-0 items-center gap-0.5 rounded-full bg-tile p-[3px]"
        :class="isDock ? 'ml-auto' : ''"
        data-alt-layout
        @keydown="onKeydown"
      >
        <button
          v-for="option in options"
          :key="option.key"
          type="button"
          role="radio"
          :aria-checked="layout === option.key"
          :aria-label="option.label"
          :title="option.label"
          :tabindex="layout === option.key ? 0 : -1"
          :data-alt-layout-option="option.key"
          class="flex h-9 w-11 items-center justify-center rounded-full"
          :class="layout === option.key ? 'bg-bg shadow-[0_1px_2px_rgb(0_0_0/0.12)]' : 'text-mute hover:text-ink'"
          @click="layout = option.key"
        >
          <AppIcon :name="option.icon" :size="18" />
        </button>
      </div>
    </div>
  </header>
</template>
