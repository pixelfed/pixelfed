<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useUploadEmoji } from '@/composables/useAdminContent'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { AdminEmoji, EmojiCategory } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'
import { formatBytes } from '@/utils/format'

const props = defineProps<{
  categories: EmojiCategory[]
  maxSize: number
}>()

const emit = defineEmits<{
  close: []
  uploaded: [emoji: AdminEmoji]
}>()

const upload = useUploadEmoji()

const file = ref<File | null>(null)
const preview = ref<string | null>(null)
const shortcode = ref('')
const category = ref('')
const errors = ref<Record<string, string>>({})
const error = ref('')
const fileEl = ref<HTMLInputElement | null>(null)

const validName = computed(() => /^:?[a-zA-Z0-9_]{2,60}:?$/.test(shortcode.value.trim()))
const ready = computed(() => !!file.value && validName.value && !upload.isPending.value)

function pick(event: Event) {
  const input = event.target as HTMLInputElement
  const chosen = input.files?.[0] ?? null
  input.value = ''
  errors.value = {}
  error.value = ''
  if (!chosen) {
    return
  }
  if (chosen.size > props.maxSize) {
    errors.value = { file: `That image is ${formatBytes(chosen.size)}. The limit is ${formatBytes(props.maxSize)}.` }
    return
  }
  if (preview.value) {
    URL.revokeObjectURL(preview.value)
  }
  file.value = chosen
  preview.value = URL.createObjectURL(chosen)
  if (!shortcode.value.trim()) {
    shortcode.value = chosen.name
      .replace(/\.[^.]+$/, '')
      .replace(/[^a-zA-Z0-9_]+/g, '_')
      .replace(/^_+|_+$/g, '')
      .slice(0, 60)
  }
}

function submit() {
  if (!ready.value || !file.value) {
    return
  }
  errors.value = {}
  error.value = ''
  upload.mutate(
    { shortcode: shortcode.value.trim(), category: category.value.trim(), file: file.value },
    {
      onSuccess: (emoji) => emit('uploaded', emoji),
      onError: (failure) => {
        const fields = getValidationErrors(failure)
        errors.value = Object.fromEntries(Object.entries(fields).map(([key, list]) => [key, list[0] ?? '']))
        if (!Object.keys(errors.value).length) {
          error.value = getErrorMessage(failure, 'The emoji could not be uploaded.')
        }
      },
    },
  )
}

onBeforeUnmount(() => {
  if (preview.value) {
    URL.revokeObjectURL(preview.value)
  }
})
</script>

<template>
  <ModalShell label="Upload emoji" panel="w-full max-w-[480px]" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Upload emoji</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <div class="flex items-center gap-4">
          <span class="flex size-20 shrink-0 items-center justify-center rounded-[20px] bg-tile">
            <img v-if="preview" :src="preview" alt="" class="size-14 object-contain" />
          </span>
          <div class="flex min-w-0 flex-col items-start gap-1">
            <input
              ref="fileEl"
              type="file"
              accept="image/png,image/jpeg,image/gif,image/webp"
              class="sr-only"
              @change="pick"
            />
            <button type="button" :class="secondaryButton" @click="fileEl?.click()">
              {{ file ? 'Choose another image' : 'Choose an image' }}
            </button>
            <span class="text-small text-mute">
              PNG, JPG, GIF or WebP, up to {{ formatBytes(maxSize) }}. Square works best.
            </span>
            <span v-if="errors.file" class="text-small text-like" role="alert">{{ errors.file }}</span>
          </div>
        </div>
        <FormField label="Shortcode" for="emoji-shortcode" :error="errors.shortcode">
          <input
            id="emoji-shortcode"
            v-model="shortcode"
            type="text"
            autocomplete="off"
            spellcheck="false"
            maxlength="62"
            placeholder="film_camera"
            :class="inputClass"
          />
        </FormField>
        <p class="-mt-2 text-small text-mute">
          People type :{{ shortcode.replace(/:/g, '') || 'shortcode' }}: to use it. Letters, numbers and underscores.
        </p>
        <FormField label="Category" for="emoji-category">
          <input
            id="emoji-category"
            v-model="category"
            type="text"
            list="emoji-upload-categories"
            maxlength="60"
            placeholder="Optional"
            :class="inputClass"
          />
          <datalist id="emoji-upload-categories">
            <option v-for="item in categories" :key="item.id" :value="item.name" />
          </datalist>
        </FormField>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!ready">
          {{ upload.isPending.value ? 'Uploading' : 'Upload' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
