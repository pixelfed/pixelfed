<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import CameraDetailsCard from '@/components/camera/CameraDetailsCard.vue'
import type { CameraDetails } from '@/types/pixelfed'
import { cameraShort, cameraSubtitle, cameraTitle } from '@/utils/camera'

const props = defineProps<{
  camera: CameraDetails
}>()

const { t } = useI18n()
const open = ref(false)
const id = useId()

const title = computed(() => cameraTitle(props.camera, t))
const short = computed(() => cameraShort(props.camera))
const lens = computed(() => cameraSubtitle(props.camera))
</script>

<template>
  <div data-camera-inline class="flex flex-col gap-3">
    <button
      type="button"
      :aria-expanded="open"
      :aria-controls="id"
      class="flex min-h-9 max-w-full items-center gap-2 self-start rounded-full py-1.5 pr-3 pl-2.5 text-small transition-colors"
      :class="open ? 'bg-ink text-bg' : 'bg-tile hover:bg-screen'"
      @click="open = !open"
    >
      <AppIcon name="camera-outline" :size="16" class="shrink-0" />
      <span class="truncate font-semibold">{{ title }}</span>
      <span v-if="short" class="shrink-0 opacity-70">{{ short }}</span>
      <AppIcon :name="open ? 'chevron-up' : 'chevron-down'" :size="14" class="shrink-0 opacity-70" />
    </button>
    <div v-if="open" :id="id" class="flex flex-col gap-2.5">
      <p v-if="lens" class="text-caption text-mute">{{ lens }}</p>
      <CameraDetailsCard :camera="camera" :head="false" />
    </div>
  </div>
</template>
