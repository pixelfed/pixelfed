<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { frameSrc } from '@/utils/media'

withDefaults(
  defineProps<{
    src: string
    fit?: 'cover' | 'contain'
    position?: string
  }>(),
  {
    fit: 'cover',
    position: undefined,
  },
)

const emit = defineEmits<{
  load: [event: Event]
}>()

const root = ref<HTMLElement | null>(null)
const visible = ref(false)
const shown = ref(false)

let observer: IntersectionObserver | null = null

function onLoaded(event: Event) {
  shown.value = true
  emit('load', event)
}

onMounted(() => {
  if (!root.value || typeof IntersectionObserver === 'undefined') {
    visible.value = true
    return
  }

  observer = new IntersectionObserver(
    (entries) => {
      if (entries.some((entry) => entry.isIntersecting)) {
        visible.value = true
        observer?.disconnect()
        observer = null
      }
    },
    { rootMargin: '300px' },
  )
  observer.observe(root.value)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  observer = null
})
</script>

<template>
  <span ref="root" aria-hidden="true" class="pointer-events-none absolute inset-0 block" data-video-still>
    <video
      v-if="visible"
      :src="frameSrc(src)"
      preload="metadata"
      muted
      playsinline
      disablepictureinpicture
      disableremoteplayback
      tabindex="-1"
      class="size-full transition-opacity duration-200"
      :class="[fit === 'contain' ? 'object-contain' : 'object-cover', shown ? 'opacity-100' : 'opacity-0']"
      :style="position ? { objectPosition: position } : undefined"
      @loadeddata="onLoaded"
    />
  </span>
</template>
