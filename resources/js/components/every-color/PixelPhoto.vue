<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import { focusStyle } from '@/lib/focus'
import type { YearReviewPhoto } from '@/types/yearReview'
import { photoSource } from '@/utils/everyColor'

const props = defineProps<{
  photo: YearReviewPhoto
  columns: number
  label: string
}>()

const canvas = ref<HTMLCanvasElement | null>(null)
let image: HTMLImageElement | null = null

function draw() {
  const context = canvas.value?.getContext('2d')
  if (!canvas.value || !context || !image?.naturalWidth) {
    return
  }
  const rows = Math.max(1, Math.round((props.columns * image.naturalHeight) / image.naturalWidth))
  const middle = document.createElement('canvas')
  middle.width = props.columns * 8
  middle.height = rows * 8
  const soft = middle.getContext('2d')
  if (!soft) {
    return
  }
  soft.imageSmoothingQuality = 'high'
  soft.drawImage(image, 0, 0, middle.width, middle.height)
  canvas.value.width = props.columns
  canvas.value.height = rows
  context.imageSmoothingQuality = 'high'
  context.drawImage(middle, 0, 0, props.columns, rows)
}

watch(
  () => photoSource(props.photo),
  (source) => {
    image = new Image()
    image.addEventListener('load', draw, { once: true })
    image.src = source
  },
  { immediate: true },
)

watch([() => props.columns, canvas], draw, { flush: 'post' })

onBeforeUnmount(() => {
  image?.removeEventListener('load', draw)
  image = null
})
</script>

<template>
  <canvas
    ref="canvas"
    role="img"
    :aria-label="label"
    class="block size-full object-cover [image-rendering:pixelated]"
    :style="focusStyle(photo)"
  />
</template>
