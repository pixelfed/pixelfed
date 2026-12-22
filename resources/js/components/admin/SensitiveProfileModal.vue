<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import SensitiveLabelsFields from '@/components/admin/SensitiveLabelsFields.vue'
import { useUserSensitiveProfile } from '@/composables/useAdminPeople'
import { useRemoteSensitiveProfile } from '@/composables/useAdminTools'
import { getErrorMessage } from '@/lib/http'
import type { SensitiveLabel, SensitiveProfileLabels } from '@/types/pixelfed'
import { dangerButton, primaryButton, secondaryButton } from '@/utils/form'
import { sameSensitiveLabels } from '@/utils/sensitiveProfile'

const props = defineProps<{
  target: { kind: 'local' | 'remote'; id: string; acct: string; labels: SensitiveProfileLabels | null }
}>()

const emit = defineEmits<{
  close: []
  saved: [message: string]
}>()

const { t } = useI18n()
const local = useUserSensitiveProfile()
const remote = useRemoteSensitiveProfile()
const save = props.target.kind === 'remote' ? remote : local

const current = computed(() => props.target.labels)
const labels = ref<SensitiveLabel[]>([...(current.value?.labels ?? [])])
const note = ref(current.value?.note ?? '')
const error = ref('')
const confirmingRemove = ref(false)

const title = computed(() =>
  current.value
    ? t('webui.admin.sensitive_profile_modal.title_edit')
    : t('webui.admin.sensitive_profile_modal.title_add'),
)
const cleanNote = computed(() => (labels.value.includes('other') ? note.value.trim() : ''))
const missing = computed(() => {
  if (labels.value.length === 0) {
    return t('webui.admin.sensitive_profile_modal.labels_missing')
  }
  return labels.value.includes('other') && !cleanNote.value
    ? t('webui.admin.sensitive_profile_modal.other_missing')
    : ''
})
const dirty = computed(() => {
  const value = current.value
  if (!value) {
    return true
  }
  return !sameSensitiveLabels(labels.value, value.labels) || (value.note ?? '') !== cleanNote.value
})
const ready = computed(() => !missing.value && dirty.value && !save.isPending.value)

function submit() {
  if (!ready.value) {
    return
  }
  error.value = ''
  save.mutate(
    { id: props.target.id, input: { labels: labels.value, note: cleanNote.value || null } },
    {
      onSuccess: () =>
        emit('saved', t('webui.admin.sensitive_profile_modal.marked_notice', { name: props.target.acct })),
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.sensitive_profile_modal.save_failed'))
      },
    },
  )
}

function remove() {
  if (save.isPending.value) {
    return
  }
  error.value = ''
  save.mutate(
    { id: props.target.id, input: null },
    {
      onSuccess: () =>
        emit('saved', t('webui.admin.sensitive_profile_modal.unmarked_notice', { name: props.target.acct })),
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.sensitive_profile_modal.remove_failed'))
      },
    },
  )
}
</script>

<template>
  <ModalShell :label="title" panel="w-full max-w-[520px]" @close="emit('close')">
    <form
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      data-sensitive-profile-modal
      @submit.prevent="submit"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ title }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="text-small text-ink-soft">
          {{ t('webui.admin.sensitive_profile_modal.intro', { name: target.acct }) }}
        </p>
        <SensitiveLabelsFields v-model:labels="labels" v-model:note="note" id-prefix="user-labels" />
        <div v-if="current" class="flex flex-wrap items-center gap-3 border-t border-line pt-3">
          <template v-if="confirmingRemove">
            <span class="flex-1 text-small text-ink-soft">
              {{ t('webui.admin.sensitive_profile_modal.remove_confirm') }}
            </span>
            <button type="button" :class="secondaryButton" @click="confirmingRemove = false">
              {{ t('webui.admin.sensitive_profile_modal.keep') }}
            </button>
            <button type="button" :class="dangerButton" :disabled="save.isPending.value" @click="remove">
              {{ save.isPending.value ? t('webui.common.removing') : t('webui.common.remove') }}
            </button>
          </template>
          <button
            v-else
            type="button"
            class="inline-flex min-h-touch items-center text-small font-semibold text-like"
            @click="confirmingRemove = true"
          >
            {{ t('webui.admin.sensitive_profile_modal.remove_label') }}
          </button>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <span v-else-if="missing" class="mr-auto text-caption text-mute">{{ missing }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="submit" :class="primaryButton" :disabled="!ready">
          {{ save.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
