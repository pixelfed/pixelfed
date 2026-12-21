<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import type { ProfileCollectionStyle } from '@/types/pixelfed'
import { COLLECTION_STYLES } from '@/utils/profileDisplay'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const model = defineModel<ProfileCollectionStyle>({ required: true })
</script>

<template>
  <div
    role="radiogroup"
    :aria-label="t('webui.settings.collection_style_picker.label')"
    data-collection-style-picker
    class="grid grid-cols-3 gap-2"
  >
    <button
      v-for="option in COLLECTION_STYLES"
      :key="option.key"
      type="button"
      role="radio"
      :aria-checked="model === option.key"
      class="flex min-w-0 flex-col gap-2 rounded-2xl border-2 p-2 text-left"
      :class="model === option.key ? 'border-ink' : 'border-line'"
      @click="model = option.key"
    >
      <span
        aria-hidden="true"
        class="flex h-[60px] items-center justify-center gap-1 overflow-hidden rounded-[10px] bg-tile px-2"
      >
        <template v-if="option.key === 'square'">
          <span v-for="n in 3" :key="n" class="size-[22px] rounded-[4px] bg-faint" />
        </template>
        <template v-else-if="option.key === 'portrait'">
          <span v-for="n in 3" :key="n" class="h-[30px] w-[22px] rounded-[4px] bg-faint" />
        </template>
        <template v-else-if="option.key === 'circle'">
          <span v-for="n in 3" :key="n" class="size-[22px] rounded-full bg-faint" />
        </template>
        <template v-else-if="option.key === 'mosaic'">
          <span v-for="n in 2" :key="n" class="grid size-[26px] grid-cols-2 gap-px overflow-hidden rounded-[4px]">
            <span v-for="cell in 4" :key="cell" class="bg-faint" />
          </span>
        </template>
        <template v-else-if="option.key === 'stack'">
          <span v-for="n in 2" :key="n" class="relative size-[24px]">
            <span class="absolute inset-0 -rotate-[8deg] rounded-[4px] bg-screen" />
            <span class="absolute inset-0 rounded-[4px] bg-faint shadow-[0_1px_2px_rgb(0_0_0/0.15)]" />
          </span>
        </template>
        <span v-else class="relative h-[30px] w-[48px] overflow-hidden rounded-[5px] bg-faint">
          <span class="absolute bottom-1.5 left-1.5 h-[4px] w-[22px] rounded-full bg-surface" />
        </span>
      </span>
      <span class="flex items-center justify-between gap-1 px-0.5 text-small font-semibold">
        {{ t(option.labelKey) }}
        <AppIcon v-if="model === option.key" name="checkmark-circle" :size="16" />
      </span>
    </button>
  </div>
</template>
