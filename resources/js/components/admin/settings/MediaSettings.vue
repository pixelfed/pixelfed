<script setup lang="ts">
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import FormField from '@/components/FormField.vue'
import { inRange, numberProxy, useSettingsForm } from '@/composables/useSettingsForm'
import type { SettingsMedia } from '@/types/admin'
import { inputClass, numberClass } from '@/utils/form'

const CAMERA_MODES: { key: SettingsMedia['camera_details']; label: string; hint: string }[] = [
  { key: 'shown', label: 'Shown', hint: 'Everyone shows camera details unless they hide them.' },
  { key: 'optin', label: 'Opt-in', hint: 'Camera details stay hidden unless someone turns them on.' },
  { key: 'off', label: 'Off', hint: 'Camera details are not read from photos or shown anywhere.' },
]

const FORMATS: Record<string, string> = {
  'image/jpeg': 'JPEG',
  'image/png': 'PNG',
  'image/webp': 'WebP',
  'image/avif': 'AVIF',
  'image/heic': 'HEIC',
  'image/gif': 'GIF',
  'video/mp4': 'MP4',
  'video/mov': 'MOV',
}

const { form, options } = useSettingsForm()

const photoMb = numberProxy(
  () => Math.round(form.value.media.max_photo_size / 100) / 10,
  (value) => (form.value.media.max_photo_size = Math.round(value * 1000)),
)

function toggleFormat(type: string) {
  const types = form.value.media.media_types
  form.value.media.media_types = types.includes(type)
    ? types.filter((item) => item !== type)
    : options.value.media_types.filter((item) => types.includes(item) || item === type)
}
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <div class="grid grid-cols-2 gap-3.5 sm:grid-cols-5">
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Largest photo, MB
        <input
          v-model.number="photoMb"
          type="number"
          min="0.1"
          step="0.1"
          :class="numberClass"
          :aria-invalid="!inRange(form.media.max_photo_size, 100, 1000000)"
        />
      </label>
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Files per post
        <input
          v-model.number="form.media.max_album_length"
          type="number"
          min="1"
          max="20"
          aria-describedby="st-media-files"
          :class="numberClass"
          :aria-invalid="!inRange(form.media.max_album_length, 1, 20)"
        />
      </label>
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Videos per post
        <input
          v-model.number="form.media.max_album_videos"
          type="number"
          min="1"
          max="20"
          aria-describedby="st-media-files"
          :class="numberClass"
          :aria-invalid="!inRange(form.media.max_album_videos, 1, 20)"
        />
      </label>
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Caption length
        <input
          v-model.number="form.media.max_caption_length"
          type="number"
          min="5"
          max="10000"
          :class="numberClass"
          :aria-invalid="!inRange(form.media.max_caption_length, 5, 10000)"
        />
      </label>
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Alt text length
        <input
          v-model.number="form.media.max_altext_length"
          type="number"
          min="5"
          max="40000"
          :class="numberClass"
          :aria-invalid="!inRange(form.media.max_altext_length, 5, 40000)"
        />
      </label>
    </div>
    <p id="st-media-files" class="m-0 text-small text-mute">
      Photos and videos both count as files. More videos need more storage.
    </p>
    <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
      <legend class="mb-2 text-small font-semibold text-mute">Allowed formats</legend>
      <div class="flex flex-wrap gap-1.5">
        <button
          v-for="type in options.media_types"
          :key="type"
          type="button"
          :aria-pressed="form.media.media_types.includes(type)"
          class="inline-flex h-[38px] items-center rounded-full px-4 text-small font-semibold"
          :class="
            form.media.media_types.includes(type)
              ? 'bg-primary text-on-primary'
              : 'border border-edge bg-surface text-ink-soft'
          "
          @click="toggleFormat(type)"
        >
          {{ FORMATS[type] ?? type }}
        </button>
      </div>
    </fieldset>
    <div class="flex flex-col">
      <AdminSwitchRow
        v-model="form.media.optimize_image"
        label="Optimize photos"
        hint="Resize and compress photos when they are uploaded. This also removes location data from the files. Off keeps photos exactly as uploaded."
      >
        <label v-if="form.media.optimize_image" class="mt-2 flex items-center gap-2 text-small font-semibold">
          Quality
          <input
            v-model.number="form.media.image_quality"
            aria-label="Image quality"
            type="number"
            min="1"
            max="100"
            class="h-10 w-[76px] rounded-xl border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums"
            :aria-invalid="!inRange(form.media.image_quality, 1, 100)"
          />
          <span class="font-normal text-mute">out of 100</span>
        </label>
      </AdminSwitchRow>
      <div data-camera-admin class="flex flex-col gap-2 border-t border-line py-3">
        <span class="flex flex-col">
          <span id="st-camera" class="font-semibold">Camera details</span>
          <span class="text-small text-mute">
            Show the camera, lens and settings from photos on posts. People can always hide their own.
          </span>
        </span>
        <div
          role="radiogroup"
          aria-labelledby="st-camera"
          class="flex flex-wrap gap-1 self-start rounded-full bg-surface p-1"
        >
          <button
            v-for="mode in CAMERA_MODES"
            :key="mode.key"
            type="button"
            role="radio"
            :aria-checked="form.media.camera_details === mode.key"
            class="h-10 rounded-full px-4 text-small font-semibold"
            :class="
              form.media.camera_details === mode.key ? 'bg-primary text-on-primary' : 'text-ink-soft hover:bg-tile'
            "
            @click="form.media.camera_details = mode.key"
          >
            {{ mode.label }}
          </button>
        </div>
        <span class="text-small text-mute">
          {{ CAMERA_MODES.find((mode) => mode.key === form?.media.camera_details)?.hint }}
        </span>
      </div>
      <AdminSwitchRow
        v-model="form.media.optimize_video"
        label="Optimize videos"
        hint="Convert uploads that some browsers can’t play, like iPhone HEVC, to H.264"
      />
      <AdminSwitchRow
        v-model="form.media.post_embeds"
        label="Post embeds"
        hint="Let people embed public posts on other websites"
      />
      <AdminSwitchRow
        v-model="form.media.profile_embeds"
        label="Profile embeds"
        hint="Let people embed their profile on other websites"
      />
      <AdminSwitchRow
        v-model="form.media.gifs"
        label="GIFs and stickers"
        hint="Let people add GIFs from KLIPY to comments, group posts, messages and story replies"
        data-klipy-admin
      />
      <div v-if="form.media.gifs" class="flex flex-col gap-2 pb-3">
        <FormField label="KLIPY API key" for="st-klipy-key">
          <input
            id="st-klipy-key"
            v-model="form.media.klipy_key"
            autocomplete="off"
            spellcheck="false"
            placeholder="Paste your key"
            :class="inputClass"
          />
        </FormField>
        <span class="text-small text-mute">
          <template v-if="!form.media.klipy_key">GIFs stay hidden until a key is added.</template>
          Get a free key at
          <a
            href="https://partner.klipy.com"
            target="_blank"
            rel="noopener noreferrer"
            class="font-semibold text-ink underline-offset-2 hover:underline"
          >
            partner.klipy.com
          </a>
          . The content rating is set on the key. Ads from KLIPY are never shown.
        </span>
      </div>
    </div>
  </section>
</template>
