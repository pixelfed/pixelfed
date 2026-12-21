<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useBlocklistImport, useBlocklistPreview } from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { BlocklistEntry, BlocklistImportResult, BlocklistPreview } from '@/types/admin'
import { primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatBytes, formatCount } from '@/utils/format'

const MAX_BYTES = 4_000_000
const SHOWN = 8

const FORMAT_KEYS: Record<BlocklistPreview['format'], string> = {
  pixelfed: 'webui.admin.blocklist_import_modal.format_pixelfed',
  mastodon: 'webui.admin.blocklist_import_modal.format_mastodon',
  list: 'webui.admin.blocklist_import_modal.format_list',
}

const emit = defineEmits<{
  close: []
  imported: [result: BlocklistImportResult]
}>()

const { t } = useI18n()
const check = useBlocklistPreview()
const run = useBlocklistImport()

const text = ref('')
const file = ref<File | null>(null)
const preview = ref<BlocklistPreview | null>(null)
const error = ref('')
const fileEl = ref<HTMLInputElement | null>(null)

const ready = computed(() => !!file.value || text.value.trim() !== '')
const changes = computed(() => preview.value?.entries.filter((entry) => entry.status !== 'same') ?? [])
const pending = computed(() => check.isPending.value || run.isPending.value)

watch(text, () => {
  preview.value = null
})

function describe(entry: BlocklistEntry): string {
  if (entry.blocked) {
    return t('webui.common.block')
  }
  if (entry.unlisted && entry.sensitive) {
    return t('webui.admin.blocklist_import_modal.hide_and_mark')
  }
  if (entry.unlisted) {
    return t('webui.admin.blocklist_import_modal.hide_public')
  }
  return entry.sensitive ? t('webui.admin.blocklist_import_modal.mark_sensitive') : ''
}

function pickFile(event: Event) {
  const input = event.target as HTMLInputElement
  const chosen = input.files?.[0]
  input.value = ''
  if (!chosen) {
    return
  }
  error.value = ''
  preview.value = null
  if (chosen.size > MAX_BYTES) {
    error.value = t('webui.admin.blocklist_import_modal.file_too_large', {
      size: formatBytes(chosen.size),
      limit: formatBytes(MAX_BYTES),
    })
    return
  }
  file.value = chosen
  text.value = ''
}

function submit() {
  if (!ready.value || pending.value) {
    return
  }
  error.value = ''

  if (!preview.value) {
    check.mutate(file.value ? { file: file.value } : { text: text.value }, {
      onSuccess: (result) => {
        preview.value = result
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.blocklist_import_modal.read_error'))
      },
    })
    return
  }

  if (!changes.value.length) {
    return
  }

  run.mutate(
    changes.value.map(({ domain, blocked, unlisted, sensitive, note }) => ({
      domain,
      blocked,
      unlisted,
      sensitive,
      note,
    })),
    {
      onSuccess: (result) => emit('imported', result),
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.blocklist_import_modal.import_error'))
      },
    },
  )
}
</script>

<template>
  <ModalShell
    :label="t('webui.admin.blocklist_import_modal.title')"
    panel="w-full max-w-[600px]"
    @close="emit('close')"
  >
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.blocklist_import_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-body text-ink-soft">
          {{ t('webui.admin.blocklist_import_modal.intro') }}
        </p>
        <div class="flex flex-wrap items-center gap-3">
          <input
            ref="fileEl"
            type="file"
            accept=".json,.csv,.txt,application/json,text/csv,text/plain"
            class="sr-only"
            @change="pickFile"
          />
          <button type="button" :class="secondaryButton" @click="fileEl?.click()">
            {{ t('webui.admin.blocklist_import_modal.choose_file') }}
          </button>
          <span class="min-w-0 flex-1 truncate text-small text-mute">
            {{ file?.name || t('webui.admin.blocklist_import_modal.no_file') }}
          </span>
        </div>
        <FormField :label="t('webui.admin.blocklist_import_modal.paste_label')" for="blocklist-text">
          <textarea
            id="blocklist-text"
            v-model="text"
            rows="5"
            spellcheck="false"
            placeholder="spam.example"
            :class="textareaClass"
            class="resize-y font-mono text-[13px]"
            @input="file = null"
          />
        </FormField>
        <div v-if="preview" role="status" class="flex flex-col gap-2.5 rounded-[18px] bg-tile px-[18px] py-3.5">
          <span class="text-small font-semibold text-mute">{{ t(FORMAT_KEYS[preview.format]) }}</span>
          <span class="font-semibold">
            <template v-if="changes.length">
              {{
                t(
                  'webui.admin.blocklist_import_modal.summary',
                  { count: formatCount(preview.counts.new), changed: formatCount(preview.counts.changed) },
                  preview.counts.new,
                )
              }}
            </template>
            <template v-else>{{ t('webui.admin.blocklist_import_modal.nothing_to_change') }}</template>
          </span>
          <span v-if="preview.counts.same || preview.skipped || preview.truncated" class="text-small text-mute">
            <template v-if="preview.counts.same">
              {{ t('webui.admin.blocklist_import_modal.already_match', { count: formatCount(preview.counts.same) }) }}
            </template>
            <template v-if="preview.skipped">
              {{
                t(
                  'webui.admin.blocklist_import_modal.skipped',
                  { count: formatCount(preview.skipped) },
                  preview.skipped,
                )
              }}
            </template>
            <template v-if="preview.truncated">
              {{ t('webui.admin.blocklist_import_modal.truncated', { count: formatCount(preview.total) }) }}
            </template>
          </span>
          <ul v-if="changes.length" class="m-0 flex list-none flex-col p-0">
            <li
              v-for="entry in changes.slice(0, SHOWN)"
              :key="entry.domain"
              class="flex items-center gap-3 border-t border-line py-2 text-small"
            >
              <span class="min-w-0 flex-1 truncate font-semibold">{{ entry.domain }}</span>
              <span class="shrink-0 text-ink-soft">{{ describe(entry) }}</span>
            </li>
            <li v-if="changes.length > SHOWN" class="border-t border-line pt-2 text-small text-mute">
              {{ t('webui.admin.blocklist_import_modal.and_more', { count: formatCount(changes.length - SHOWN) }) }}
            </li>
          </ul>
          <button type="button" :class="textButton" class="self-start" @click="preview = null">
            {{ t('webui.admin.blocklist_import_modal.choose_again') }}
          </button>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="submit" :class="primaryButton" :disabled="!ready || pending || (!!preview && !changes.length)">
          {{
            pending
              ? preview
                ? t('webui.admin.blocklist_import_modal.importing')
                : t('webui.common.checking')
              : preview
                ? t('webui.admin.blocklist_import_modal.apply', { count: formatCount(changes.length) }, changes.length)
                : t('webui.common.preview')
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
