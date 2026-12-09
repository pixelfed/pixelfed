<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { uploadMedia } from '@/api/media'
import AppIcon from '@/components/AppIcon.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import { useSendMessage } from '@/composables/useDirect'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { readCameraExif } from '@/lib/exif'
import { getErrorMessage } from '@/lib/http'
import { fitPhoto, fittedNotice, needsFit } from '@/lib/photoFit'
import { takePastedImages } from '@/utils/paste'

const props = withDefaults(
  defineProps<{
    conversationId: string
    surface?: 'tile' | 'bg'
  }>(),
  {
    surface: 'tile',
  },
)

const text = ref('')
const uploading = ref(false)
const optimizing = ref(false)
const failure = ref('')
const notice = ref('')
const fileInput = ref<HTMLInputElement | null>(null)
const messageInput = ref<HTMLInputElement | null>(null)
const pending = ref<{ file: File; preview: string } | null>(null)
let fitting: AbortController | null = null

const send = useSendMessage(() => props.conversationId)
const { limits } = useSiteConfig()

const busy = computed(() => uploading.value || optimizing.value || send.isPending.value)
const canSend = computed(() => (text.value.trim().length > 0 || !!pending.value) && !busy.value)

function clearPending() {
  fitting?.abort()
  if (pending.value) {
    URL.revokeObjectURL(pending.value.preview)
  }
  pending.value = null
  notice.value = ''
}

async function fitted(file: File): Promise<File> {
  const maxBytes = limits.value.maxUploadBytes
  if (!needsFit(file, maxBytes)) {
    return file
  }
  const controller = new AbortController()
  fitting = controller
  optimizing.value = true
  try {
    const exif = await readCameraExif(file)
    const result = await fitPhoto(
      file,
      { maxBytes, allowedTypes: limits.value.mimeTypes },
      { exif, signal: controller.signal },
    )
    notice.value = fittedNotice(result, maxBytes)
    return result.file
  } finally {
    if (fitting === controller) {
      fitting = null
      optimizing.value = false
    }
  }
}

async function onPaste(event: ClipboardEvent) {
  const file = takePastedImages(event)[0]
  if (!file || busy.value) {
    return
  }
  clearPending()
  failure.value = ''
  const photo = { file, preview: URL.createObjectURL(file) }
  pending.value = photo
  try {
    const ready = await fitted(file)
    if (pending.value?.preview === photo.preview) {
      pending.value = { ...photo, file: ready }
    }
  } catch (error) {
    if (pending.value?.preview === photo.preview) {
      clearPending()
      failure.value = getErrorMessage(error, 'This photo could not be optimized.')
    }
  }
}

async function sendPending(message: string) {
  const photo = pending.value
  if (!photo) {
    return
  }
  uploading.value = true
  try {
    const media = await uploadMedia(photo.file)
    await send.mutateAsync(message ? { message, media_ids: [media.id] } : { media_ids: [media.id] })
    text.value = ''
    clearPending()
  } catch (error) {
    failure.value = getErrorMessage(error, 'The photo did not send.')
  } finally {
    uploading.value = false
  }
}

onBeforeUnmount(clearPending)

function submit() {
  if (!canSend.value) {
    return
  }
  const message = text.value.trim()
  failure.value = ''
  if (pending.value) {
    void sendPending(message)
    return
  }
  notice.value = ''
  send.mutate(
    { message },
    {
      onSuccess: () => {
        text.value = ''
      },
      onError: (error) => {
        failure.value = getErrorMessage(error, 'The message did not send.')
      },
    },
  )
}

async function onFile(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file || busy.value) {
    return
  }

  failure.value = ''
  notice.value = ''
  let ready: File
  try {
    ready = await fitted(file)
  } catch (error) {
    if (!(error instanceof DOMException && error.name === 'AbortError')) {
      failure.value = getErrorMessage(error, 'This photo could not be optimized.')
    }
    return
  }
  uploading.value = true
  try {
    const media = await uploadMedia(ready)
    await send.mutateAsync({ media_ids: [media.id] })
  } catch (error) {
    failure.value = getErrorMessage(error, 'The photo did not send.')
  } finally {
    uploading.value = false
  }
}
</script>

<template>
  <div class="flex shrink-0 flex-col gap-1.5">
    <p v-if="failure" class="px-4 text-caption text-like" role="alert">{{ failure }}</p>
    <p v-else-if="notice" class="px-4 text-caption text-mute" role="status" data-message-optimized>{{ notice }}</p>
    <div
      v-if="pending"
      class="flex items-center gap-2.5 rounded-[18px] p-2 pr-2.5"
      :class="surface === 'bg' ? 'bg-bg' : 'bg-tile'"
      data-message-pending-photo
    >
      <img :src="pending.preview" alt="" class="size-14 shrink-0 rounded-xl object-cover" />
      <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
        <span class="text-[14px] font-semibold">Pasted image</span>
        <span class="text-caption text-mute">
          {{ optimizing ? 'Optimizing' : uploading ? 'Sending' : 'Sends with your message' }}
        </span>
      </span>
      <button
        type="button"
        aria-label="Remove pasted image"
        class="flex size-9 shrink-0 items-center justify-center rounded-full text-mute hover:bg-screen hover:text-ink disabled:opacity-40"
        :disabled="uploading || send.isPending.value"
        @click="clearPending"
      >
        <AppIcon name="close" :size="18" />
      </button>
    </div>
    <form
      aria-label="New message"
      class="flex min-h-[52px] items-center gap-1 rounded-full pr-1.5 pl-1"
      :class="surface === 'bg' ? 'bg-bg' : 'border border-edge'"
      @submit.prevent="submit"
      @paste="onPaste"
    >
      <input
        ref="fileInput"
        type="file"
        accept="image/*"
        class="sr-only"
        tabindex="-1"
        aria-hidden="true"
        @change="onFile"
      />
      <button
        type="button"
        aria-label="Add a photo"
        class="flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile disabled:opacity-40"
        :disabled="busy"
        @click="fileInput?.click()"
      >
        <AppIcon name="image-outline" :size="24" />
      </button>
      <input
        ref="messageInput"
        v-model="text"
        type="text"
        :placeholder="
          optimizing ? 'Optimizing photo' : uploading ? 'Sending photo' : pending ? 'Add a message' : 'Message'
        "
        aria-label="Message"
        autocomplete="off"
        class="min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute"
      />
      <EmojiButton :field="messageInput" quick :size="22" button-class="size-10 rounded-full" :disabled="busy" />
      <button
        type="submit"
        class="min-h-touch shrink-0 px-3.5 text-label text-accent disabled:text-mute"
        :disabled="!canSend"
      >
        Send
      </button>
    </form>
  </div>
</template>
