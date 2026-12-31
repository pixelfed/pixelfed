<script setup lang="ts">
import { useMutation } from '@tanstack/vue-query'
import { isAxiosError } from 'axios'
import { computed, ref } from 'vue'
import { KIT_REPORT_NOTE_LIMIT, KIT_REPORT_TYPES, reportStarterKit, type KitReportType } from '@/api/starterKits'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import KitFaces from '@/components/KitFaces.vue'
import ModalShell from '@/components/ModalShell.vue'
import type { StarterKitFace } from '@/types/pixelfed'
import { textareaClass } from '@/utils/form'
import type { IconName } from '@/utils/ionicons'
import { pluralize } from '@/utils/format'

const props = defineProps<{
  kitId: string
  name: string
  owner: string
  count: number
  faces: StarterKitFace[]
}>()

const emit = defineEmits<{
  close: []
}>()

interface Outcome {
  heading: string
  title: string
  body: string
  icon: IconName
}

const reason = ref<KitReportType | null>(null)
const note = ref('')

const report = useMutation({
  mutationFn: () => reportStarterKit(props.kitId, reason.value as KitReportType, note.value.trim()),
})

const tooLong = computed(() => note.value.length > KIT_REPORT_NOTE_LIMIT)
const canSend = computed(() => !!reason.value && !tooLong.value && !report.isPending.value)
const status = computed(() => (isAxiosError(report.error.value) ? (report.error.value.response?.status ?? 0) : 0))

const outcome = computed<Outcome | null>(() => {
  if (report.isSuccess.value) {
    return {
      heading: 'Report sent',
      title: 'Thanks for letting us know',
      body: 'The moderators will review this starter kit.',
      icon: 'checkmark-circle',
    }
  }
  if (status.value === 409) {
    return {
      heading: 'Already reported',
      title: 'You already reported this starter kit',
      body: 'The moderators have your earlier report, so there is nothing more to send.',
      icon: 'alert-circle-outline',
    }
  }
  if (status.value === 404) {
    return {
      heading: 'Report not sent',
      title: 'This starter kit is no longer available',
      body: 'It may have been removed, so there is nothing to report.',
      icon: 'alert-circle-outline',
    }
  }
  return null
})

const failure = computed(() => {
  if (!report.isError.value || outcome.value) {
    return ''
  }
  if (status.value === 429) {
    return 'You have sent a lot of reports. Try again later.'
  }
  if (status.value === 422) {
    return 'Choose a reason and try again.'
  }
  return 'The report did not send. Try again.'
})

function submit() {
  if (canSend.value) {
    report.mutate()
  }
}

const primary =
  'inline-flex h-touch items-center justify-center rounded-full bg-primary px-7 text-[15px] font-semibold text-on-primary disabled:opacity-40'
</script>

<template>
  <ModalShell label="Report starter kit" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" data-kit-report>
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ outcome ? outcome.heading : 'Report starter kit' }}</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div
        v-if="outcome"
        class="flex flex-col items-center gap-4 px-7 py-10 text-center"
        :role="report.isSuccess.value ? 'status' : 'alert'"
      >
        <AppIcon :name="outcome.icon" :size="48" />
        <div class="flex flex-col gap-1">
          <p class="font-display text-title text-balance">{{ outcome.title }}</p>
          <p v-if="outcome.body" class="text-pretty text-mute">{{ outcome.body }}</p>
        </div>
        <button type="button" :class="primary" @click="emit('close')">Done</button>
      </div>

      <form v-else class="flex min-h-0 flex-col" @submit.prevent="submit">
        <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
          <div class="flex items-center gap-3 rounded-[14px] bg-tile p-3">
            <KitFaces v-if="faces.length" :faces="faces.slice(0, 3)" :size="26" />
            <p class="flex min-w-0 flex-1 flex-col leading-[1.3]">
              <span class="truncate font-semibold">
                <bdi>{{ name }}</bdi>
              </span>
              <span class="truncate text-small text-mute">
                Starter kit by @{{ owner }} · {{ pluralize(count, 'person', 'people') }}
              </span>
            </p>
          </div>

          <fieldset class="flex flex-col">
            <legend class="pb-2 text-small font-semibold text-mute">Why are you reporting this starter kit?</legend>
            <label
              v-for="option in KIT_REPORT_TYPES"
              :key="option.value"
              class="-mx-3 flex min-h-12 cursor-pointer items-center gap-3 rounded-xl px-3 text-[15px] hover:bg-tile has-[:focus-visible]:bg-tile"
            >
              <input
                v-model="reason"
                type="radio"
                name="kit-report-reason"
                :value="option.value"
                class="peer sr-only"
              />
              <span class="flex-1">{{ option.label }}</span>
              <span
                aria-hidden="true"
                class="flex size-[22px] shrink-0 items-center justify-center rounded-full border-[1.5px] border-edge peer-checked:border-primary peer-checked:bg-primary peer-checked:text-on-primary"
              >
                <AppIcon v-if="reason === option.value" name="checkmark" :size="14" />
              </span>
            </label>
          </fieldset>

          <div class="flex flex-col gap-1.5">
            <label for="kit-report-note" class="text-small font-semibold text-mute">Details (optional)</label>
            <textarea
              id="kit-report-note"
              v-model="note"
              rows="3"
              placeholder="Anything the moderators should know"
              :class="textareaClass"
            />
            <span class="self-end text-caption" :class="tooLong ? 'text-like' : 'text-mute'">
              {{ note.length }} / {{ KIT_REPORT_NOTE_LIMIT }}
            </span>
          </div>
        </div>

        <footer class="flex shrink-0 items-center justify-end gap-4 border-t border-line px-7 py-3.5">
          <span v-if="failure" class="mr-auto text-caption text-like" role="alert">{{ failure }}</span>
          <button type="submit" :class="primary" :disabled="!canSend">
            {{ report.isPending.value ? 'Sending' : 'Send report' }}
          </button>
        </footer>
      </form>
    </div>
  </ModalShell>
</template>
