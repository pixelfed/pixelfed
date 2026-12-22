<script setup lang="ts">
import type { GroupMediaLayout } from '@/types/groups'
import { useI18n } from 'vue-i18n'
const { t } = useI18n()

const model = defineModel<GroupMediaLayout>({ required: true })

const OPTIONS: { value: GroupMediaLayout; title: string; text: string }[] = [
  {
    value: 'strip',
    title: 'webui.groups.media_layout_picker.strip_title',
    text: 'webui.groups.media_layout_picker.strip_text',
  },
  {
    value: 'collage',
    title: 'webui.groups.media_layout_picker.collage_title',
    text: 'webui.groups.media_layout_picker.collage_text',
  },
  {
    value: 'carousel',
    title: 'webui.groups.media_layout_picker.carousel_title',
    text: 'webui.groups.media_layout_picker.carousel_text',
  },
  {
    value: 'thumbnails',
    title: 'webui.groups.media_layout_picker.thumbnails_title',
    text: 'webui.groups.media_layout_picker.thumbnails_text',
  },
  {
    value: 'photo',
    title: 'webui.groups.media_layout_picker.photo_title',
    text: 'webui.groups.media_layout_picker.photo_text',
  },
]

const block = 'rounded-[3px] bg-ink/25'
</script>

<template>
  <fieldset class="flex flex-col gap-2">
    <legend class="pb-2 font-display text-[18px] font-bold tracking-[-0.03em]">
      {{ t('webui.groups.media_layout_picker.legend') }}
    </legend>
    <label
      v-for="option in OPTIONS"
      :key="option.value"
      class="flex min-h-[72px] cursor-pointer items-center gap-3.5 rounded-2xl px-4 py-3 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ink"
      :class="model === option.value ? 'border-[1.5px] border-ink' : 'border border-edge'"
    >
      <input v-model="model" type="radio" name="settings-media-layout" :value="option.value" class="sr-only" />
      <span
        aria-hidden="true"
        class="size-5 shrink-0 rounded-full"
        :class="model === option.value ? 'border-[6px] border-ink' : 'border-[1.5px] border-edge'"
      />
      <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
        <span class="font-semibold">{{ t(option.title) }}</span>
        <span class="text-small text-mute">{{ t(option.text) }}</span>
      </span>
      <span aria-hidden="true" class="flex h-12 w-[72px] shrink-0 gap-[3px] overflow-hidden rounded-md">
        <template v-if="option.value === 'strip'">
          <span :class="block" class="h-full w-[22px] shrink-0" />
          <span :class="block" class="h-full w-[34px] shrink-0" />
          <span :class="block" class="h-full w-[22px] shrink-0" />
        </template>
        <template v-else-if="option.value === 'collage'">
          <span :class="block" class="h-full flex-[62]" />
          <span class="flex flex-[38] flex-col gap-[3px]">
            <span :class="block" class="flex-1" />
            <span :class="block" class="flex-1" />
          </span>
        </template>
        <span v-else-if="option.value === 'carousel'" :class="block" class="relative h-full flex-1">
          <span class="absolute inset-x-0 bottom-1 flex justify-center gap-[3px]">
            <span class="size-[4px] rounded-full bg-bg" />
            <span class="size-[4px] rounded-full bg-bg/60" />
            <span class="size-[4px] rounded-full bg-bg/60" />
          </span>
        </span>
        <span v-else-if="option.value === 'thumbnails'" class="flex flex-1 flex-col justify-between py-1">
          <span class="h-[5px] w-full rounded-full bg-ink/15" />
          <span class="h-[5px] w-2/3 rounded-full bg-ink/15" />
          <span class="flex gap-[3px]">
            <span :class="block" class="size-[18px]" />
            <span :class="block" class="size-[18px]" />
            <span :class="block" class="size-[18px]" />
          </span>
        </span>
        <span v-else class="flex h-full flex-1 items-center justify-center rounded-[3px] bg-ink/10">
          <span :class="block" class="h-full w-[36px]" />
        </span>
      </span>
    </label>
  </fieldset>
</template>
