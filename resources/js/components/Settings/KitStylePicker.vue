<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import type { ProfileKitStyle } from '@/types/pixelfed'
import { KIT_STYLES } from '@/utils/starterKits'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const model = defineModel<ProfileKitStyle>({ required: true })
</script>

<template>
  <div
    role="radiogroup"
    :aria-label="t('webui.settings.kit_style_picker.label')"
    data-kit-style-picker
    class="grid grid-cols-3 gap-2"
  >
    <button
      v-for="option in KIT_STYLES"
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
        class="flex h-[60px] items-center justify-center gap-1.5 overflow-hidden rounded-[10px] bg-tile px-2"
      >
        <template v-if="option.key === 'faces'">
          <span
            v-for="n in 2"
            :key="n"
            class="flex h-[38px] w-[42px] flex-col justify-center gap-1 rounded-[6px] border border-faint px-1.5"
          >
            <span class="flex">
              <span
                v-for="face in 3"
                :key="face"
                class="-ml-1 size-[10px] rounded-full bg-faint ring-1 ring-tile first:ml-0"
              />
            </span>
            <span class="h-[4px] w-[24px] rounded-full bg-dim" />
          </span>
        </template>
        <template v-else-if="option.key === 'covers'">
          <span v-for="n in 2" :key="n" class="flex w-[42px] flex-col gap-1">
            <span class="relative flex h-[21px] gap-px overflow-hidden rounded-[4px]">
              <span v-for="cell in 3" :key="cell" class="flex-1 bg-faint" />
            </span>
            <span class="h-[4px] w-[26px] rounded-full bg-dim" />
          </span>
        </template>
        <span v-else class="flex w-full flex-col gap-1.5">
          <span v-for="n in 3" :key="n" class="flex items-center gap-1.5">
            <span class="grid size-[12px] shrink-0 grid-cols-2 gap-px overflow-hidden rounded-[3px]">
              <span v-for="cell in 4" :key="cell" class="bg-faint" />
            </span>
            <span class="h-[4px] flex-1 rounded-full bg-dim" />
          </span>
        </span>
      </span>
      <span class="flex items-center justify-between gap-1 px-0.5 text-small font-semibold">
        <span class="truncate">{{ t(option.labelKey) }}</span>
        <AppIcon v-if="model === option.key" name="checkmark-circle" :size="16" class="shrink-0" />
      </span>
    </button>
  </div>
</template>
