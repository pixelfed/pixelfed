<script setup lang="ts">
import { onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useStoryComposerState } from '@/composables/useStoryComposer'

const router = useRouter()
const composer = useStoryComposerState()

onMounted(() => {
  composer.open()
})

watch(
  () => composer.isOpen.value,
  (open) => {
    if (!open) {
      router.replace({ name: 'home' })
    }
  },
)
</script>

<template>
  <section class="flex flex-col items-start gap-3 py-16">
    <p class="text-mute">Opening the story editor.</p>
  </section>
</template>
