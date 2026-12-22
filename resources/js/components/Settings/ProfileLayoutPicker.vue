<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import type { ProfileLayout } from '@/types/pixelfed'

defineProps<{
  label?: string
}>()
const { t } = useI18n()

const model = defineModel<ProfileLayout>({ required: true })

const OPTIONS: { key: ProfileLayout; label: string; hint: string }[] = [
  {
    key: 'classic',
    label: 'webui.settings.profile_layout_picker.classic',
    hint: 'webui.settings.profile_layout_picker.classic_hint',
  },
  {
    key: 'centered',
    label: 'webui.settings.profile_layout_picker.centered',
    hint: 'webui.settings.profile_layout_picker.centered_hint',
  },
  {
    key: 'banner',
    label: 'webui.settings.profile_layout_picker.banner',
    hint: 'webui.settings.profile_layout_picker.banner_hint',
  },
  {
    key: 'compact',
    label: 'webui.settings.profile_layout_picker.compact',
    hint: 'webui.settings.profile_layout_picker.compact_hint',
  },
]
</script>

<template>
  <div
    role="radiogroup"
    :aria-label="label ?? t('webui.settings.profile_layout_picker.header')"
    data-header-picker
    class="grid grid-cols-2 gap-2.5"
  >
    <button
      v-for="option in OPTIONS"
      :key="option.key"
      type="button"
      role="radio"
      :aria-checked="model === option.key"
      class="flex min-w-0 flex-col gap-2.5 rounded-2xl border-2 p-2.5 text-left"
      :class="model === option.key ? 'border-ink' : 'border-line'"
      @click="model = option.key"
    >
      <span aria-hidden="true" class="relative block h-[92px] overflow-hidden rounded-[10px] bg-tile">
        <template v-if="option.key === 'classic'">
          <span class="absolute top-[18px] left-3.5 size-11 rounded-full bg-faint" />
          <span class="absolute top-5 left-[72px] h-1.5 w-[38%] rounded-full bg-faint" />
          <span class="absolute top-8 left-[72px] h-[5px] w-[26%] rounded-full bg-screen" />
          <span class="absolute top-[46px] left-[72px] h-2.5 w-[18%] rounded-full bg-ink" />
          <span class="absolute top-[46px] left-[calc(72px+20%)] h-2.5 w-[18%] rounded-full bg-faint" />
          <span class="absolute top-[62px] left-[72px] h-[5px] w-[46%] rounded-full bg-screen" />
        </template>
        <template v-else-if="option.key === 'centered'">
          <span class="absolute top-2.5 left-1/2 size-8 -translate-x-1/2 rounded-full bg-faint" />
          <span class="absolute top-12 left-1/2 h-1.5 w-[34%] -translate-x-1/2 rounded-full bg-faint" />
          <span class="absolute top-[60px] left-1/2 h-[5px] w-[50%] -translate-x-1/2 rounded-full bg-screen" />
          <span class="absolute top-[72px] left-[calc(50%-24px)] h-[9px] w-5 rounded-full bg-ink" />
          <span class="absolute top-[72px] left-[calc(50%+4px)] h-[9px] w-5 rounded-full bg-faint" />
        </template>
        <template v-else-if="option.key === 'banner'">
          <span class="absolute inset-x-2 top-2 flex h-8 gap-0.5 overflow-hidden rounded-md">
            <span class="flex-1 bg-faint" />
            <span class="flex-1 bg-screen" />
            <span class="flex-1 bg-faint" />
          </span>
          <span class="absolute top-[26px] left-3.5 size-[30px] rounded-full bg-faint ring-[3px] ring-tile" />
          <span class="absolute top-[46px] right-3.5 h-[9px] w-6 rounded-full bg-ink" />
          <span class="absolute top-[62px] left-3.5 h-1.5 w-[34%] rounded-full bg-faint" />
          <span class="absolute top-[74px] left-3.5 h-[5px] w-[50%] rounded-full bg-screen" />
        </template>
        <template v-else>
          <span class="absolute top-[22px] left-3 size-[26px] rounded-full bg-faint" />
          <span class="absolute top-6 left-[46px] h-1.5 w-[24%] rounded-full bg-faint" />
          <span class="absolute top-[35px] left-[46px] h-[5px] w-[16%] rounded-full bg-screen" />
          <span class="absolute top-[26px] right-3 h-2 w-[30%] rounded-full bg-screen" />
          <span class="absolute top-[58px] left-3 h-[5px] w-[80%] rounded-full bg-screen" />
          <span class="absolute top-[68px] left-3 h-[5px] w-[60%] rounded-full bg-screen" />
        </template>
      </span>
      <span class="flex flex-col gap-0.5 px-1 pb-1">
        <span class="flex items-center justify-between gap-1 text-[15px] font-semibold">
          {{ t(option.label) }}
          <AppIcon v-if="model === option.key" name="checkmark-circle" :size="18" />
        </span>
        <span class="text-caption text-mute">{{ t(option.hint) }}</span>
      </span>
    </button>
  </div>
</template>
