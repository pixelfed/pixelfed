<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { GroupFeedLayout } from '@/types/groups'

defineProps<{
  modelValue: GroupFeedLayout
  options: GroupFeedLayout[]
}>()

const { t } = useI18n()
const emit = defineEmits<{
  'update:modelValue': [layout: GroupFeedLayout]
}>()

const LABELS: Record<GroupFeedLayout, string> = {
  column: 'webui.groups.group_feed_layout_picker.column',
  sidebar: 'webui.groups.group_feed_layout_picker.sidebar',
  compact: 'webui.groups.group_feed_layout_picker.compact',
  cards: 'webui.groups.group_feed_layout_picker.cards',
}
</script>

<template>
  <div
    role="radiogroup"
    :aria-label="t('webui.groups.group_feed_layout_picker.label')"
    class="flex shrink-0 gap-0.5 rounded-full bg-tile p-1"
    data-feed-layout-picker
  >
    <button
      v-for="option in options"
      :key="option"
      type="button"
      role="radio"
      :aria-checked="modelValue === option"
      :aria-label="t(LABELS[option])"
      class="group/layout relative flex h-10 w-11 items-center justify-center rounded-full"
      :class="
        modelValue === option
          ? 'bg-surface text-ink shadow-[0_1px_3px_rgb(0_0_0/0.08)] dark:bg-screen'
          : 'text-mute hover:bg-hover hover:text-ink'
      "
      :data-feed-layout="option"
      @click="emit('update:modelValue', option)"
    >
      <svg
        viewBox="0 0 20 20"
        width="18"
        height="18"
        fill="none"
        stroke="currentColor"
        stroke-width="1.6"
        stroke-linecap="round"
        aria-hidden="true"
      >
        <rect v-if="option === 'column'" x="5.5" y="2.75" width="9" height="14.5" rx="2" />
        <template v-else-if="option === 'sidebar'">
          <rect x="2.25" y="2.75" width="9.5" height="14.5" rx="2" />
          <rect x="13.75" y="2.75" width="4" height="14.5" rx="1.5" />
        </template>
        <path v-else-if="option === 'compact'" d="M2.5 5h15M2.5 10h15M2.5 15h15" />
        <template v-else>
          <rect x="2.25" y="2.75" width="6.75" height="6.25" rx="1.6" />
          <rect x="11" y="2.75" width="6.75" height="9" rx="1.6" />
          <rect x="2.25" y="11" width="6.75" height="6.25" rx="1.6" />
          <rect x="11" y="13.75" width="6.75" height="3.5" rx="1.2" />
        </template>
      </svg>
      <span
        aria-hidden="true"
        class="pointer-events-none absolute top-full left-1/2 z-20 mt-2 hidden -translate-x-1/2 rounded-[10px] bg-ink px-2.5 py-1.5 text-caption font-semibold whitespace-nowrap text-bg group-hover/layout:block group-focus-visible/layout:block"
      >
        {{ t(LABELS[option]) }}
      </span>
    </button>
  </div>
</template>
