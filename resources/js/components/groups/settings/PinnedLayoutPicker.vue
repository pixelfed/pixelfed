<script setup lang="ts">
import type { GroupPinnedLayout } from '@/types/groups'
import { useI18n } from 'vue-i18n'
const { t } = useI18n()

const model = defineModel<GroupPinnedLayout>({ required: true })

const OPTIONS: { value: GroupPinnedLayout; title: string; text: string }[] = [
  {
    value: 'shelf',
    title: 'webui.groups.pinned_layout_picker.shelf_title',
    text: 'webui.groups.pinned_layout_picker.shelf_text',
  },
  {
    value: 'full',
    title: 'webui.groups.pinned_layout_picker.full_title',
    text: 'webui.groups.pinned_layout_picker.full_text',
  },
  {
    value: 'lines',
    title: 'webui.groups.pinned_layout_picker.lines_title',
    text: 'webui.groups.pinned_layout_picker.lines_text',
  },
]

const block = 'rounded-[3px] bg-ink/25'
const line = 'h-[5px] rounded-full bg-ink/15'
</script>

<template>
  <fieldset class="flex flex-col gap-2" data-group-pinned-layout>
    <legend class="pb-2 font-display text-[18px] font-bold tracking-[-0.03em]">
      {{ t('webui.groups.pinned_layout_picker.legend') }}
    </legend>
    <label
      v-for="option in OPTIONS"
      :key="option.value"
      class="flex min-h-[72px] cursor-pointer items-center gap-3.5 rounded-2xl px-4 py-3 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ink"
      :class="model === option.value ? 'border-[1.5px] border-ink' : 'border border-edge'"
    >
      <input v-model="model" type="radio" name="settings-pinned-layout" :value="option.value" class="sr-only" />
      <span
        aria-hidden="true"
        class="size-5 shrink-0 rounded-full"
        :class="model === option.value ? 'border-[6px] border-ink' : 'border-[1.5px] border-edge'"
      />
      <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
        <span class="font-semibold">{{ t(option.title) }}</span>
        <span class="text-small text-mute">{{ t(option.text) }}</span>
      </span>
      <span aria-hidden="true" class="flex h-12 w-[72px] shrink-0 flex-col gap-[3px] overflow-hidden rounded-md">
        <template v-if="option.value === 'shelf'">
          <span class="flex h-[18px] gap-[3px]">
            <span :class="block" class="flex-1" />
            <span :class="block" class="flex-1" />
            <span :class="block" class="flex-1" />
          </span>
          <span :class="line" class="mt-1 w-full" />
          <span :class="line" class="w-2/3" />
          <span :class="line" class="w-4/5" />
        </template>
        <template v-else-if="option.value === 'full'">
          <span :class="line" class="w-2/3" />
          <span :class="block" class="h-[22px] w-full" />
          <span :class="line" class="w-1/2" />
        </template>
        <template v-else>
          <span :class="block" class="h-[9px] w-full opacity-70" />
          <span :class="block" class="h-[9px] w-full opacity-70" />
          <span :class="line" class="mt-1 w-full" />
          <span :class="line" class="w-2/3" />
        </template>
      </span>
    </label>
  </fieldset>
</template>
