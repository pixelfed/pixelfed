<script setup lang="ts">
import { computed } from 'vue'
import PhotoEditor from '@/components/PhotoEditor.vue'
import VideoEditor from '@/components/VideoEditor.vue'
import type { GroupMediaDrafts } from '@/composables/useGroupMediaDrafts'
import type { PhotoEdits } from '@/lib/photoEdits'
import { defaultEdits, type VideoEdits } from '@/lib/videoTools'

const props = defineProps<{
  media: GroupMediaDrafts
}>()

const editing = defineModel<string | null>({ required: true })

const draft = computed(() => (editing.value ? (props.media.find(editing.value) ?? null) : null))

const photo = computed(() => {
  const item = draft.value
  if (!item?.photo) {
    return null
  }
  const key = item.key
  return {
    file: item.original,
    url: item.originalUrl,
    edits: item.photo.edits,
    rules: { maxBytes: props.media.maxBytes.value, allowedTypes: props.media.photoTypes.value },
    exif: () => props.media.exif(key),
  }
})

const video = computed(() => {
  const item = draft.value
  const info = item?.video?.info
  if (!item || !info) {
    return null
  }
  return {
    file: item.original,
    url: item.originalUrl,
    info,
    edits: item.video?.edits ?? defaultEdits(info),
    maxBytes: props.media.maxBytes.value,
    allowedTypes: props.media.videoTypes.value,
  }
})

function applyPhoto(edits: PhotoEdits | null, file: File | null) {
  if (editing.value) {
    props.media.applyPhoto(editing.value, edits, file)
  }
  editing.value = null
}

function applyVideo(edits: VideoEdits) {
  if (editing.value) {
    props.media.applyVideo(editing.value, edits)
  }
  editing.value = null
}
</script>

<template>
  <PhotoEditor v-if="photo" v-bind="photo" hide-focus @close="editing = null" @apply="applyPhoto" />
  <VideoEditor v-else-if="video" v-bind="video" @close="editing = null" @apply="applyVideo" />
</template>
