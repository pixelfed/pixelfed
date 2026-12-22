<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import CameraDetailsCard from '@/components/camera/CameraDetailsCard.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { Status } from '@/types/pixelfed'
import { hasCamera } from '@/utils/camera'
import { isVideo } from '@/utils/media'

const { t } = useI18n()
const props = defineProps<{
  status: Status
}>()

const emit = defineEmits<{
  close: []
}>()

const photos = computed(() => (props.status.media_attachments ?? []).filter((item) => !isVideo(item)))
const index = ref(
  Math.max(
    0,
    photos.value.findIndex((item) => hasCamera(item.camera)),
  ),
)
const current = computed(() => photos.value[index.value] ?? null)
</script>

<template>
  <ModalShell :label="t('webui.camera.details_title')" panel="w-full max-w-[460px]" @close="emit('close')">
    <div data-camera-modal class="flex max-h-full w-full flex-col gap-4 overflow-y-auto rounded-tile bg-surface p-6">
      <div class="flex items-center justify-between">
        <h2 class="font-display text-title-sm">{{ t('webui.camera.details_title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" class="-mr-2.5" @click="emit('close')" />
      </div>

      <div v-if="photos.length > 1" class="flex items-center gap-3">
        <div role="group" :aria-label="t('webui.common.photos')" class="flex flex-wrap gap-2">
          <button
            v-for="(item, position) in photos"
            :key="item.id"
            type="button"
            :aria-label="t('webui.camera.photo_number', { number: position + 1 })"
            :aria-pressed="position === index"
            class="size-12 overflow-hidden rounded-lg"
            :class="
              position === index ? 'ring-2 ring-ink ring-offset-2 ring-offset-surface' : 'opacity-60 hover:opacity-100'
            "
            @click="index = position"
          >
            <img :src="cropSrc(item)" alt="" class="size-full object-cover" :style="cropStyle(item)" />
          </button>
        </div>
        <span class="ml-auto shrink-0 text-caption text-mute">
          {{ t('webui.camera.photo_position', { current: index + 1, total: photos.length }) }}
        </span>
      </div>

      <CameraDetailsCard v-if="current && hasCamera(current.camera)" :camera="current.camera ?? {}" />
      <p v-else class="py-6 text-center text-mute">{{ t('webui.camera.none_for_photo') }}</p>
    </div>
  </ModalShell>
</template>
