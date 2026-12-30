<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRemoveServerBanner, useUploadServerBanner } from '@/composables/useAdminServer'
import { getErrorMessage } from '@/lib/http'
import { LANDING_GRADIENT } from '@/lib/landingLayouts'
import { formatBytes } from '@/utils/format'
import { textButton } from '@/utils/form'

const MAX_BYTES = 5_000_000

const props = defineProps<{ banner: string | null }>()
const emit = defineEmits<{ notice: [message: string] }>()

const upload = useUploadServerBanner()
const remove = useRemoveServerBanner()
const input = ref<HTMLInputElement | null>(null)
const error = ref('')
const broken = ref<string | null>(null)

const busy = computed(() => upload.isPending.value || remove.isPending.value)
const missing = computed(() => !!props.banner && props.banner === broken.value)
const shown = computed(() => (props.banner && !missing.value ? props.banner : null))

function pick(event: Event) {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0]
  target.value = ''
  if (!file) {
    return
  }
  error.value = ''
  if (file.size > MAX_BYTES) {
    error.value = `That image is ${formatBytes(file.size)}. The limit is ${formatBytes(MAX_BYTES)}.`
    return
  }
  upload.mutate(file, {
    onSuccess: () => emit('notice', 'Banner image updated.'),
    onError: (err) => {
      error.value = getErrorMessage(err, 'The banner image could not be uploaded.')
    },
  })
}

function clear() {
  error.value = ''
  remove.mutate(undefined, {
    onSuccess: () => emit('notice', 'Banner image removed.'),
    onError: (err) => {
      error.value = getErrorMessage(err, 'The banner image could not be removed.')
    },
  })
}
</script>

<template>
  <div class="flex flex-col gap-3" data-admin-banner>
    <div class="relative aspect-[3/1] overflow-hidden rounded-[18px] bg-surface">
      <img v-if="shown" :src="shown" alt="" class="size-full object-cover" @error="broken = banner" />
      <div v-else aria-hidden="true" class="size-full" :style="{ background: LANDING_GRADIENT }" />
      <span
        v-if="busy"
        class="absolute inset-0 flex items-center justify-center bg-black/45 text-small font-semibold text-white"
      >
        {{ upload.isPending.value ? 'Uploading' : 'Removing' }}
      </span>
    </div>
    <div class="flex flex-wrap items-center gap-3">
      <span class="flex min-w-[200px] flex-1 flex-col">
        <span class="font-semibold">Banner image</span>
        <span class="text-small text-mute">
          Shown on the landing page, the About page and your directory listing. At least 1500 by 500, JPEG or PNG, up to
          5 MB.
        </span>
        <span v-if="missing" class="text-small text-like">
          The current banner file is missing. Upload a new one or remove it.
        </span>
        <span v-if="error" class="text-small text-like" role="alert">{{ error }}</span>
      </span>
      <input ref="input" type="file" accept="image/jpeg,image/png" class="sr-only" @change="pick" />
      <div class="flex items-center gap-3">
        <button v-if="banner" type="button" :class="textButton" :disabled="busy" @click="clear">Remove</button>
        <button
          type="button"
          class="inline-flex h-10 items-center rounded-full bg-surface px-4 text-small font-semibold hover:bg-hover disabled:opacity-40"
          :disabled="busy"
          @click="input?.click()"
        >
          {{ banner ? 'Change' : 'Upload' }}
        </button>
      </div>
    </div>
  </div>
</template>
