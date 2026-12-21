<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import type { ProfilePostStyle } from '@/types/pixelfed'
import { POST_STYLES } from '@/utils/profileDisplay'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const model = defineModel<ProfilePostStyle>({ required: true })

const MASONRY = [
  [30, 44],
  [48, 26],
  [22, 52],
]
</script>

<template>
  <div role="radiogroup" :aria-label="t('webui.common.posts')" data-post-style-picker class="grid grid-cols-2 gap-2.5">
    <button
      v-for="option in POST_STYLES"
      :key="option.key"
      type="button"
      role="radio"
      :aria-checked="model === option.key"
      class="flex min-w-0 flex-col gap-2.5 rounded-2xl border-2 p-2.5 text-left"
      :class="model === option.key ? 'border-ink' : 'border-line'"
      @click="model = option.key"
    >
      <span aria-hidden="true" class="relative block h-[92px] overflow-hidden rounded-[10px] bg-tile p-3">
        <span v-if="option.key === 'grid'" class="grid grid-cols-3 gap-1">
          <span v-for="n in 6" :key="n" class="aspect-square rounded-[3px] bg-faint" />
        </span>
        <span v-else-if="option.key === 'portrait'" class="grid grid-cols-3 gap-1">
          <span v-for="n in 6" :key="n" class="aspect-[4/5] rounded-[3px] bg-faint" />
        </span>
        <span v-else-if="option.key === 'masonry'" class="flex gap-1">
          <span v-for="(column, index) in MASONRY" :key="index" class="flex flex-1 flex-col gap-1">
            <span
              v-for="(height, row) in column"
              :key="row"
              class="block rounded-[3px] bg-faint"
              :style="{ height: `${height}px` }"
            />
          </span>
        </span>
        <span v-else class="mx-auto flex w-[62%] flex-col gap-1.5">
          <span class="block h-10 rounded-[3px] bg-faint" />
          <span class="block h-[5px] w-[80%] rounded-full bg-ink" />
          <span class="block h-[5px] w-[50%] rounded-full bg-screen" />
          <span class="block h-10 rounded-[3px] bg-faint" />
        </span>
      </span>
      <span class="flex flex-col gap-0.5 px-1 pb-1">
        <span class="flex items-center justify-between gap-1 text-[15px] font-semibold">
          {{ t(option.labelKey) }}
          <AppIcon v-if="model === option.key" name="checkmark-circle" :size="18" />
        </span>
        <span class="text-caption text-mute">{{ t(option.hintKey) }}</span>
      </span>
    </button>
  </div>
</template>
