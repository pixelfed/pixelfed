<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useUploadEmoji } from '@/composables/useAdminContent'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { AdminEmoji, EmojiCategory, EmojiLimits } from '@/types/admin'
import { emojiBytes } from '@/utils/emoji'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'

const props = defineProps<{
  categories: EmojiCategory[]
  limits: EmojiLimits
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
const size = ref<{ width: number; height: number } | null>(null)
const shrink = ref(props.limits.shrink)

const validName = computed(() => /^:?[a-zA-Z0-9_]{2,60}:?$/.test(shortcode.value.trim()))
const ready = computed(() => !!file.value && validName.value && !upload.isPending.value)
const bytes = computed(() => file.value?.size ?? 0)
const overLimit = computed(() => bytes.value > props.limits.limit)
const overCeiling = computed(() => bytes.value > props.limits.ceiling)
const info = computed(() => {
  if (!file.value) {
    return ''
  }
  const type = file.value.type.replace('image/', '').toUpperCase()
  return [emojiBytes(bytes.value), size.value ? `${size.value.width} × ${size.value.height}` : null, type]
    .filter(Boolean)
    .join(' · ')
})
const keepHint = computed(() => {
  if (overCeiling.value) {
    return `Over ${emojiBytes(props.limits.ceiling)}, the most this server keeps`
  }
  if (overLimit.value) {
    return `${emojiBytes(bytes.value)}, over the ${emojiBytes(props.limits.limit)} limit. Staff can keep it.`
  }
  return size.value
    ? `${emojiBytes(bytes.value)}, ${size.value.width} × ${size.value.height}, as you picked it`
    : 'As you picked it'
})
const choices = computed(() => [
  {
    key: true,
    label: 'Shrink it',
    hint: `Fits in ${props.limits.shrink_size} × ${props.limits.shrink_size}, ${props.limits.webp_local ? 'saved as WebP' : 'recompressed'}. Usually 10 to 40 KB.`,
    disabled: false,
  },
  { key: false, label: 'Keep the original', hint: keepHint.value, disabled: overCeiling.value },
])

function measure(chosen: File, url: string) {
  size.value = null
  const image = new Image()
  image.onload = () => {
    if (file.value === chosen) {
      size.value = { width: image.naturalWidth, height: image.naturalHeight }
    }
  }
  image.src = url
}

function pick(event: Event) {
  const input = event.target as HTMLInputElement
  const chosen = input.files?.[0] ?? null
  input.value = ''
  errors.value = {}
  error.value = ''
  if (!chosen) {
    return
  }
  if (chosen.size > props.limits.intake) {
    errors.value = {
      file: `That image is ${emojiBytes(chosen.size)}. The most you can upload is ${emojiBytes(props.limits.intake)}.`,
    }
    return
  }
  if (preview.value) {
    URL.revokeObjectURL(preview.value)
  }
  file.value = chosen
  preview.value = URL.createObjectURL(chosen)
  measure(chosen, preview.value)
  shrink.value = chosen.size > props.limits.ceiling ? true : chosen.size > props.limits.limit || props.limits.shrink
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
    {
      shortcode: shortcode.value.trim(),
      category: category.value.trim(),
      file: file.value,
      shrink: shrink.value || overCeiling.value,
    },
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
            <span v-if="info" class="text-small text-mute" data-emoji-file-info>{{ info }}</span>
            <span v-else class="text-small text-mute">PNG, JPG, GIF or WebP. Square works best.</span>
            <span v-if="errors.file" class="text-small text-like" role="alert">{{ errors.file }}</span>
          </div>
        </div>
        <div
          v-if="file && (overLimit || overCeiling)"
          class="flex items-start gap-2.5 rounded-[14px] bg-tile px-3.5 py-3 text-small"
          role="status"
          data-emoji-over-limit
        >
          <AppIcon name="warning-outline" :size="18" class="mt-px shrink-0 text-like" />
          <span v-if="overCeiling">
            <b class="font-semibold">{{ emojiBytes(bytes) }} is over {{ emojiBytes(limits.ceiling) }}</b>
            , the most this server keeps, so it will be shrunk.
          </span>
          <span v-else>
            <b class="font-semibold">{{ emojiBytes(bytes) }} is over the {{ emojiBytes(limits.limit) }} limit.</b>
            Shrink it, or keep the original.
          </span>
        </div>
        <fieldset v-if="file" class="m-0 flex flex-col gap-2 border-0 p-0">
          <legend class="mb-2 font-semibold">Size</legend>
          <label
            v-for="choice in choices"
            :key="String(choice.key)"
            class="flex items-start gap-3 rounded-[14px] px-3.5 py-3"
            :class="[
              shrink === choice.key && !choice.disabled
                ? 'shadow-[inset_0_0_0_1.5px_var(--color-ink)]'
                : 'shadow-[inset_0_0_0_1px_var(--color-edge)]',
              choice.disabled ? 'cursor-not-allowed opacity-45' : 'cursor-pointer',
            ]"
          >
            <input
              v-model="shrink"
              type="radio"
              name="emoji-size"
              :value="choice.key"
              :disabled="choice.disabled"
              class="mt-0.5 size-5 shrink-0 accent-[var(--color-ink)]"
            />
            <span class="flex flex-col gap-0.5">
              <span class="font-semibold">{{ choice.label }}</span>
              <span class="text-small text-mute">{{ choice.hint }}</span>
            </span>
          </label>
        </fieldset>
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
