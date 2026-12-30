<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import type { DiscoverLayout } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

withDefaults(
  defineProps<{
    small?: boolean
  }>(),
  {
    small: false,
  },
)

const model = defineModel<DiscoverLayout>({ required: true })

const OPTIONS: { key: DiscoverLayout; label: string; icon: IconName }[] = [
  { key: 'grid', label: 'Grid', icon: 'grid-outline' },
  { key: 'masonry', label: 'Masonry', icon: 'view-masonry' },
]

function onKeydown(event: KeyboardEvent) {
  if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
    event.preventDefault()
    const next = model.value === 'grid' ? 'masonry' : 'grid'
    model.value = next
    const group = (event.currentTarget as HTMLElement).parentElement
    group?.querySelector<HTMLElement>(`[data-layout="${next}"]`)?.focus()
  }
}
</script>

<template>
  <div
    role="radiogroup"
    aria-label="Layout"
    class="inline-flex shrink-0 items-center gap-0.5 rounded-full bg-tile p-[3px]"
    data-discover-layout-switch
  >
    <button
      v-for="option in OPTIONS"
      :key="option.key"
      type="button"
      role="radio"
      :aria-checked="model === option.key"
      :aria-label="option.label"
      :tabindex="model === option.key ? 0 : -1"
      :data-layout="option.key"
      class="flex items-center justify-center rounded-full"
      :class="[
        small ? 'size-7' : 'size-[30px]',
        model === option.key ? 'bg-bg shadow-[0_1px_2px_rgb(0_0_0/0.12)]' : 'text-mute hover:text-ink',
      ]"
      @click="model = option.key"
      @keydown="onKeydown"
    >
      <AppIcon :name="option.icon" :size="16" />
    </button>
  </div>
</template>
