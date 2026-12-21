<script setup lang="ts">
import { onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useStoryComposerState } from '@/composables/useStoryComposer'

const { t } = useI18n()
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
    <p class="text-mute">{{ t('webui.stories.opening_editor') }}</p>
  </section>
</template>
