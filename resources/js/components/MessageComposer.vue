<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { uploadMedia } from '@/api/media'
import AppIcon from '@/components/AppIcon.vue'
import { useSendMessage } from '@/composables/useDirect'
import { getErrorMessage } from '@/lib/http'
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
const failure = ref('')
const fileInput = ref<HTMLInputElement | null>(null)
const pending = ref<{ file: File; preview: string } | null>(null)

const send = useSendMessage(() => props.conversationId)

const busy = computed(() => uploading.value || send.isPending.value)
const canSend = computed(() => (text.value.trim().length > 0 || !!pending.value) && !busy.value)

function clearPending() {
  if (pending.value) {
    URL.revokeObjectURL(pending.value.preview)
  }
  pending.value = null
}

function onPaste(event: ClipboardEvent) {
  const file = takePastedImages(event)[0]
  if (!file || busy.value) {
    return
  }
  clearPending()
  failure.value = ''
  pending.value = { file, preview: URL.createObjectURL(file) }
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
  uploading.value = true
  try {
    const media = await uploadMedia(file)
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
    <div
      v-if="pending"
      class="flex items-center gap-2.5 rounded-[18px] p-2 pr-2.5"
      :class="surface === 'bg' ? 'bg-bg' : 'bg-tile'"
      data-message-pending-photo
    >
      <img :src="pending.preview" alt="" class="size-14 shrink-0 rounded-xl object-cover" />
      <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
        <span class="text-[14px] font-semibold">Pasted image</span>
        <span class="text-caption text-mute">{{ uploading ? 'Sending' : 'Sends with your message' }}</span>
      </span>
      <button
        type="button"
        aria-label="Remove pasted image"
        class="flex size-9 shrink-0 items-center justify-center rounded-full text-mute hover:bg-screen hover:text-ink disabled:opacity-40"
        :disabled="busy"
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
        v-model="text"
        type="text"
        :placeholder="uploading ? 'Sending photo' : pending ? 'Add a message' : 'Message'"
        aria-label="Message"
        autocomplete="off"
        class="min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute"
      />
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
