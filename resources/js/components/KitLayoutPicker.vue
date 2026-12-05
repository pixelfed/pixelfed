<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import type { StarterKitLayout } from '@/types/pixelfed'
import { KIT_LAYOUTS } from '@/utils/starterKits'

const model = defineModel<StarterKitLayout>({ required: true })

function onKeydown(event: KeyboardEvent, index: number) {
  const step = ['ArrowRight', 'ArrowDown'].includes(event.key)
    ? 1
    : ['ArrowLeft', 'ArrowUp'].includes(event.key)
      ? -1
      : 0
  if (!step) {
    return
  }
  event.preventDefault()
  const next = (index + step + KIT_LAYOUTS.length) % KIT_LAYOUTS.length
  model.value = KIT_LAYOUTS[next].key
  const group = (event.currentTarget as HTMLElement).parentElement
  group?.querySelectorAll<HTMLElement>('[role="radio"]')[next]?.focus()
}
</script>

<template>
  <div role="radiogroup" aria-label="Page layout" data-kit-layout-picker class="grid grid-cols-3 gap-2">
    <button
      v-for="(option, index) in KIT_LAYOUTS"
      :key="option.key"
      type="button"
      role="radio"
      :aria-checked="model === option.key"
      :tabindex="model === option.key ? 0 : -1"
      class="flex min-w-0 flex-col gap-2 rounded-2xl border-2 p-2 text-left"
      :class="model === option.key ? 'border-ink' : 'border-line'"
      @click="model = option.key"
      @keydown="onKeydown($event, index)"
    >
      <span
        aria-hidden="true"
        class="flex h-[60px] flex-col justify-center gap-1.5 overflow-hidden rounded-[10px] bg-tile px-2.5"
      >
        <template v-if="option.key === 'list'">
          <span v-for="n in 3" :key="n" class="flex items-center gap-1.5">
            <span class="size-[11px] shrink-0 rounded-full bg-faint" />
            <span class="h-[5px] flex-1 rounded-full bg-faint" />
            <span class="h-[7px] w-[16px] shrink-0 rounded-full bg-dim" />
          </span>
        </template>
        <span v-else-if="option.key === 'cards'" class="flex gap-1">
          <span v-for="n in 3" :key="n" class="flex flex-1 flex-col gap-1 rounded-[5px] border border-faint p-1">
            <span class="size-[9px] rounded-full bg-faint" />
            <span class="h-[14px] rounded-[2px] bg-faint" />
          </span>
        </span>
        <span v-else class="flex flex-col items-center gap-1.5">
          <span class="flex gap-1">
            <span v-for="n in 5" :key="n" class="size-[13px] rounded-full bg-faint" />
          </span>
          <span class="h-[5px] w-[40px] rounded-full bg-dim" />
        </span>
      </span>
      <span class="flex items-center justify-between gap-1 px-0.5 text-small font-semibold">
        <span class="truncate">{{ option.label }}</span>
        <AppIcon v-if="model === option.key" name="checkmark-circle" :size="16" class="shrink-0" />
      </span>
    </button>
  </div>
</template>
