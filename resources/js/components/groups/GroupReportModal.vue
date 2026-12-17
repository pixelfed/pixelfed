<script setup lang="ts">
import { ref } from 'vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useCreateGroupReport } from '@/composables/useGroupAdmin'
import { getErrorMessage } from '@/lib/http'
import type { GroupReportReason } from '@/types/groups'
import { primaryButton } from '@/utils/form'
import { REPORT_REASONS } from '@/utils/groups'

const props = defineProps<{
  groupId: string
  itemType: 'post' | 'comment'
  itemId: string
}>()

const emit = defineEmits<{
  close: []
}>()

const report = useCreateGroupReport(() => props.groupId)
const reason = ref<GroupReportReason | null>(null)
const done = ref(false)

function submit() {
  if (!reason.value || report.isPending.value) {
    return
  }
  report.mutate(
    { itemType: props.itemType, itemId: props.itemId, reason: reason.value },
    {
      onSuccess: () => {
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
        <p class="text-[15px] text-pretty">
          Thanks for letting us know. The admins and moderators of this group will take a look.
        </p>
        <button type="button" :class="[primaryButton, 'self-end']" @click="emit('close')">Done</button>
      </div>

      <form v-else class="flex min-h-0 flex-col" @submit.prevent="submit">
        <fieldset class="flex min-h-0 flex-col overflow-y-auto px-4 py-3">
          <legend class="sr-only">Why are you reporting this?</legend>
          <p class="px-3 pb-2 text-small text-mute">
            Reports go to this group's admins and moderators, not the server admins.
          </p>
          <label
            v-for="option in REPORT_REASONS"
            :key="option.value"
            class="flex min-h-14 cursor-pointer items-center gap-3 rounded-2xl px-3 py-2 hover:bg-tile has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ink"
          >
            <input v-model="reason" type="radio" name="report-reason" :value="option.value" class="sr-only" />
            <span
              aria-hidden="true"
              class="size-5 shrink-0 rounded-full"
              :class="reason === option.value ? 'border-[6px] border-ink' : 'border-[1.5px] border-edge'"
            />
            <span class="flex min-w-0 flex-col leading-[1.3]">
              <span class="font-semibold">{{ option.label }}</span>
              <span class="text-small text-mute">{{ option.hint }}</span>
            </span>
          </label>
        </fieldset>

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
