<script setup lang="ts">
import { computed, ref } from 'vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useCreateGroupReport } from '@/composables/useGroupAdmin'
import { useGroup } from '@/composables/useGroups'
import { getErrorMessage } from '@/lib/http'
import type { GroupReportReason } from '@/types/groups'
import { primaryButton, textareaClass } from '@/utils/form'
import { GROUP_REPORT_NOTE_MAX, REPORT_REASONS } from '@/utils/groups'

const props = defineProps<{
  groupId: string
  itemType: 'post' | 'comment'
  itemId: string
}>()

const emit = defineEmits<{
  close: []
}>()

const group = useGroup(() => props.groupId)
const report = useCreateGroupReport(() => props.groupId)
const reason = ref<GroupReportReason | null>(null)
const note = ref('')
const sentTo = ref<string | null>(null)
const done = ref(false)

const host = computed(() => group.data.value?.remote?.host ?? null)
const where = computed(() =>
  host.value
    ? `This group is on ${host.value}. Reports go to its admins and moderators there, and they can see the report came from you.`
    : "Reports go to this group's admins and moderators, not the server admins.",
)
const thanks = computed(() =>
  sentTo.value
    ? `Thanks for letting us know. We sent your report to this group's admins and moderators on ${sentTo.value}.`
    : 'Thanks for letting us know. The admins and moderators of this group will take a look.',
)

function submit() {
  if (!reason.value || report.isPending.value) {
    return
  }
  report.mutate(
    { itemType: props.itemType, itemId: props.itemId, reason: reason.value, note: note.value },
    {
      onSuccess: (result) => {
        sentTo.value = result.forwarded_to ?? null
        done.value = true
      },
    },
  )
}
</script>

<template>
  <ModalShell :label="`Report ${itemType}`" @close="emit('close')">
    <div class="flex max-h-[85vh] w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex items-center gap-3 border-b border-line py-3 pr-3 pl-7">
        <h2 class="flex-1 font-display text-title-sm">Report {{ itemType }}</h2>
        <IconButton icon="close" label="Close" :size="22" @click="emit('close')" />
      </header>

      <div v-if="done" class="flex flex-col gap-4 p-7">
        <p class="text-[15px] text-pretty" data-group-report-thanks>{{ thanks }}</p>
        <button type="button" :class="[primaryButton, 'self-end']" @click="emit('close')">Done</button>
      </div>

      <form v-else class="flex min-h-0 flex-col" @submit.prevent="submit">
        <div class="flex min-h-0 flex-col overflow-y-auto px-4 py-3">
          <fieldset class="flex flex-col">
            <legend class="sr-only">Why are you reporting this?</legend>
            <p class="px-3 pb-2 text-small text-pretty text-mute" data-group-report-where>{{ where }}</p>
            <label
              v-for="option in REPORT_REASONS"
              :key="option.value"
              class="flex min-h-14 cursor-pointer items-center gap-3 rounded-2xl px-3 py-2 hover:bg-tile has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ink"
            >
              <input v-model="reason" type="radio" name="report-reason" :value="option.value" class="sr-only" />
              <span
                aria-hidden="true"
                class="size-5 shrink-0 rounded-full"
                :class="reason === option.value ? 'border-[6px] border-primary' : 'border-[1.5px] border-edge'"
              />
              <span class="flex min-w-0 flex-col leading-[1.3]">
                <span class="font-semibold">{{ option.label }}</span>
                <span class="text-small text-mute">{{ option.hint }}</span>
              </span>
            </label>
          </fieldset>

          <div class="flex flex-col gap-2 px-3 pt-3 pb-1">
            <div class="flex items-baseline justify-between gap-3">
              <label for="group-report-note" class="text-small font-semibold">Add a note</label>
              <span class="text-caption text-mute">Optional</span>
            </div>
            <textarea
              id="group-report-note"
              v-model="note"
              rows="3"
              :maxlength="GROUP_REPORT_NOTE_MAX"
              placeholder="Anything that helps the moderators understand"
              :class="textareaClass"
              aria-describedby="group-report-note-count"
            />
            <span id="group-report-note-count" class="self-end text-caption text-mute">
              {{ note.length }} / {{ GROUP_REPORT_NOTE_MAX }}
            </span>
          </div>
        </div>

        <footer class="flex items-center gap-3 border-t border-line px-7 py-4">
          <p v-if="report.isError.value" class="flex-1 text-caption text-like" role="alert">
            {{ getErrorMessage(report.error.value) }}
          </p>
          <span v-else class="flex-1" />
          <button type="submit" :class="primaryButton" :disabled="!reason || report.isPending.value">
            {{ report.isPending.value ? 'Sending' : 'Send report' }}
          </button>
        </footer>
      </form>
    </div>
  </ModalShell>
</template>
