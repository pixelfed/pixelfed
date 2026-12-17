<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { fetchLinkPreview } from '@/api/direct'
import { keys } from '@/api/keys'
import { attachKlipy, type KlipyItem } from '@/api/klipy'
import { uploadMedia } from '@/api/media'
import AppIcon from '@/components/AppIcon.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import KlipyPicker from '@/components/KlipyPicker.vue'
import LinkCardRow from '@/components/linkcards/LinkCardRow.vue'
import { useDebounced } from '@/composables/useDebounced'
import { useSendMessage } from '@/composables/useDirect'
import { onePhotoChoice, useDropTarget } from '@/composables/useFileDrop'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { readCameraExif } from '@/lib/exif'
import { getErrorMessage } from '@/lib/http'
import { fitPhoto, fittedNotice, needsFit } from '@/lib/photoFit'
import { findUrls, linkHost } from '@/utils/linkCards'
import { takePastedImages } from '@/utils/paste'

const props = withDefaults(
  defineProps<{
    conversationId: string
    surface?: 'tile' | 'bg'
    recipient?: string
    compact?: boolean
  }>(),
  {
    surface: 'tile',
    recipient: '',
    compact: false,
  },
)

const text = ref('')
const uploading = ref(false)
const optimizing = ref(false)
const failure = ref('')
const notice = ref('')
const root = ref<HTMLElement | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const cameraInput = ref<HTMLInputElement | null>(null)
const trayOpen = ref(false)
const messageInput = ref<HTMLTextAreaElement | null>(null)
const pending = ref<{ file: File; preview: string } | null>(null)
const gifOpen = ref(false)
const sendingGif = ref(false)
let fitting: AbortController | null = null

const MAX_HEIGHT = 176

function resize() {
  const el = messageInput.value
  if (!el) {
    return
  }
  el.style.height = 'auto'
  el.style.height = `${Math.min(el.scrollHeight, MAX_HEIGHT)}px`
}

watch(text, () => nextTick(resize))

const send = useSendMessage(() => props.conversationId)
const { config, limits } = useSiteConfig()
const gifs = computed(() => !!config.value?.features?.gifs)

const busy = computed(() => uploading.value || optimizing.value || send.isPending.value)
const firstUrl = computed(() => findUrls(text.value, 1)[0] ?? '')
const previewUrl = useDebounced(firstUrl, 450)
const dismissed = ref('')
const linkPreview = useQuery({
  queryKey: computed(() => keys.linkPreview(previewUrl.value)),
  queryFn: () => fetchLinkPreview(previewUrl.value),
  enabled: computed(
    () => !!previewUrl.value && previewUrl.value === firstUrl.value && previewUrl.value !== dismissed.value,
  ),
  staleTime: 5 * 60_000,
  retry: false,
  refetchInterval: (query) => (query.state.data?.pending && query.state.dataUpdateCount < 8 ? 1500 : false),
})
const previewShown = computed(() => previewUrl.value === firstUrl.value && firstUrl.value !== dismissed.value)
const previewCard = computed(() => {
  const card = linkPreview.data.value?.card
  return card?.data && card.url && previewShown.value ? card : null
})
const previewPending = computed(() => previewShown.value && !previewCard.value && !!linkPreview.data.value?.pending)

function linkOptions(message: string): { link_preview?: boolean } {
  return dismissed.value && message.includes(dismissed.value) ? { link_preview: false } : {}
}

const canSend = computed(() => (text.value.trim().length > 0 || !!pending.value) && !busy.value)
const placeholder = computed(() => {
  if (optimizing.value) {
    return 'Optimizing photo'
  }
  if (sendingGif.value) {
    return 'Sending GIF'
  }
  if (uploading.value) {
    return 'Sending photo'
  }
  return pending.value ? 'Add a message' : 'Message'
})
const trayId = computed(() => `message-tray-${props.conversationId}`)
const trayTile =
  'flex h-[72px] min-w-0 flex-1 flex-col items-center justify-center gap-1.5 rounded-2xl text-caption font-semibold disabled:opacity-40'

function pickFrom(input: HTMLInputElement | null) {
  trayOpen.value = false
  input?.click()
}

function openGifs() {
  trayOpen.value = false
  gifOpen.value = true
}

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
  if (file) {
    await stage(file)
  }
}

async function stage(file: File) {
  if (busy.value) {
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
    await send.mutateAsync(
      message ? { message, media_ids: [media.id], ...linkOptions(message) } : { media_ids: [media.id] },
    )
    text.value = ''
    dismissed.value = ''
    clearPending()
  } catch (error) {
    failure.value = getErrorMessage(error, 'The photo did not send.')
  } finally {
    uploading.value = false
  }
}

onBeforeUnmount(clearPending)

const imageTypes = computed(() => limits.value.mimeTypes.filter((type) => type.startsWith('image/')))

useDropTarget(
  () => root.value,
  (files) => {
    const choice = onePhotoChoice(files, imageTypes.value, 'Messages')
    let detail = choice.detail
    if (!choice.blocked) {
      detail = busy.value
        ? 'Wait for your last message to send'
        : pending.value
          ? 'Replaces the photo in your message'
          : 'Add a note before sending'
    }
    return [
      {
        key: `message-${props.conversationId}`,
        icon: 'paper-plane-outline',
        label: props.recipient ? `Add to your message to ${props.recipient}` : 'Add to your message',
        detail,
        blocked: choice.blocked || busy.value,
        take: () => {
          if (choice.file) {
            void stage(choice.file)
            messageInput.value?.focus()
          }
        },
      },
    ]
  },
)

function submit() {
  if (!canSend.value) {
    return
  }
  trayOpen.value = false
  const message = text.value.trim()
  failure.value = ''
  if (pending.value) {
    void sendPending(message)
    return
  }
  notice.value = ''
  send.mutate(
    { message, ...linkOptions(message) },
    {
      onSuccess: () => {
        text.value = ''
        dismissed.value = ''
      },
      onError: (error) => {
        failure.value = getErrorMessage(error, 'The message did not send.')
      },
    },
  )
}

async function onGif(item: KlipyItem) {
  gifOpen.value = false
  if (busy.value) {
    return
  }
  failure.value = ''
  notice.value = ''
  uploading.value = true
  sendingGif.value = true
  try {
    const media = await attachKlipy(item)
    await send.mutateAsync({ media_ids: [media.id] })
  } catch (error) {
    failure.value = getErrorMessage(error, 'The GIF did not send.')
  } finally {
    uploading.value = false
    sendingGif.value = false
    messageInput.value?.focus()
  }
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
  <div ref="root" class="flex shrink-0 flex-col gap-1.5">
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
    <LinkCardRow
      v-if="previewCard"
      :card="previewCard"
      removable
      wide
      :surface="surface === 'bg' ? 'bg' : 'tile'"
      data-message-link-preview
      @remove="dismissed = previewUrl"
    />
    <div
      v-else-if="previewPending"
      class="flex items-center gap-2.5 rounded-2xl p-2 text-left"
      :class="surface === 'bg' ? 'bg-bg' : 'bg-tile'"
      data-message-link-pending
    >
      <span class="flex size-10 shrink-0 items-center justify-center rounded-[10px] bg-surface text-mute">
        <AppIcon name="hourglass-outline" :size="18" />
      </span>
      <span class="flex min-w-0 flex-1 flex-col leading-[1.3]" role="status">
        <b class="truncate text-[13.5px] font-semibold">{{ linkHost(previewUrl) }}</b>
        <span class="text-caption text-mute">Getting a preview</span>
      </span>
      <button
        type="button"
        aria-label="Remove preview"
        class="flex size-8 shrink-0 items-center justify-center rounded-full text-mute hover:bg-hover hover:text-ink"
        @click="dismissed = previewUrl"
      >
        <AppIcon name="close" :size="16" />
      </button>
    </div>
    <div
      v-if="compact && trayOpen"
      :id="trayId"
      role="group"
      aria-label="Add to your message"
      class="flex gap-2 pb-1"
      data-message-tray
    >
      <button
        type="button"
        :class="trayTile"
        class="bg-tile hover:bg-hover"
        :disabled="busy"
        @click="pickFrom(fileInput)"
      >
        <AppIcon name="image-outline" :size="24" />
        Photo
      </button>
      <button
        type="button"
        :class="trayTile"
        class="bg-tile hover:bg-hover"
        :disabled="busy"
        data-message-camera
        @click="pickFrom(cameraInput)"
      >
        <AppIcon name="camera-outline" :size="24" />
        Camera
      </button>
      <button
        v-if="gifs"
        type="button"
        :class="trayTile"
        class="bg-tile hover:bg-hover"
        :disabled="busy"
        data-gif-button
        @click="openGifs"
      >
        <AppIcon name="gif-outline" :size="26" />
        GIF
      </button>
      <EmojiButton
        :field="messageInput"
        label="Emoji"
        :button-class="trayTile"
        active-class="bg-screen text-ink"
        idle-class="bg-tile text-ink hover:bg-hover"
        :disabled="busy"
      >
        <AppIcon name="happy-outline" :size="24" />
        <span>Emoji</span>
      </EmojiButton>
    </div>
    <form
      v-if="compact"
      aria-label="New message"
      class="flex items-end gap-2"
      data-message-compact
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
      <input
        ref="cameraInput"
        type="file"
        accept="image/*"
        capture="environment"
        class="sr-only"
        tabindex="-1"
        aria-hidden="true"
        @change="onFile"
      />
      <button
        type="button"
        :aria-label="trayOpen ? 'Close' : 'Add a photo, GIF or emoji'"
        :aria-expanded="trayOpen"
        :aria-controls="trayOpen ? trayId : undefined"
        class="flex size-11 shrink-0 items-center justify-center rounded-full"
        :class="trayOpen ? 'bg-screen' : 'bg-tile hover:bg-hover'"
        data-message-tray-toggle
        @click="trayOpen = !trayOpen"
      >
        <AppIcon :name="trayOpen ? 'close' : 'add'" :size="24" />
      </button>
      <div
        class="flex min-h-11 min-w-0 flex-1 items-end gap-1 rounded-[22px] border border-edge py-[3px] pr-[3px] pl-4"
      >
        <textarea
          ref="messageInput"
          v-model="text"
          rows="1"
          :placeholder="placeholder"
          aria-label="Message"
          :aria-describedby="`message-keys-${conversationId}`"
          autocomplete="off"
          class="block max-h-[176px] min-w-0 flex-1 resize-none overflow-y-auto bg-transparent py-2 text-[16px] leading-[22px] outline-none placeholder:text-mute"
          data-message-input
          @focus="trayOpen = false"
        />
        <button
          type="submit"
          aria-label="Send"
          class="flex size-9 shrink-0 items-center justify-center rounded-full"
          :class="canSend ? 'bg-accent text-on-accent' : 'bg-tile text-mute'"
          :disabled="!canSend"
          data-message-send
        >
          <AppIcon name="arrow-up" :size="20" />
        </button>
      </div>
      <span :id="`message-keys-${conversationId}`" class="sr-only">Enter adds a new line. Use Send to send.</span>
    </form>
    <form
      v-else
      aria-label="New message"
      class="flex min-h-[52px] items-end gap-1 rounded-[26px] pr-1.5 pl-1"
      :class="surface === 'bg' ? 'bg-bg py-1' : 'border border-edge py-[3px]'"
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
      <button
        v-if="gifs"
        type="button"
        aria-label="Send a GIF"
        aria-haspopup="dialog"
        data-gif-button
        class="-ml-1 flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile disabled:opacity-40"
        :disabled="busy"
        @click="gifOpen = true"
      >
        <AppIcon name="gif-outline" :size="26" />
      </button>
      <textarea
        ref="messageInput"
        v-model="text"
        rows="1"
        :placeholder="placeholder"
        aria-label="Message"
        :aria-describedby="`message-keys-${conversationId}`"
        autocomplete="off"
        class="block max-h-[176px] min-w-0 flex-1 resize-none overflow-y-auto bg-transparent py-[11px] text-[15px] leading-[22px] outline-none placeholder:text-mute"
        data-message-input
      />
      <span :id="`message-keys-${conversationId}`" class="sr-only">Enter adds a new line. Use Send to send.</span>
      <EmojiButton :field="messageInput" quick :size="22" button-class="mb-0.5 size-10 rounded-full" :disabled="busy" />
      <button
        type="submit"
        class="min-h-touch shrink-0 px-3.5 text-label text-accent disabled:text-mute"
        :disabled="!canSend"
      >
        Send
      </button>
    </form>
    <KlipyPicker v-if="gifOpen" title="Send a GIF" @pick="onGif" @close="gifOpen = false" />
  </div>
</template>
