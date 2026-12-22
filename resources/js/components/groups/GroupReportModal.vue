<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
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

const { t } = useI18n()
const report = useCreateGroupReport(() => props.groupId)
const reason = ref<GroupReportReason | null>(null)
const done = ref(false)
const title = computed(() =>
  props.itemType === 'comment'
    ? t('webui.groups.group_report_modal.title_comment')
    : t('webui.groups.group_report_modal.title_post'),
)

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
  <ModalShell :label="title" @close="emit('close')">
    <div class="flex max-h-[85vh] w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex items-center gap-3 border-b border-line py-3 pr-3 pl-7">
        <h2 class="flex-1 font-display text-title-sm">{{ title }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" :size="22" @click="emit('close')" />
      </header>

      <div v-if="done" class="flex flex-col gap-4 p-7">
        <p class="text-[15px] text-pretty">
          {{ t('webui.groups.group_report_modal.thanks') }}
        </p>
        <button type="button" :class="[primaryButton, 'self-end']" @click="emit('close')">
          {{ t('webui.common.done') }}
        </button>
      </div>

      <form v-else class="flex min-h-0 flex-col" @submit.prevent="submit">
        <fieldset class="flex min-h-0 flex-col overflow-y-auto px-4 py-3">
          <legend class="sr-only">{{ t('webui.groups.group_report_modal.legend') }}</legend>
          <p class="px-3 pb-2 text-small text-mute">
            {{ t('webui.groups.group_report_modal.hint') }}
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
              <span class="font-semibold">{{ t(option.label) }}</span>
              <span class="text-small text-mute">{{ t(option.hint) }}</span>
            </span>
          </label>
        </fieldset>

        <footer class="flex items-center gap-3 border-t border-line px-7 py-4">
          <p v-if="report.isError.value" class="flex-1 text-caption text-like" role="alert">
            {{ getErrorMessage(report.error.value) }}
          </p>
          <span v-else class="flex-1" />
          <button type="submit" :class="primaryButton" :disabled="!reason || report.isPending.value">
            {{ report.isPending.value ? t('webui.common.sending') : t('webui.groups.group_report_modal.send') }}
          </button>
        </footer>
      </form>
    </div>
  </ModalShell>
</template>
