<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useImportSignupRules } from '@/composables/useAdminSignups'
import { getErrorMessage } from '@/lib/http'
import type { SignupExpiry, SignupImportResult, SignupRuleType } from '@/types/admin'
import { RULE_TYPE_LABELS, SIGNUP_EXPIRY_OPTIONS } from '@/utils/admin'
import { inputClass, primaryButton, secondaryButton, selectClass, textareaClass, textButton } from '@/utils/form'
import { formatBytes, formatCount } from '@/utils/format'

const MAX_BYTES = 2_000_000

const props = defineProps<{
  types: SignupRuleType[]
}>()

const emit = defineEmits<{
  close: []
  imported: [count: number]
}>()

const { t } = useI18n()
const run = useImportSignupRules()

const contents = ref('')
const fileName = ref('')
const picked = ref<SignupRuleType[]>([...props.types])
const expires = ref<SignupExpiry | 'file'>('file')
const note = ref('')
const preview = ref<SignupImportResult | null>(null)
const error = ref('')
const fileEl = ref<HTMLInputElement | null>(null)

const ready = computed(() => contents.value.trim() !== '' && picked.value.length > 0)
const format = computed(() => {
  const name = fileName.value.toLowerCase()
  return name.endsWith('.csv') ? 'csv' : name.endsWith('.json') ? 'json' : null
})

const previewLine = computed(() => {
  const p = preview.value
  if (!p) {
    return ''
  }
  const parts = [t('webui.admin.signup_import_modal.preview_added', { count: formatCount(p.added) }, p.added)]
  if (p.existing) {
    parts.push(t('webui.admin.signup_import_modal.preview_existing', { count: formatCount(p.existing) }))
  }
  if (p.expired) {
    parts.push(t('webui.admin.signup_import_modal.preview_expired', { count: formatCount(p.expired) }))
  }
  if (p.filtered) {
    parts.push(t('webui.admin.signup_import_modal.preview_filtered', { count: formatCount(p.filtered) }))
  }
  return t('webui.admin.signup_import_modal.preview_line', { parts: parts.join(', ') })
})

watch([contents, picked, expires, note], () => {
  preview.value = null
})

function toggleType(type: SignupRuleType) {
  picked.value = picked.value.includes(type) ? picked.value.filter((item) => item !== type) : [...picked.value, type]
}

async function pickFile(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) {
    return
  }
  error.value = ''
  if (file.size > MAX_BYTES) {
    error.value = t('webui.admin.signup_import_modal.too_large', {
      size: formatBytes(file.size),
      limit: formatBytes(MAX_BYTES),
    })
    return
  }
  fileName.value = file.name
  contents.value = await file.text()
}

function submit(dryRun: boolean) {
  if (!ready.value || run.isPending.value) {
    return
  }
  error.value = ''
  run.mutate(
    {
      contents: contents.value,
      format: format.value,
      types: picked.value,
      expires: expires.value,
      note: note.value.trim(),
      dry_run: dryRun,
    },
    {
      onSuccess: (result) => {
        if (result.dry_run) {
          preview.value = result
          return
        }
        emit('imported', result.added)
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.signup_import_modal.import_failed'))
      },
    },
  )
}
</script>

<template>
  <ModalShell :label="t('webui.admin.signup_import_modal.title')" panel="w-full max-w-[600px]" @close="emit('close')">
    <form
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      @submit.prevent="submit(!preview)"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.signup_import_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-body text-ink-soft">
          {{ t('webui.admin.signup_import_modal.intro') }}
        </p>
        <div class="flex flex-wrap items-center gap-3">
          <input
            ref="fileEl"
            type="file"
            accept=".json,.csv,application/json,text/csv"
            class="sr-only"
            @change="pickFile"
          />
          <button type="button" :class="secondaryButton" @click="fileEl?.click()">
            {{ t('webui.admin.signup_import_modal.choose_file') }}
          </button>
          <span class="min-w-0 flex-1 truncate text-small text-mute">
            {{ fileName || t('webui.admin.signup_import_modal.no_file') }}
          </span>
        </div>
        <FormField :label="t('webui.admin.signup_import_modal.paste_label')" for="import-contents">
          <textarea
            id="import-contents"
            v-model="contents"
            rows="5"
            spellcheck="false"
            :class="textareaClass"
            class="resize-y font-mono text-[13px]"
            @input="fileName = ''"
          />
        </FormField>
        <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
          <legend class="mb-2 text-body font-semibold">{{ t('webui.admin.signup_import_modal.types_legend') }}</legend>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="type in types"
              :key="type"
              type="button"
              :aria-pressed="picked.includes(type)"
              class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
              :class="picked.includes(type) ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
              @click="toggleType(type)"
            >
              {{ RULE_TYPE_LABELS[type] }}
            </button>
          </div>
        </fieldset>
        <div class="grid gap-3 sm:grid-cols-2">
          <FormField :label="t('webui.admin.signup_import_modal.ends_label')" for="import-expires">
            <select id="import-expires" v-model="expires" :class="selectClass">
              <option value="file">{{ t('webui.admin.signup_import_modal.expires_file') }}</option>
              <option v-for="option in SIGNUP_EXPIRY_OPTIONS" :key="option.key" :value="option.key">
                {{ option.label }}
              </option>
            </select>
          </FormField>
          <FormField :label="t('webui.admin.signup_import_modal.note_label')" for="import-note">
            <input
              id="import-note"
              v-model="note"
              type="text"
              maxlength="490"
              :placeholder="t('webui.admin.signup_import_modal.note_placeholder')"
              :class="inputClass"
            />
          </FormField>
        </div>
        <div v-if="preview" role="status" class="flex flex-col gap-2 rounded-[18px] bg-tile px-[18px] py-3.5">
          <span class="font-semibold">{{ previewLine }}</span>
          <template v-if="preview.broad.length">
            <span class="text-small font-semibold">{{ t('webui.admin.signup_import_modal.broad') }}</span>
            <ul class="m-0 list-none p-0 font-mono text-[13px] break-words">
              <li v-for="line in preview.broad" :key="line">{{ line }}</li>
            </ul>
          </template>
          <template v-if="preview.invalid.length">
            <span class="text-small font-semibold">
              {{
                t(
                  'webui.admin.signup_import_modal.invalid',
                  { count: formatCount(preview.invalid.length) },
                  preview.invalid.length,
                )
              }}
            </span>
            <ul class="m-0 list-none p-0 font-mono text-[13px] break-words text-mute">
              <li v-for="line in preview.invalid" :key="line">{{ line }}</li>
            </ul>
          </template>
          <button v-if="preview.added" type="button" :class="textButton" class="self-start" @click="preview = null">
            {{ t('webui.admin.signup_import_modal.change_options') }}
          </button>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button
          type="submit"
          :class="primaryButton"
          :disabled="!ready || run.isPending.value || (!!preview && !preview.added)"
        >
          {{
            run.isPending.value
              ? preview
                ? t('webui.admin.signup_import_modal.importing')
                : t('webui.common.checking')
              : preview
                ? t(
                    'webui.admin.signup_import_modal.import_rules',
                    { count: formatCount(preview.added) },
                    preview.added,
                  )
                : t('webui.common.preview')
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
