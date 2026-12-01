<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useBlocklistImport, useBlocklistPreview } from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { BlocklistEntry, BlocklistImportResult, BlocklistPreview } from '@/types/admin'
import { primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatBytes, formatCount, pluralize } from '@/utils/format'

const MAX_BYTES = 4_000_000
const SHOWN = 8

const FORMATS: Record<BlocklistPreview['format'], string> = {
  pixelfed: 'Pixelfed export',
  mastodon: 'Mastodon blocklist',
  list: 'List of domains',
}

const emit = defineEmits<{
  close: []
  imported: [result: BlocklistImportResult]
}>()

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
    return 'Block'
  }
  return [entry.unlisted ? 'Hide from public feeds' : '', entry.sensitive ? 'Mark posts sensitive' : '']
    .filter(Boolean)
    .join(', ')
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
    error.value = `That file is ${formatBytes(chosen.size)}. The limit is ${formatBytes(MAX_BYTES)}.`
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
        error.value = getErrorMessage(failure, 'That blocklist could not be read.')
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
        error.value = getErrorMessage(failure, 'The blocklist could not be imported.')
      },
    },
  )
}
</script>

<template>
  <ModalShell label="Import a blocklist" panel="w-full max-w-[600px]" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Import a blocklist</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-body text-ink-soft">
          Use a Pixelfed export, a Mastodon blocklist (CSV or JSON) or one domain per line. Importing only adds
          restrictions. Nothing you already block or limit is lifted.
        </p>
        <div class="flex flex-wrap items-center gap-3">
          <input
            ref="fileEl"
            type="file"
            accept=".json,.csv,.txt,application/json,text/csv,text/plain"
            class="sr-only"
            @change="pickFile"
          />
          <button type="button" :class="secondaryButton" @click="fileEl?.click()">Choose a file</button>
          <span class="min-w-0 flex-1 truncate text-small text-mute">{{ file?.name || 'No file chosen' }}</span>
        </div>
        <FormField label="Or paste it" for="blocklist-text">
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
          <span class="text-small font-semibold text-mute">{{ FORMATS[preview.format] }}</span>
          <span class="font-semibold">
            <template v-if="changes.length">
              {{ pluralize(preview.counts.new, 'new server', 'new servers') }},
              {{ formatCount(preview.counts.changed) }} with more restrictions
            </template>
            <template v-else>Nothing to change. Every server in this list is already restricted.</template>
          </span>
          <span v-if="preview.counts.same || preview.skipped || preview.truncated" class="text-small text-mute">
            <template v-if="preview.counts.same">{{ formatCount(preview.counts.same) }} already match. </template>
            <template v-if="preview.skipped">
              {{ pluralize(preview.skipped, 'line was', 'lines were') }} skipped, like hidden domains or your own
              server.
            </template>
            <template v-if="preview.truncated"> Only the first {{ formatCount(preview.total) }} are used.</template>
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
              And {{ formatCount(changes.length - SHOWN) }} more
            </li>
          </ul>
          <button type="button" :class="textButton" class="self-start" @click="preview = null">Choose again</button>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!ready || pending || (!!preview && !changes.length)">
          {{
            pending
              ? preview
                ? 'Importing'
                : 'Checking'
              : preview
                ? `Apply to ${pluralize(changes.length, 'server', 'servers')}`
                : 'Preview'
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
