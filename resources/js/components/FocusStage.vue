<script setup lang="ts">
import { computed, ref } from 'vue'
import FocusPicker from '@/components/FocusPicker.vue'
import type { FocusPoint } from '@/lib/focus'

const props = defineProps<{
  src: string
  alt?: string
  frame: number
  modelValue: FocusPoint | null
}>()

const emit = defineEmits<{
  'update:modelValue': [point: FocusPoint]
  commit: [source: 'pointer' | 'key']
}>()

const aspect = ref(0)

const boxStyle = computed(() => {
  if (!aspect.value) {
    return { width: '100%', height: '100%' }
  }
  return aspect.value >= props.frame
    ? { width: '100%', aspectRatio: String(aspect.value) }
    : { height: '100%', aspectRatio: String(aspect.value) }
})

function onLoad(event: Event) {
  const image = event.target as HTMLImageElement
  if (image.naturalWidth && image.naturalHeight) {
    aspect.value = image.naturalWidth / image.naturalHeight
  }
}
</script>

<template>
  <div class="absolute inset-0 flex items-center justify-center" data-focus-stage>
    <div class="relative max-h-full max-w-full" :style="boxStyle">
      <img :src="src" :alt="alt ?? ''" draggable="false" class="block size-full object-contain" @load="onLoad" />
      <FocusPicker
        v-if="aspect"
        :model-value="modelValue"
        @update:model-value="emit('update:modelValue', $event)"
        @commit="emit('commit', $event)"
      />
    </div>
  </div>
</template>
