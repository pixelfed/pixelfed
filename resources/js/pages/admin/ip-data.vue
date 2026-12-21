<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { lookupIp, uploadIpChunk } from '@/api/admin'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useCancelIpImport, useIpData } from '@/composables/useAdminTools'
import { getErrorData, getErrorMessage, getErrorStatus } from '@/lib/http'
import type { IpDataset, IpLookup } from '@/types/admin'
import { inputClass, secondaryButton, textButton } from '@/utils/form'
import { formatBytes, formatCount, formatDate, timeAgo } from '@/utils/format'
const { t } = useI18n()

const TYPE_LABEL = computed<Record<IpDataset['type'], string>>(() => ({
  country: t('webui.admin.ip_data.type_country'),
  asn: t('webui.admin.ip_data.type_asn'),
}))

const STATUS_LABEL = computed<Record<IpDataset['status'], string>>(() => ({
  pending: t('webui.admin.ip_data.status_pending'),
  importing: t('webui.admin.ip_data.status_importing'),
  active: t('webui.admin.ip_data.status_active'),
  replaced: t('webui.admin.ip_data.status_replaced'),
  failed: t('webui.admin.ip_data.status_failed'),
  cancelled: t('webui.admin.ip_data.status_cancelled'),
}))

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
        throw new Error(t('webui.admin.ip_data.upload_rejected', { command: 'php artisan app:ip-data import' }), {
          cause: failure,
        })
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
    throw new Error(getErrorMessage(failure, t('webui.admin.ip_data.upload_failed')), { cause: failure })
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
    uploadError.value = t('webui.admin.ip_data.choose_csv')
    return
  }
  if (zip && !d.zip) {
    uploadError.value = t('webui.admin.ip_data.no_zip')
    return
  }
  if (file.size > d.max_upload) {
    uploadError.value = t('webui.admin.ip_data.too_big', { size: formatBytes(d.max_upload) })
    return
  }
  uploading.value = { name: file.name, sent: 0, total: file.size }
  try {
    const dataset = await sendChunk(file, uploadId(), 0, d.chunk_size, 0)
    if (dataset.status === 'failed') {
      uploadError.value = dataset.error || t('webui.admin.ip_data.import_failed')
    } else {
      showNotice(t('webui.admin.ip_data.notice_uploaded', { type: dataset.label.toLowerCase() }))
    }
    await ipData.refetch()
  } catch (failure) {
    uploadError.value = failure instanceof Error ? failure.message : t('webui.admin.ip_data.upload_failed')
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
      showNotice(t('webui.admin.ip_data.notice_cancelled'))
    },
    onError: (failure) => {
      cancelling.value = null
      showNotice(getErrorMessage(failure, t('webui.admin.ip_data.cancel_failed')))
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
    lookupError.value = getErrorMessage(failure, t('webui.admin.ip_data.lookup_failed'))
  } finally {
    lookingUp.value = false
  }
}

function rowsLabel(dataset: IpDataset): string {
  const networks = (dataset.networks_v4 ?? 0) + (dataset.networks_v6 ?? 0)
  return networks
    ? t('webui.admin.ip_data.rows_networks', { count: formatCount(networks) })
    : dataset.rows_imported
      ? t('webui.admin.ip_data.rows_rows', { count: formatCount(dataset.rows_imported) })
      : ''
}

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-col gap-2">
      <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
        {{ t('webui.admin.ip_data.title') }}
      </h1>
      <p class="text-body-lg text-ink-soft">{{ t('webui.admin.ip_data.subtitle') }}</p>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="ipData.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.ip_data.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(ipData.error.value) }}</p>
      <button type="button" :class="textButton" @click="ipData.refetch()">{{ t('webui.common.try_again') }}</button>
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
              {{ rowsLabel(set.active) || t('webui.admin.ip_data.loaded') }}
            </span>
            <span class="text-small break-words text-ink-soft">
              {{
                t('webui.admin.ip_data.in_use_since', {
                  source: set.active.source_name ?? t('webui.admin.ip_data.unknown_file'),
                  date: formatDate(set.active.activated_at ?? set.active.finished_at),
                })
              }}
            </span>
          </template>
          <template v-else>
            <span class="font-display text-[28px] leading-tight font-extrabold tracking-[-0.04em]">
              {{ t('webui.admin.ip_data.not_loaded') }}
            </span>
            <span class="text-small text-ink-soft">{{ t('webui.admin.ip_data.not_loaded_hint') }}</span>
          </template>
          <div v-if="set.running" class="mt-3 flex flex-col gap-1.5 rounded-[18px] bg-surface p-3.5">
            <div class="flex items-center gap-2 text-small">
              <span class="flex-1 font-semibold">
                {{
                  t('webui.admin.ip_data.running_line', {
                    status: STATUS_LABEL[set.running.status],
                    file: set.running.source_name,
                  })
                }}
              </span>
              <span class="text-mute tabular-nums">{{ set.running.progress }}%</span>
            </div>
            <span class="h-2 overflow-hidden rounded-full bg-tile" aria-hidden="true">
              <span class="block h-full rounded-full bg-ink" :style="{ width: `${set.running.progress}%` }" />
            </span>
            <button
              type="button"
              class="self-start text-caption font-semibold text-like"
              :aria-label="
                set.type === 'country'
                  ? t('webui.admin.ip_data.cancel_countries')
                  : t('webui.admin.ip_data.cancel_networks')
              "
              @click="cancelling = set.running"
            >
              {{ t('webui.admin.ip_data.cancel_import') }}
            </button>
          </div>
        </section>
      </div>

      <div class="flex flex-wrap items-start gap-3.5">
        <section
          aria-labelledby="ipd-upload"
          class="flex min-w-0 flex-[2_1_480px] flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="ipd-upload" class="text-title">{{ t('webui.admin.ip_data.upload_title') }}</h2>
          <I18nT keypath="webui.admin.ip_data.upload_intro" tag="p" scope="global" class="m-0 text-small text-mute">
            <template #link>
              <a :href="data.attribution" target="_blank" rel="noopener noreferrer" class="font-semibold text-accent">
                iplocate.io
              </a>
            </template>
          </I18nT>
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
              {{
                uploading
                  ? t('webui.admin.ip_data.uploading_file', { name: uploading.name })
                  : t('webui.admin.ip_data.drop_prompt')
              }}
            </span>
            <span class="text-small text-mute">
              {{
                t(data.zip ? 'webui.admin.ip_data.accepts_zip' : 'webui.admin.ip_data.accepts', {
                  size: formatBytes(data.max_upload),
                })
              }}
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
              {{
                t('webui.admin.ip_data.progress', {
                  percent: pct,
                  sent: formatBytes(uploading.sent),
                  total: formatBytes(uploading.total),
                })
              }}
            </span>
          </div>
          <span v-if="uploadError" class="text-small text-like" role="alert">{{ uploadError }}</span>
          <p class="m-0 text-caption text-mute">{{ data.columns }}</p>
        </section>

        <section
          aria-labelledby="ipd-lookup"
          class="flex min-w-0 flex-[1_1_320px] flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="ipd-lookup" class="text-title">{{ t('webui.admin.ip_data.lookup_title') }}</h2>
          <form class="flex gap-2" @submit.prevent="runLookup">
            <label for="ipd-ip" class="sr-only">{{ t('webui.admin.ip_data.ip_label') }}</label>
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
              {{ lookingUp ? t('webui.admin.ip_data.looking') : t('webui.admin.ip_data.look_up') }}
            </button>
          </form>
          <span v-if="lookupError" class="text-small text-like" role="alert">{{ lookupError }}</span>
          <dl
            v-if="lookup"
            class="m-0 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-small"
            :aria-label="t('webui.admin.ip_data.result_label')"
          >
            <dt class="text-mute">{{ t('webui.common.country') }}</dt>
            <dd class="m-0 font-semibold">{{ lookup.result?.country?.name ?? t('webui.admin.ip_data.unknown') }}</dd>
            <dt class="text-mute">{{ t('webui.admin.ip_data.result_network') }}</dt>
            <dd class="m-0 font-semibold break-words">
              <RouterLink
                v-if="lookup.result?.asn"
                :to="{ name: 'adminNetwork', params: { asn: String(lookup.result.asn.number) } }"
                class="text-accent"
              >
                AS{{ lookup.result.asn.number }} {{ lookup.result.asn.name ?? lookup.result.asn.org ?? '' }}
              </RouterLink>
              <template v-else>{{ t('webui.admin.ip_data.unknown') }}</template>
            </dd>
            <dt class="text-mute">{{ t('webui.admin.ip_data.result_range') }}</dt>
            <dd class="m-0 font-mono text-[12px]">
              {{ lookup.result?.asn?.network ?? lookup.result?.country?.network ?? t('webui.admin.ip_data.unknown') }}
            </dd>
            <dt class="text-mute">{{ t('webui.admin.ip_data.result_signups') }}</dt>
            <dd class="m-0 font-semibold tabular-nums">{{ formatCount(lookup.signups) }}</dd>
          </dl>
          <p v-if="!data.available" class="m-0 text-small text-mute">
            {{ t('webui.admin.ip_data.load_first') }}
          </p>
        </section>
      </div>

      <section v-if="data.top_networks.length" aria-labelledby="ipd-top" class="flex flex-col gap-2">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 id="ipd-top" class="text-title">{{ t('webui.admin.ip_data.top_title') }}</h2>
          <RouterLink :to="{ name: 'adminNetworks', query: { range: '7' } }" :class="textButton">
            {{ t('webui.admin.ip_data.all_networks') }}
          </RouterLink>
        </div>
        <ul class="m-0 flex list-none flex-col p-0">
          <li
            v-for="row in data.top_networks"
            :key="row.value"
            class="flex items-center gap-3 border-b border-line py-2.5 text-[14px]"
          >
            <RouterLink
              :to="{ name: 'adminNetwork', params: { asn: String(row.value) } }"
              class="min-w-0 flex-1 truncate font-semibold hover:underline"
            >
              AS{{ row.value }} {{ row.label ?? '' }}
            </RouterLink>
            <span class="tabular-nums">{{ formatCount(row.total) }}</span>
            <span class="w-[120px] text-right text-caption text-mute tabular-nums">
              {{ row.removed ? t('webui.admin.ip_data.removed_count', { count: formatCount(row.removed) }) : '' }}
            </span>
          </li>
        </ul>
      </section>

      <section aria-labelledby="ipd-history" class="flex flex-col gap-2">
        <h2 id="ipd-history" class="text-title">{{ t('webui.admin.ip_data.history_title') }}</h2>
        <p v-if="!data.history.length" class="m-0 text-body text-mute">{{ t('webui.admin.ip_data.history_empty') }}</p>
        <div v-else class="relative overflow-x-auto">
          <table class="w-full min-w-[720px] border-collapse text-[14px]">
            <thead>
              <tr class="text-left text-caption font-semibold text-mute">
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.ip_data.column_file') }}</th>
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.ip_data.column_type') }}</th>
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.ip_data.column_status') }}</th>
                <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.common.size') }}</th>
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.ip_data.column_when') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in data.history" :key="row.id">
                <td class="max-w-[320px] border-b border-line px-2 py-2.5">
                  <span class="block truncate font-semibold">
                    {{ row.source_name ?? t('webui.admin.ip_data.unknown_file') }}
                  </span>
                  <span v-if="row.error" class="block text-caption break-words text-like">{{ row.error }}</span>
                </td>
                <td class="border-b border-line px-2 py-2.5">{{ TYPE_LABEL[row.type] }}</td>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap">{{ STATUS_LABEL[row.status] }}</td>
                <td class="border-b border-line px-2 py-2.5 text-right whitespace-nowrap tabular-nums">
                  {{ row.source_size ? formatBytes(row.source_size) : '' }}
                </td>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ timeAgo(row.created_at) }}
                  <template v-if="row.by">{{ t('webui.admin.ip_data.by_user', { name: row.by }) }}</template>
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
      :title="t('webui.admin.ip_data.cancel_title')"
      :body="t('webui.admin.ip_data.cancel_body')"
      :confirm-label="t('webui.admin.ip_data.cancel_import')"
      :pending-label="t('webui.common.cancelling')"
      tone="danger"
      :pending="cancel.isPending.value"
      @confirm="confirmCancel"
      @close="cancelling = null"
    />
  </div>
</template>
