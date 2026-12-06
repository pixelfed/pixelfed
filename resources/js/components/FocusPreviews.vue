<script setup lang="ts">
import { computed } from 'vue'
import { FOCUS_SHAPES, pointPosition, type FocusPoint } from '@/lib/focus'

const props = withDefaults(
  defineProps<{
    src: string
    point: FocusPoint | null
    tone?: 'dark' | 'light'
    size?: 'sm' | 'lg'
  }>(),
  {
    tone: 'light',
    size: 'lg',
  },
)

const height = computed(() => (props.size === 'lg' ? 64 : 40))
const position = computed(() => pointPosition(props.point))
</script>

<template>
  <div
    role="group"
    aria-label="How crops will look"
    data-focus-previews
    class="flex items-end"
    :class="size === 'lg' ? 'gap-4' : 'gap-2'"
  >
    <span
      v-for="shape in FOCUS_SHAPES"
      :key="shape.key"
      class="flex flex-col items-center gap-1.5"
      :data-focus-preview="shape.key"
    >
      <span
        class="block overflow-hidden"
        :class="[size === 'lg' ? 'rounded-md' : 'rounded-[5px]', tone === 'dark' ? 'bg-white/10' : 'bg-tile']"
        :style="{ height: `${height}px`, width: `${Math.round(height * shape.ratio)}px` }"
      >
        <img
          v-if="src"
          :src="src"
          alt=""
          draggable="false"
          class="size-full object-cover"
          :style="position ? { objectPosition: position } : undefined"
        />
      </span>
      <span
        v-if="size === 'lg'"
        class="text-[12px] font-semibold"
        :class="tone === 'dark' ? 'text-[#8e8e93]' : 'text-mute'"
      >
        {{ shape.label }}
      </span>
      <span v-else class="sr-only">{{ shape.label }}</span>
    </span>
  </div>
</template>
