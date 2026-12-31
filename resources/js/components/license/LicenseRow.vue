<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { License } from '@/types/settings'
import { licenseHint } from '@/utils/licenses'

const props = defineProps<{ licenses: License[] }>()
const model = defineModel<number | null>({ required: true })

const label = computed(() =>
  model.value === null ? 'Mixed' : (props.licenses.find((option) => option.id === model.value)?.title ?? ''),
)
const hint = computed(() =>
  model.value === null
    ? 'These have different licenses. Pick one to use it for all of them.'
    : licenseHint(model.value),
)
</script>

<template>
  <label class="flex w-full items-start gap-3 py-1.5 text-left text-[15px]" data-license-row>
    <AppIcon name="document-text-outline" :size="22" class="mt-[11px] shrink-0" />
    <span class="flex min-w-0 flex-1 flex-col">
      <span class="flex items-center justify-between gap-3">
        <span>License</span>
        <span class="relative flex h-touch shrink-0 items-center gap-1.5 text-mute has-[select:focus-visible]:text-ink">
          <span>{{ label }}</span>
          <AppIcon name="chevron-down" :size="16" />
          <select v-model="model" aria-label="License" class="absolute inset-0 cursor-pointer opacity-0">
            <option v-if="model === null" :value="null" disabled>Mixed</option>
            <option v-for="option in licenses" :key="option.id" :value="option.id">
              {{ option.title.startsWith('CC ') ? `${option.title} (${option.name})` : option.title }}
            </option>
          </select>
        </span>
      </span>
      <span class="-mt-1.5 pb-2 text-caption leading-[1.45] text-mute">{{ hint }}</span>
    </span>
  </label>
</template>
