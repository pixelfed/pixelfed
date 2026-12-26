<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { lookupIp, uploadIpChunk } from '@/api/admin'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useCancelIpImport, useIpData } from '@/composables/useAdminTools'
import { getErrorData, getErrorMessage, getErrorStatus } from '@/lib/http'
import type { IpDataset, IpLookup } from '@/types/admin'
import { inputClass, secondaryButton, textButton } from '@/utils/form'
import { formatBytes, formatCount, formatDate, timeAgo } from '@/utils/format'

const TYPE_LABEL: Record<IpDataset['type'], string> = { country: 'Countries', asn: 'Networks' }

const STATUS_LABEL: Record<IpDataset['status'], string> = {
  pending: 'Waiting to start',
  importing: 'Importing',
  active: 'In use',
  replaced: 'Replaced',
  failed: 'Failed',
  cancelled: 'Cancelled',
}

const { can } = useAdminSession()
const running = ref(false)
const ipData = useIpData(running)
const cancel = useCancelIpImport()

const fileInput = ref<HTMLInputElement | null>(null)
const dragging = ref(false)
const uploading = ref<{ name: string; sent: number; total: number } | null>(null)
const uploadError = ref('')
const notice = ref('')
const cancelling = ref<IpDataset | null>(null)
const ip = ref('')
const lookup = ref<IpLookup | null>(null)
const lookupError = ref('')
const lookingUp = ref(false)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => ipData.data.value)
const pct = computed(() => (uploading.value ? Math.floor((uploading.value.sent / uploading.value.total) * 100) : 0))

const anyRunning = computed(() => (data.value?.datasets ?? []).some((d) => d.running))

watch(anyRunning, (value) => (running.value = value), { immediate: true })

function showNotice(text: string) {
  notice.value = text
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 8000)
}

function uploadId(): string {
  const bytes = new Uint8Array(16)
  window.crypto.getRandomValues(bytes)
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
}

async function sendChunk(file: File, id: string, offset: number, size: number, attempt: number): Promise<IpDataset> {
  const end = Math.min(file.size, offset + size)
  const form = new FormData()
  form.append('upload_id', id)
  form.append('offset', String(offset))
  form.append('total', String(file.size))
  form.append('name', file.name)
  form.append('final', end >= file.size ? '1' : '0')
  form.append('chunk', file.slice(offset, end), 'chunk')

  try {
    const result = await uploadIpChunk(form)
    if (uploading.value) {
      uploading.value.sent = end
    }
    if (result.dataset) {
      return result.dataset
    }
    return sendChunk(file, id, end, size, 0)
  } catch (failure) {
    const status = getErrorStatus(failure)
    if (status === 413) {
      if (size <= (data.value?.chunk_min ?? 262144)) {
        throw new Error(
          'The server rejected even small pieces. Raise the web server upload limit or use php artisan app:ip-data import.',
          { cause: failure },
        )
      }
      return sendChunk(file, id, offset, Math.floor(size / 2), 0)
    }
    const expected = getErrorData<{ expected_offset: number }>(failure).expected_offset
    if (status === 409 && typeof expected === 'number' && attempt < 3) {
      return sendChunk(file, id, expected, size, attempt + 1)
    }
    if ((status === null || status >= 500) && attempt < 3) {
      return sendChunk(file, id, offset, size, attempt + 1)
    }
    throw new Error(getErrorMessage(failure, 'The upload failed.'), { cause: failure })
  }
}

async function start(file: File | undefined) {
  const d = data.value
  if (!file || !d || uploading.value) {
    return
  }
  uploadError.value = ''
  const lower = file.name.toLowerCase()
  const zip = lower.endsWith('.zip')
  if (!lower.endsWith('.csv') && !zip) {
    uploadError.value = 'Choose a .csv or .csv.zip file.'
    return
  }
  if (zip && !d.zip) {
    uploadError.value = "This server can't read zip files. Upload the unzipped .csv instead."
    return
  }
  if (file.size > d.max_upload) {
    uploadError.value = `That file is bigger than ${formatBytes(d.max_upload)}.`
    return
  }
  uploading.value = { name: file.name, sent: 0, total: file.size }
  try {
    const dataset = await sendChunk(file, uploadId(), 0, d.chunk_size, 0)
    if (dataset.status === 'failed') {
      uploadError.value = dataset.error || 'The file could not be imported.'
    } else {
      showNotice(`Uploaded. The ${dataset.label.toLowerCase()} import is starting.`)
    }
    await ipData.refetch()
  } catch (failure) {
    uploadError.value = failure instanceof Error ? failure.message : 'The upload failed.'
  } finally {
    uploading.value = null
  }
}

function picked(event: Event) {
  const input = event.target as HTMLInputElement
  void start(input.files?.[0])
  input.value = ''
}

function dropped(event: DragEvent) {
  dragging.value = false
  void start(event.dataTransfer?.files?.[0])
}

function confirmCancel() {
  const dataset = cancelling.value
  if (!dataset) {
    return
  }
  cancel.mutate(dataset.id, {
    onSuccess: () => {
      cancelling.value = null
      showNotice('Import cancelled. The data in use did not change.')
    },
    onError: (failure) => {
      cancelling.value = null
      showNotice(getErrorMessage(failure, 'The import could not be cancelled.'))
    },
  })
}

async function runLookup() {
  if (!ip.value.trim() || lookingUp.value) {
    return
  }
  lookingUp.value = true
  lookupError.value = ''
  lookup.value = null
  try {
    lookup.value = await lookupIp(ip.value.trim())
  } catch (failure) {
    lookupError.value = getErrorMessage(failure, 'That address could not be looked up.')
  } finally {
    lookingUp.value = false
  }
}

function rowsLabel(dataset: IpDataset): string {
  const networks = (dataset.networks_v4 ?? 0) + (dataset.networks_v6 ?? 0)
  return networks
    ? `${formatCount(networks)} networks`
    : dataset.rows_imported
      ? `${formatCount(dataset.rows_imported)} rows`
      : ''
}

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">IP data</h1>
      <p class="text-body-lg text-ink-soft">The country and network data behind signup protection</p>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="ipData.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">IP data could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(ipData.error.value) }}</p>
      <button type="button" :class="textButton" @click="ipData.refetch()">Try again</button>
    </div>

    <template v-else-if="data">
      <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2">
        <section
          v-for="set in data.datasets"
          :key="set.type"
          :aria-label="TYPE_LABEL[set.type]"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ TYPE_LABEL[set.type] }}</span>
          <template v-if="set.active">
            <span class="font-display text-[28px] leading-tight font-extrabold tracking-[-0.04em]">
              {{ rowsLabel(set.active) || 'Loaded' }}
            </span>
            <span class="text-small break-words text-ink-soft">
              {{ set.active.source_name ?? 'Unknown file' }} · in use since
              {{ formatDate(set.active.activated_at ?? set.active.finished_at) }}
            </span>
          </template>
          <template v-else>
            <span class="font-display text-[28px] leading-tight font-extrabold tracking-[-0.04em]">Not loaded</span>
            <span class="text-small text-ink-soft">Upload a file to start using it.</span>
          </template>
          <div v-if="set.running" class="mt-3 flex flex-col gap-1.5 rounded-[18px] bg-surface p-3.5">
            <div class="flex items-center gap-2 text-small">
              <span class="flex-1 font-semibold">
                {{ STATUS_LABEL[set.running.status] }} {{ set.running.source_name }}
              </span>
              <span class="text-mute tabular-nums">{{ set.running.progress }}%</span>
            </div>
            <span class="h-2 overflow-hidden rounded-full bg-tile" aria-hidden="true">
              <span class="block h-full rounded-full bg-ink" :style="{ width: `${set.running.progress}%` }" />
            </span>
            <button
              type="button"
              class="self-start text-caption font-semibold text-like"
              :aria-label="`Cancel the ${TYPE_LABEL[set.type].toLowerCase()} import`"
              @click="cancelling = set.running"
            >
              Cancel import
            </button>
          </div>
        </section>
      </div>

      <div class="flex flex-wrap items-start gap-3.5">
        <section
          aria-labelledby="ipd-upload"
          class="flex min-w-0 flex-[2_1_480px] flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="ipd-upload" class="text-title">Upload new data</h2>
          <p class="m-0 text-small text-mute">
            Use the free country or network CSV from
            <a :href="data.attribution" target="_blank" rel="noopener noreferrer" class="font-semibold text-accent">
              iplocate.io
            </a>
            . The new data replaces the old one when the import finishes, and signups keep working during it.
          </p>
          <label
            for="ipd-file"
            class="flex min-h-[140px] cursor-pointer flex-col items-center justify-center gap-1.5 rounded-[20px] border-2 border-dashed px-5 py-6 text-center"
            :class="dragging ? 'border-ink bg-surface' : 'border-edge'"
            @dragenter.prevent="dragging = true"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="dropped"
          >
            <span class="font-semibold">
              {{ uploading ? `Uploading ${uploading.name}` : 'Drop a file or choose one' }}
            </span>
            <span class="text-small text-mute">
              .csv{{ data.zip ? ' or .csv.zip' : '' }}, up to {{ formatBytes(data.max_upload) }}
            </span>
            <input
              id="ipd-file"
              ref="fileInput"
              type="file"
              accept=".csv,.zip,text/csv,application/zip"
              class="sr-only"
              :disabled="!!uploading"
              @change="picked"
            />
          </label>
          <div v-if="uploading" class="flex flex-col gap-1.5" role="status">
            <span class="h-2 overflow-hidden rounded-full bg-surface" aria-hidden="true">
              <span class="block h-full rounded-full bg-ink" :style="{ width: `${pct}%` }" />
            </span>
            <span class="text-small text-mute tabular-nums">
              {{ pct }}% · {{ formatBytes(uploading.sent) }} of {{ formatBytes(uploading.total) }}
            </span>
          </div>
          <span v-if="uploadError" class="text-small text-like" role="alert">{{ uploadError }}</span>
          <p class="m-0 text-caption text-mute">{{ data.columns }}</p>
        </section>

        <section
          aria-labelledby="ipd-lookup"
          class="flex min-w-0 flex-[1_1_320px] flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="ipd-lookup" class="text-title">Look up an address</h2>
          <form class="flex gap-2" @submit.prevent="runLookup">
            <label for="ipd-ip" class="sr-only">IP address</label>
            <input
              id="ipd-ip"
              v-model="ip"
              type="text"
              inputmode="text"
              spellcheck="false"
              placeholder="203.0.113.7"
              :class="inputClass"
              class="bg-surface font-mono"
            />
            <button type="submit" :class="secondaryButton" class="bg-surface" :disabled="!ip.trim() || lookingUp">
              {{ lookingUp ? 'Looking' : 'Look up' }}
            </button>
          </form>
          <span v-if="lookupError" class="text-small text-like" role="alert">{{ lookupError }}</span>
          <dl
            v-if="lookup"
            class="m-0 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-small"
            aria-label="Lookup result"
          >
            <dt class="text-mute">Country</dt>
            <dd class="m-0 font-semibold">{{ lookup.result?.country?.name ?? 'Unknown' }}</dd>
            <dt class="text-mute">Network</dt>
            <dd class="m-0 font-semibold break-words">
              <component
                :is="can('users.view') ? RouterLink : 'span'"
                v-if="lookup.result?.asn"
                v-bind="
                  can('users.view')
                    ? { to: { name: 'adminNetwork', params: { asn: String(lookup.result.asn.number) } } }
                    : {}
                "
                :class="can('users.view') ? 'text-accent' : ''"
              >
                AS{{ lookup.result.asn.number }} {{ lookup.result.asn.name ?? lookup.result.asn.org ?? '' }}
              </component>
              <template v-else>Unknown</template>
            </dd>
            <dt class="text-mute">Range</dt>
            <dd class="m-0 font-mono text-[12px]">
              {{ lookup.result?.asn?.network ?? lookup.result?.country?.network ?? 'Unknown' }}
            </dd>
            <dt class="text-mute">Signups from it</dt>
            <dd class="m-0 font-semibold tabular-nums">{{ formatCount(lookup.signups) }}</dd>
          </dl>
          <p v-if="!data.available" class="m-0 text-small text-mute">
            Load the data first to see countries and networks.
          </p>
        </section>
      </div>

      <section v-if="data.top_networks.length" aria-labelledby="ipd-top" class="flex flex-col gap-2">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 id="ipd-top" class="text-title">Signups by network this week</h2>
          <RouterLink
            v-if="can('users.view')"
            :to="{ name: 'adminNetworks', query: { range: '7' } }"
            :class="textButton"
          >
            All networks
          </RouterLink>
        </div>
        <ul class="m-0 flex list-none flex-col p-0">
          <li
            v-for="row in data.top_networks"
            :key="row.value"
            class="flex items-center gap-3 border-b border-line py-2.5 text-[14px]"
          >
            <component
              :is="can('users.view') ? RouterLink : 'span'"
              v-bind="can('users.view') ? { to: { name: 'adminNetwork', params: { asn: String(row.value) } } } : {}"
              class="min-w-0 flex-1 truncate font-semibold"
              :class="can('users.view') ? 'hover:underline' : ''"
            >
              AS{{ row.value }} {{ row.label ?? '' }}
            </component>
            <span class="tabular-nums">{{ formatCount(row.total) }}</span>
            <span class="w-[120px] text-right text-caption text-mute tabular-nums">
              {{ row.removed ? `${formatCount(row.removed)} removed` : '' }}
            </span>
          </li>
        </ul>
      </section>

      <section aria-labelledby="ipd-history" class="flex flex-col gap-2">
        <h2 id="ipd-history" class="text-title">Imports</h2>
        <p v-if="!data.history.length" class="m-0 text-body text-mute">Nothing imported yet.</p>
        <div v-else class="relative overflow-x-auto">
          <table class="w-full min-w-[720px] border-collapse text-[14px]">
            <thead>
              <tr class="text-left text-caption font-semibold text-mute">
                <th class="border-b border-line px-2 py-3">File</th>
                <th class="border-b border-line px-2 py-3">Type</th>
                <th class="border-b border-line px-2 py-3">Status</th>
                <th class="border-b border-line px-2 py-3 text-right">Size</th>
                <th class="border-b border-line px-2 py-3">When</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in data.history" :key="row.id">
                <td class="max-w-[320px] border-b border-line px-2 py-2.5">
                  <span class="block truncate font-semibold">{{ row.source_name ?? 'Unknown file' }}</span>
                  <span v-if="row.error" class="block text-caption break-words text-like">{{ row.error }}</span>
                </td>
                <td class="border-b border-line px-2 py-2.5">{{ TYPE_LABEL[row.type] }}</td>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap">{{ STATUS_LABEL[row.status] }}</td>
                <td class="border-b border-line px-2 py-2.5 text-right whitespace-nowrap tabular-nums">
                  {{ row.source_size ? formatBytes(row.source_size) : '' }}
                </td>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ timeAgo(row.created_at) }}
                  <template v-if="row.by">by @{{ row.by }}</template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>

    <div v-else class="grid grid-cols-1 gap-3.5 md:grid-cols-2" aria-busy="true">
      <div v-for="n in 4" :key="n" class="h-[180px] rounded-[28px] bg-tile" />
    </div>

    <ConfirmModal
      v-if="cancelling"
      title="Cancel this import"
      body="The upload is thrown away. The data in use now stays as it is."
      confirm-label="Cancel import"
      pending-label="Cancelling"
      tone="danger"
      :pending="cancel.isPending.value"
      @confirm="confirmCancel"
      @close="cancelling = null"
    />
  </div>
</template>
