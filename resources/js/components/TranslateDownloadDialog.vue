<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import ModalShell from '@/components/ModalShell.vue'
import {
  answerDownload,
  cancelDownload,
  closeDownloadPrompt,
  downloadPrompt,
  retryDownload,
  sourceHost,
  useTranslationConfig,
} from '@/composables/useTranslation'
import { languageName } from '@/lib/languages'
import { formatBytes } from '@/utils/format'

const config = useTranslationConfig()

const name = computed(() => languageName(downloadPrompt.language))
const percent = computed(() =>
  downloadPrompt.total ? Math.min(100, Math.round((downloadPrompt.loaded / downloadPrompt.total) * 100)) : 0,
)
const host = computed(() => sourceHost(downloadPrompt.host, config.data.value?.source ?? 'server'))
const title = computed(() =>
  downloadPrompt.state === 'ask'
    ? `Download ${name.value} translation?`
    : downloadPrompt.state === 'progress'
      ? `Downloading ${name.value}`
      : "Couldn't translate this post",
)

const secondary = 'inline-flex h-10 items-center rounded-full bg-tile px-5 text-[14.5px] font-semibold hover:bg-hover'
const primary = 'inline-flex h-10 items-center rounded-full bg-primary px-5 text-[14.5px] font-semibold text-on-primary'
</script>

<template>
  <ModalShell :label="title" panel="w-full max-w-[420px]" @close="closeDownloadPrompt">
    <div class="flex w-full flex-col gap-3.5 rounded-3xl bg-surface p-[22px]" data-translate-download>
      <template v-if="downloadPrompt.state === 'ask'">
        <h2 class="text-[19px] font-bold">{{ title }}</h2>
        <p class="text-[14.5px] leading-normal text-ink-soft">
          Translating {{ name }} on this device needs a one time download of {{ formatBytes(downloadPrompt.bytes) }}. It
          stays in this browser until you delete it in Settings, Translation.
        </p>
        <div class="flex justify-end gap-2.5 pt-1.5">
          <button type="button" :class="secondary" @click="answerDownload(false)">Not now</button>
          <button type="button" :class="primary" @click="answerDownload(true)">Download</button>
        </div>
      </template>

      <template v-else-if="downloadPrompt.state === 'progress'">
        <h2 class="text-[19px] font-bold">{{ title }}</h2>
        <div
          role="progressbar"
          :aria-valuenow="percent"
          aria-valuemin="0"
          aria-valuemax="100"
          :aria-label="title"
          class="h-2 overflow-hidden rounded-full bg-tile"
        >
          <div class="h-full bg-primary transition-[width] duration-200" :style="{ width: `${percent}%` }" />
        </div>
        <p class="text-[13.5px] text-mute">
          {{ formatBytes(downloadPrompt.loaded) }} of {{ formatBytes(downloadPrompt.total) }} · from {{ host }}
        </p>
        <div class="flex justify-end pt-1.5">
          <button type="button" :class="secondary" @click="cancelDownload()">Cancel</button>
        </div>
      </template>

      <template v-else>
        <h2 class="flex items-center gap-2 text-[17px] font-bold">
          <AppIcon name="alert-circle-outline" :size="20" class="text-like" />
          {{ title }}
        </h2>
        <p class="text-[14.5px] leading-normal text-ink-soft">{{ downloadPrompt.error }}</p>
        <div class="flex justify-end gap-2.5 pt-1.5">
          <button type="button" :class="secondary" @click="closeDownloadPrompt()">Close</button>
          <button type="button" :class="primary" @click="retryDownload()">Try again</button>
        </div>
      </template>
    </div>
  </ModalShell>
</template>
