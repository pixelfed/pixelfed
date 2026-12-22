<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useRestrictServer } from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { ServerDetail } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton, textareaClass } from '@/utils/form'

const props = withDefaults(
  defineProps<{
    domain?: string
  }>(),
  {
    domain: '',
  },
)

const emit = defineEmits<{
  close: []
  saved: [server: ServerDetail]
}>()

const { t } = useI18n()
const save = useRestrictServer()

const domain = ref(props.domain)
const level = ref<'block' | 'limit'>('block')
const unlisted = ref(true)
const sensitive = ref(false)
const notes = ref('')
const error = ref('')

const cleanDomain = computed(() =>
  domain.value
    .trim()
    .toLowerCase()
    .replace(/^[a-z]+:\/\//, '')
    .split('/')[0]
    .replace(/^\*\./, ''),
)
const domainValid = computed(() => /^[a-z0-9-]+(\.[a-z0-9-]+)+$/.test(cleanDomain.value))
const ready = computed(() => domainValid.value && (level.value === 'block' || unlisted.value || sensitive.value))

const LEVELS = computed(() => [
  {
    key: 'block' as const,
    label: t('webui.common.block'),
    hint: t('webui.admin.server_block_modal.level_block_hint'),
  },
  {
    key: 'limit' as const,
    label: t('webui.admin.server_block_modal.level_limit'),
    hint: t('webui.admin.server_block_modal.level_limit_hint'),
  },
])

function submit() {
  if (!ready.value || save.isPending.value) {
    return
  }
  error.value = ''
  save.mutate(
    {
      domain: cleanDomain.value,
      blocked: level.value === 'block',
      unlisted: level.value === 'limit' && unlisted.value,
      sensitive: level.value === 'limit' && sensitive.value,
      notes: notes.value.trim() || null,
    },
    {
      onSuccess: (server) => emit('saved', server),
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.server_block_modal.save_failed'))
      },
    },
  )
}
</script>

<template>
  <ModalShell :label="t('webui.admin.server_block_modal.title')" panel="w-full max-w-[520px]" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.server_block_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <FormField
          :label="t('webui.admin.server_block_modal.domain_label')"
          for="block-domain"
          :error="domain.trim() && !domainValid ? t('webui.admin.server_block_modal.domain_invalid') : ''"
        >
          <input
            id="block-domain"
            v-model="domain"
            type="text"
            inputmode="url"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            placeholder="example.com"
            :class="inputClass"
          />
        </FormField>
        <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
          <legend class="mb-2 text-small font-semibold text-mute">
            {{ t('webui.admin.server_block_modal.legend') }}
          </legend>
          <label
            v-for="option in LEVELS"
            :key="option.key"
            class="flex cursor-pointer items-start gap-3 rounded-[18px] border px-4 py-3"
            :class="level === option.key ? 'border-ink' : 'border-edge'"
          >
            <input v-model="level" type="radio" name="block-level" :value="option.key" class="mt-1 accent-ink" />
            <span class="flex flex-col">
              <span class="font-semibold">{{ option.label }}</span>
              <span class="text-small text-mute">{{ option.hint }}</span>
            </span>
          </label>
        </fieldset>
        <div v-if="level === 'limit'" class="flex flex-col gap-2 pl-1">
          <label class="flex items-start gap-3">
            <input v-model="unlisted" type="checkbox" class="mt-1 accent-ink" />
            <span class="flex flex-col">
              <span class="font-semibold">{{ t('webui.admin.server_block_modal.unlisted_label') }}</span>
              <span class="text-small text-mute">{{ t('webui.admin.server_block_modal.unlisted_hint') }}</span>
            </span>
          </label>
          <label class="flex items-start gap-3">
            <input v-model="sensitive" type="checkbox" class="mt-1 accent-ink" />
            <span class="flex flex-col">
              <span class="font-semibold">{{ t('webui.admin.server_block_modal.sensitive_label') }}</span>
              <span class="text-small text-mute">{{ t('webui.admin.server_block_modal.sensitive_hint') }}</span>
            </span>
          </label>
        </div>
        <FormField
          :label="t('webui.admin.server_block_modal.note_label')"
          for="block-notes"
          :count="notes.length"
          :max="500"
        >
          <textarea
            id="block-notes"
            v-model="notes"
            rows="3"
            maxlength="500"
            :placeholder="t('webui.admin.server_block_modal.note_placeholder')"
            :class="textareaClass"
          />
        </FormField>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="submit" :class="primaryButton" :disabled="!ready || save.isPending.value">
          {{
            save.isPending.value
              ? t('webui.common.saving')
              : level === 'block'
                ? t('webui.common.block')
                : t('webui.admin.server_block_modal.level_limit')
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
