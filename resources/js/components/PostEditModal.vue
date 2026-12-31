<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import AutocompleteList from '@/components/AutocompleteList.vue'
import Avatar from '@/components/Avatar.vue'
import CameraFields from '@/components/camera/CameraFields.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import LicenseRow from '@/components/license/LicenseRow.vue'
import ModalShell from '@/components/ModalShell.vue'
import PlacePicker from '@/components/PlacePicker.vue'
import PostEditMedia from '@/components/PostEditMedia.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { altHint, missingAlt, useAltRequired } from '@/composables/useAltRequired'
import { useAutocomplete } from '@/composables/useAutocomplete'
import { useCameraView } from '@/composables/useCameraView'
import { usePostEditor, useStatusHistory } from '@/composables/usePostEditor'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import { inputClass, primaryButton, secondaryButton, textareaClass } from '@/utils/form'
import { MAX_EDITS, SPOILER_LIMIT } from '@/utils/statuses'

const props = defineProps<{
  status: Status
}>()

const emit = defineEmits<{
  close: []
}>()

const editor = usePostEditor(props.status)
const {
  state,
  loadError,
  caption,
  sensitive,
  spoiler,
  place,
  license,
  media,
  selected,
  selectedIndex,
  dirty,
  hasMedia,
} = editor
const { load, save } = editor
const { camera, cameraShown, cameraReady, loadCamera } = editor
const { settings: mediaSettings } = useCameraView()
const { limits } = useSiteConfig()
const history = useStatusHistory(
  () => props.status.id,
  () => !!props.status.edited_at,
)

const confirmDiscard = ref(false)
const captionInput = ref<HTMLTextAreaElement | null>(null)
const suggest = useAutocomplete(caption, captionInput)

onMounted(load)

const editsLeft = computed(() => {
  const rows = history.data.value?.length ?? 0
  return rows === 0 ? MAX_EDITS - 1 : Math.max(0, MAX_EDITS - rows)
})
const captionTooLong = computed(() => caption.value.length > limits.value.captionLength)
const spoilerTooLong = computed(() => sensitive.value && spoiler.value.length > SPOILER_LIMIT)
const altTooLong = computed(() => media.value.some((item) => item.description.length > limits.value.altTextLength))
const needsCaption = computed(() => media.value.length === 0 && !caption.value.trim())
const altRequired = useAltRequired()
const photoCount = computed(() => media.value.filter((item) => item.kind === 'image').length)
const altMissing = computed(() =>
  missingAlt(
    altRequired.value,
    media.value.map((item) => ({ alt: item.description, photo: item.kind === 'image' })),
  ),
)
const canSave = computed(
  () =>
    dirty.value &&
    editsLeft.value > 0 &&
    !captionTooLong.value &&
    !spoilerTooLong.value &&
    !altTooLong.value &&
    !needsCaption.value &&
    altMissing.value === 0 &&
    !save.isPending.value,
)
const failure = computed(() => (save.isError.value ? getErrorMessage(save.error.value) : ''))
const hint = computed(() => {
  if (editsLeft.value <= 0) {
    return "This post can't be edited again."
  }
  if (needsCaption.value) {
    return 'Add a caption to save.'
  }
  if (altTooLong.value) {
    return 'Shorten the alt text to save.'
  }
  if (altMissing.value) {
    return altHint(altMissing.value, photoCount.value, 'save')
  }
  if (editsLeft.value <= 3) {
    return `${editsLeft.value} ${editsLeft.value === 1 ? 'edit' : 'edits'} left on this post.`
  }
  return ''
})
const altLabel = computed(() =>
  selected.value
    ? `Alt text for ${selected.value.kind === 'video' ? 'video' : 'photo'} ${selectedIndex.value + 1}${altRequired.value && selected.value.kind === 'image' ? ' (required)' : ''}`
    : '',
)

const cameraOn = computed(
  () => (mediaSettings.value?.camera_mode ?? 'off') !== 'off' && !!mediaSettings.value?.camera_details,
)
const cameraId = computed(() => (selected.value?.kind === 'image' ? selected.value.id : null))
const cameraEntry = computed(() => (cameraId.value ? (camera.entries[cameraId.value] ?? null) : null))
const cameraEdited = computed(() => !!cameraId.value && !!cameraEntry.value?.source && !camera.fromFile(cameraId.value))

watch(
  [state, cameraOn],
  ([current, on]) => {
    if (current === 'ready' && on) {
      loadCamera()
    }
  },
  { immediate: true },
)

function resetCamera() {
  if (cameraId.value) {
    camera.reset(cameraId.value)
  }
}

function requestClose() {
  if (save.isPending.value) {
    return
  }
  if (dirty.value) {
    confirmDiscard.value = true
    return
  }
  emit('close')
}

function submit() {
  if (!canSave.value) {
    return
  }
  save.mutate(undefined, {
    onSuccess: () => emit('close'),
  })
}
</script>

<template>
  <ModalShell
    label="Edit post"
    :panel="hasMedia ? 'w-full max-w-[1040px]' : 'w-full max-w-[600px]'"
    @close="requestClose"
  >
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Edit post</h2>
        <IconButton icon="close" label="Close" @click="requestClose" />
      </header>

      <div v-if="state === 'loading'" class="flex min-h-80 items-center justify-center text-mute" role="status">
        Loading post
      </div>

      <div
        v-else-if="state === 'error'"
        class="flex min-h-80 flex-col items-center justify-center gap-4 p-7 text-center"
      >
        <p class="text-mute" role="alert">{{ loadError }}</p>
        <button type="button" :class="secondaryButton" @click="load">Try again</button>
      </div>

      <div v-else class="flex min-h-0 flex-wrap overflow-y-auto">
        <div v-if="hasMedia" class="flex min-w-0 flex-[1_1_480px] flex-col p-5">
          <PostEditMedia :editor="editor" focusable />
        </div>

        <div
          class="flex min-w-0 flex-[1_1_360px] flex-col px-7 pt-5 pb-2"
          :class="hasMedia ? 'border-line lg:border-l' : ''"
        >
          <div class="flex flex-col gap-1.5 pb-4">
            <div class="flex min-h-touch items-center gap-2.5">
              <Avatar :src="status.account.avatar" :name="status.account.username" :size="32" />
              <span class="truncate text-[15px] font-semibold">{{ status.account.username }}</span>
            </div>
            <label for="edit-caption" class="sr-only">Caption</label>
            <div class="relative">
              <textarea
                id="edit-caption"
                ref="captionInput"
                v-model="caption"
                rows="5"
                role="combobox"
                aria-multiline="true"
                aria-autocomplete="list"
                :aria-expanded="suggest.open.value"
                :aria-controls="`${suggest.uid}-list`"
                :aria-activedescendant="suggest.activeId.value"
                placeholder="Write a caption"
                class="block w-full resize-none bg-transparent text-[16px] leading-[1.45] outline-none placeholder:text-mute"
                @input="suggest.detect"
                @click="suggest.detect"
                @keyup="suggest.onKeyup"
                @keydown="suggest.onKeydown"
                @blur="suggest.onBlur"
              />
              <AutocompleteList :autocomplete="suggest" placement="below" />
            </div>
            <div class="-ml-2 flex items-center justify-between">
              <EmojiButton :field="captionInput" />
              <span class="text-caption" :class="captionTooLong ? 'text-like' : 'text-mute'">
                {{ caption.length }} / {{ limits.captionLength }}
              </span>
            </div>
          </div>

          <div v-if="selected" class="border-t border-line py-4">
            <FormField
              :label="altLabel"
              for="edit-alt"
              :count="selected.description.length"
              :max="limits.altTextLength"
            >
              <textarea
                id="edit-alt"
                v-model="selected.description"
                :aria-required="altRequired && selected.kind === 'image'"
                rows="2"
                placeholder="Describe this for people who can't see it"
                :class="textareaClass"
              />
            </FormField>
          </div>

          <div
            v-if="cameraOn && cameraReady && cameraEntry"
            data-camera-edit
            class="flex flex-col border-t border-line"
          >
            <SwitchRow v-model="cameraShown" label="Camera details" hint="Show the camera and settings on this post." />
            <div v-if="cameraShown" class="flex flex-col gap-3 pb-4">
              <div class="flex items-center justify-between gap-3">
                <span class="text-small font-semibold text-mute">
                  Photo {{ selectedIndex + 1
                  }}{{ cameraEdited ? ', edited' : cameraEntry.source ? ', from the file' : '' }}
                </span>
                <button
                  v-if="cameraEdited"
                  type="button"
                  class="min-h-touch text-small font-semibold text-accent"
                  @click="resetCamera"
                >
                  Reset to the file
                </button>
              </div>
              <p v-if="!cameraEntry.source" class="-mt-1 text-caption text-mute">
                No camera details in this file. Add them yourself, like for a film scan.
              </p>
              <CameraFields v-model:form="cameraEntry.form" :show-date="mediaSettings?.camera_date" />
            </div>
          </div>

          <div class="border-t border-line">
            <PlacePicker v-model="place" />
            <LicenseRow
              v-if="media.length && mediaSettings?.licenses.length"
              v-model="license"
              :licenses="mediaSettings.licenses"
            />
          </div>

          <div class="flex flex-col border-t border-line">
            <SwitchRow v-model="sensitive" label="Sensitive content" hint="Hide this post behind a warning." />
            <div v-if="sensitive" class="pb-4">
              <FormField label="Content warning" for="edit-spoiler" :count="spoiler.length" :max="SPOILER_LIMIT">
                <input
                  id="edit-spoiler"
                  v-model="spoiler"
                  type="text"
                  autocomplete="off"
                  placeholder="Optional, shown over the hidden post"
                  :class="inputClass"
                />
              </FormField>
            </div>
          </div>
        </div>
      </div>

      <footer
        v-if="state === 'ready'"
        class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5"
      >
        <span
          v-if="failure || hint"
          class="mr-auto text-caption"
          :class="failure ? 'text-like' : 'text-mute'"
          :role="failure ? 'alert' : 'status'"
        >
          {{ failure || hint }}
        </span>
        <button type="button" :class="secondaryButton" :disabled="save.isPending.value" @click="requestClose">
          Cancel
        </button>
        <button type="submit" :class="primaryButton" :disabled="!canSave">
          {{ save.isPending.value ? 'Saving' : 'Save' }}
        </button>
      </footer>
    </form>
  </ModalShell>

  <ConfirmModal
    v-if="confirmDiscard"
    title="Discard changes?"
    body="Your edits to this post won't be saved."
    confirm-label="Discard"
    tone="danger"
    @confirm="emit('close')"
    @close="confirmDiscard = false"
  />
</template>
