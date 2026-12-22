<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'

const props = withDefaults(
  defineProps<{
    label: string
    direction: 'descending' | 'ascending' | null
    align?: 'left' | 'right'
  }>(),
  { align: 'left' },
)

const emit = defineEmits<{
  sort: []
}>()

const { t } = useI18n()
const icon = computed(() =>
  props.direction === 'ascending'
    ? 'arrow-up'
    : props.direction === 'descending'
      ? 'arrow-down'
      : 'swap-vertical-outline',
)
const hint = computed(() =>
  props.direction === 'descending'
    ? t('webui.admin.sort_header.sorted_descending', { label: props.label.toLowerCase() })
    : props.direction === 'ascending'
      ? t('webui.admin.sort_header.sorted_ascending', { label: props.label.toLowerCase() })
      : t('webui.admin.sort_header.sort_by', { label: props.label.toLowerCase() }),
)
</script>

<template>
  <th
    class="border-b border-line px-2 py-3"
    :class="align === 'right' ? 'text-right' : ''"
    :aria-sort="direction ?? 'none'"
  >
    <button
      type="button"
      class="inline-flex items-center gap-1 rounded-full hover:text-ink"
      :class="direction ? 'text-ink' : ''"
      :title="hint"
      @click="emit('sort')"
    >
      {{ label }}
      <AppIcon :name="icon" :size="12" :class="direction ? '' : 'text-faint'" />
    </button>
  </th>
</template>
