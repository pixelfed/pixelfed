<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import {
  useDismissEmojiStorage,
  useEmojiLimits,
  useEmojiStorage,
  useRunEmojiStorage,
} from '@/composables/useAdminContent'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { EmojiStorageAction, EmojiStorageRun } from '@/types/admin'
import { emojiBytes } from '@/utils/emoji'
import { formatCount, formatDateTime } from '@/utils/format'
import { primaryButton, secondaryButton, selectClass } from '@/utils/form'

const emit = defineEmits<{
  close: []
  changed: []
}>()

type Confirm = 'move-cloud' | 'move-local' | 'merge' | 'clear' | 'remove' | 'webp'

const { t } = useI18n()
const storage = useEmojiStorage(true)
const run = useRunEmojiStorage()
const dismiss = useDismissEmojiStorage()
const limits = useEmojiLimits()

const confirm = ref<Confirm | null>(null)
const scope = ref<'local' | 'all' | 'remote'>('local')
const domains = ref<string[]>([])
const confirmError = ref('')
const limitsError = ref('')
const limitsSaved = ref(false)
const form = ref({ limit: 0, shrink: true, shrink_remote: true, shrink_size: 128, webp_local: false })

const data = computed(() => storage.data.value ?? null)
const summary = computed(() => data.value?.summary ?? null)
const settings = computed(() => data.value?.settings ?? null)
const job = computed(() => data.value?.run ?? null)
const running = computed(() => job.value?.state === 'running')
const canEdit = computed(() => data.value?.can_edit_limits ?? false)
const graceHours = computed(() => data.value?.grace_hours ?? 24)
const servers = computed(() => summary.value?.remote.list ?? [])

const limitsDirty = computed(() => {
  const s = settings.value
  return (
    !!s &&
    (form.value.limit !== s.limit ||
      form.value.shrink !== s.shrink ||
      form.value.shrink_remote !== s.shrink_remote ||
      form.value.shrink_size !== s.shrink_size ||
      form.value.webp_local !== s.webp_local)
  )
})

const meter = computed(() => {
  const s = summary.value
  const total = s ? s.local.files + s.cloud.files : 0
  return total ? { here: s!.local.files, cloud: s!.cloud.files } : null
})

const RUNNING_KEYS: Record<EmojiStorageAction, string> = {
  scan: 'webui.admin.emoji_storage_sheet.running_scan',
  move: 'webui.admin.emoji_storage_sheet.running_move_cloud',
  merge: 'webui.admin.emoji_storage_sheet.running_merge',
  clear: 'webui.admin.emoji_storage_sheet.running_clear',
  remove: 'webui.admin.emoji_storage_sheet.running_remove',
  webp: 'webui.admin.emoji_storage_sheet.running_webp',
}

const DONE_KEYS: Record<EmojiStorageAction, string> = {
  scan: 'webui.admin.emoji_storage_sheet.done_scan',
  move: 'webui.admin.emoji_storage_sheet.done_move_cloud',
  merge: 'webui.admin.emoji_storage_sheet.done_merge',
  clear: 'webui.admin.emoji_storage_sheet.done_clear',
  remove: 'webui.admin.emoji_storage_sheet.done_remove',
  webp: 'webui.admin.emoji_storage_sheet.done_webp',
}

const FAILED_KEYS: Record<EmojiStorageAction, string> = {
  scan: 'webui.admin.emoji_storage_sheet.failed_scan',
  move: 'webui.admin.emoji_storage_sheet.failed_move_cloud',
  merge: 'webui.admin.emoji_storage_sheet.failed_merge',
  clear: 'webui.admin.emoji_storage_sheet.failed_clear',
  remove: 'webui.admin.emoji_storage_sheet.failed_remove',
  webp: 'webui.admin.emoji_storage_sheet.failed_webp',
}

function fileCount(count: number): string {
  return t('webui.admin.emoji_storage_sheet.file_count', { count: formatCount(count) }, count)
}

function emojiCount(count: number): string {
  return t('webui.admin.emoji_storage_sheet.emoji_count', { count: formatCount(count) }, count)
}

function serverCount(count: number): string {
  return t('webui.admin.emoji_storage_sheet.server_count', { count: formatCount(count) }, count)
}

function jobTitle(value: EmojiStorageRun): string {
  const toLocal = value.params.to === 'local'
  if (value.state === 'running') {
    if (value.action === 'move') {
      return t(
        toLocal
          ? 'webui.admin.emoji_storage_sheet.running_move_local'
          : 'webui.admin.emoji_storage_sheet.running_move_cloud',
      )
    }
    return t(RUNNING_KEYS[value.action])
  }
  if (value.state === 'failed') {
    return t('webui.admin.emoji_storage_sheet.stopped')
  }
  const count = value.done
  if (value.action === 'webp') {
    const converted = Math.max(0, count - value.kept)
    return value.failed
      ? t('webui.admin.emoji_storage_sheet.failed_webp', {
          done: formatCount(converted),
          total: formatCount(count + value.failed),
        })
      : t('webui.admin.emoji_storage_sheet.done_webp', { count: formatCount(converted) }, converted)
  }
  if (value.action === 'move') {
    const key = toLocal ? 'move_local' : 'move_cloud'
    return value.failed
      ? t(`webui.admin.emoji_storage_sheet.failed_${key}`, {
          done: formatCount(count),
          total: formatCount(count + value.failed),
        })
      : t(`webui.admin.emoji_storage_sheet.done_${key}`, { count: formatCount(count) }, count)
  }
  return value.failed
    ? t(FAILED_KEYS[value.action], { done: formatCount(count), total: formatCount(count + value.failed) })
    : t(DONE_KEYS[value.action], { count: formatCount(count) }, count)
}

function jobDetail(value: EmojiStorageRun): string {
  if (value.state === 'running') {
    return t('webui.admin.emoji_storage_sheet.running_hint')
  }
  const parts: string[] = []
  if (value.failed) {
    const names = value.failed_names.map((name) => `:${name}:`).join(', ')
    parts.push(
      names
        ? t('webui.admin.emoji_storage_sheet.unreadable_named', { names })
        : t('webui.admin.emoji_storage_sheet.unreadable_some'),
    )
  }
  if (value.action === 'webp' && value.kept) {
    parts.push(t('webui.admin.emoji_storage_sheet.kept_as_is', { count: formatCount(value.kept) }, value.kept))
  }
  if (value.delete_at && !value.failed) {
    parts.push(t('webui.admin.emoji_storage_sheet.old_deleted', { time: formatDateTime(value.delete_at) }))
  }
  return parts.join(' ')
}

function open(kind: Confirm) {
  confirmError.value = ''
  scope.value = kind === 'webp' ? 'remote' : 'local'
  domains.value = kind === 'remove' && servers.value.length === 1 ? [servers.value[0].domain] : []
  confirm.value = kind
}

const moveOptions = computed(() => {
  const s = summary.value
  if (s && confirm.value === 'webp') {
    return [
      { key: 'remote' as const, label: t('webui.admin.emoji_storage_sheet.scope_remote'), count: s.not_webp.remote },
      { key: 'all' as const, label: t('webui.admin.emoji_storage_sheet.scope_all_webp'), count: s.not_webp.all },
    ]
  }
  if (!s || (confirm.value !== 'move-cloud' && confirm.value !== 'move-local')) {
    return []
  }
  const side = confirm.value === 'move-cloud' ? s.local : s.cloud
  return [
    { key: 'local' as const, label: t('webui.admin.emoji_storage_sheet.scope_local'), count: side.files_here },
    { key: 'all' as const, label: t('webui.admin.emoji_storage_sheet.scope_all_move'), count: side.files },
  ]
})

const confirmCopy = computed(() => {
  const s = summary.value
  if (!s || !confirm.value) {
    return null
  }
  switch (confirm.value) {
    case 'move-cloud':
    case 'move-local': {
      const side = confirm.value === 'move-cloud' ? s.local : s.cloud
      const files = scope.value === 'local' ? side.files_here : side.files
      return {
        title:
          confirm.value === 'move-cloud'
            ? t('webui.admin.emoji_storage_sheet.move_to_cloud')
            : t('webui.admin.emoji_storage_sheet.move_to_local'),
        body: t('webui.admin.emoji_storage_sheet.move_body'),
        label: t('webui.admin.emoji_storage_sheet.move_label', { count: formatCount(files) }, files),
        disabled: files === 0,
        danger: false,
      }
    }
    case 'merge':
      return {
        title: t(
          'webui.admin.emoji_storage_sheet.merge_title',
          { count: formatCount(s.duplicates.groups) },
          s.duplicates.groups,
        ),
        body: t('webui.admin.emoji_storage_sheet.merge_body'),
        label: t(
          'webui.admin.emoji_storage_sheet.merge_label',
          { count: formatCount(s.duplicates.files) },
          s.duplicates.files,
        ),
        disabled: s.duplicates.files === 0,
        danger: false,
      }
    case 'clear':
      return {
        title: t('webui.admin.emoji_storage_sheet.clear_title'),
        body: t('webui.admin.emoji_storage_sheet.clear_body', {
          emoji: emojiCount(s.remote.emoji),
          servers: serverCount(s.remote.servers),
          example: ':shortcode:',
        }),
        label: t('webui.admin.emoji_storage_sheet.clear_label', { count: formatCount(s.remote.emoji) }),
        disabled: s.remote.emoji === 0,
        danger: true,
      }
    case 'webp': {
      const files = scope.value === 'all' ? s.not_webp.all : s.not_webp.remote
      return {
        title: t('webui.admin.emoji_storage_sheet.webp_title'),
        body:
          scope.value === 'all'
            ? t('webui.admin.emoji_storage_sheet.webp_body_all', { example: ':shortcode:' })
            : t('webui.admin.emoji_storage_sheet.webp_body_remote'),
        label: t('webui.admin.emoji_storage_sheet.webp_label', { count: formatCount(files) }, files),
        disabled: files === 0,
        danger: false,
      }
    }
    default: {
      const count = servers.value
        .filter((item) => domains.value.includes(item.domain))
        .reduce((sum, item) => sum + item.emoji, 0)
      return {
        title: t('webui.admin.emoji_storage_sheet.remove_title'),
        body: t('webui.admin.emoji_storage_sheet.remove_body'),
        label: count
          ? t('webui.admin.emoji_storage_sheet.remove_label', { count: formatCount(count) })
          : t('webui.common.remove'),
        disabled: count === 0,
        danger: true,
      }
    }
  }
})

function confirmRun() {
  const kind = confirm.value
  if (!kind || run.isPending.value) {
    return
  }
  confirmError.value = ''
  const input =
    kind === 'move-cloud' || kind === 'move-local'
      ? {
          action: 'move' as const,
          to: kind === 'move-cloud' ? ('cloud' as const) : ('local' as const),
          scope: scope.value,
        }
      : kind === 'remove'
        ? { action: 'remove' as const, domains: domains.value }
        : kind === 'webp'
          ? { action: 'webp' as const, scope: scope.value }
          : { action: kind }
  run.mutate(input, {
    onSuccess: () => {
      confirm.value = null
    },
    onError: (error) => {
      confirmError.value = getErrorMessage(error, t('webui.admin.emoji_storage_sheet.start_error'))
    },
  })
}

function check() {
  run.mutate({ action: 'scan' })
}

function toggleDomain(domain: string) {
  domains.value = domains.value.includes(domain)
    ? domains.value.filter((item) => item !== domain)
    : [...domains.value, domain]
}

function saveLimits() {
  if (!limitsDirty.value || limits.isPending.value) {
    return
  }
  limitsError.value = ''
  limits.mutate(form.value, {
    onSuccess: () => {
      limitsSaved.value = true
      void storage.refetch()
    },
    onError: (error) => {
      limitsError.value = getErrorMessage(error, t('webui.admin.emoji_storage_sheet.limits_error'))
    },
  })
}

let seeded = false

watch(
  settings,
  (value) => {
    if (value && (!seeded || !limitsDirty.value)) {
      seeded = true
      form.value = {
        limit: value.limit,
        shrink: value.shrink,
        shrink_remote: value.shrink_remote,
        shrink_size: value.shrink_size,
        webp_local: value.webp_local,
      }
    }
  },
  { immediate: true },
)

watch(limitsDirty, (dirty) => {
  if (dirty) {
    limitsSaved.value = false
  }
})

watch(
  () => job.value?.state,
  (state, before) => {
    if (before === 'running' && state && state !== 'running') {
      emit('changed')
    }
  },
)

const row = 'flex items-center gap-4 border-t border-line py-3.5 first:border-t-0'
const small =
  'inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-full px-4 text-small font-semibold disabled:opacity-40'
const outline = `${small} border-[1.5px] border-ink`
const danger = `${small} border-[1.5px] border-like text-like`
</script>

<template>
  <ModalShell
    :label="t('webui.admin.emoji_storage_sheet.title')"
    padding="p-0"
    panel="ml-auto h-full w-full max-w-[480px] self-stretch"
    @close="emit('close')"
  >
    <section class="flex h-full w-full flex-col bg-surface sm:rounded-l-tile" data-emoji-storage>
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.emoji_storage_sheet.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>

      <div v-if="storage.isError.value && !data" class="flex flex-col gap-2 px-7 py-6">
        <p class="font-semibold">{{ t('webui.admin.emoji_storage_sheet.load_error') }}</p>
        <button type="button" :class="secondaryButton" class="self-start" @click="storage.refetch()">
          {{ t('webui.common.try_again') }}
        </button>
      </div>

      <div v-else-if="!summary || !settings" class="flex flex-col gap-3 px-7 py-6" aria-busy="true">
        <div v-for="n in 4" :key="n" class="h-20 rounded-[20px] bg-tile" />
      </div>

      <div v-else class="flex min-h-0 flex-1 flex-col gap-7 overflow-y-auto px-7 pt-5 pb-8">
        <div
          v-if="job"
          class="flex flex-col gap-2.5 rounded-[20px] bg-tile px-5 py-4"
          role="status"
          data-emoji-job
          :data-state="job.state"
        >
          <span class="flex items-center gap-2.5">
            <AppIcon
              v-if="job.state !== 'running'"
              :name="job.state === 'done' && !job.failed ? 'checkmark-circle' : 'warning-outline'"
              :size="20"
              :class="job.state === 'done' && !job.failed ? 'text-ink' : 'text-like'"
            />
            <span class="flex-1 font-semibold">{{ jobTitle(job) }}</span>
            <span v-if="job.state === 'running'" class="text-small text-mute tabular-nums">
              {{
                t('webui.admin.emoji_storage_sheet.progress', {
                  done: formatCount(job.done + job.failed),
                  total: formatCount(job.total),
                })
              }}
            </span>
            <IconButton
              v-else
              icon="close"
              :label="t('webui.common.dismiss')"
              :disabled="dismiss.isPending.value"
              @click="dismiss.mutate()"
            />
          </span>
          <span
            v-if="job.state === 'running'"
            class="block h-2 overflow-hidden rounded-full bg-edge"
            role="progressbar"
            :aria-valuenow="job.done + job.failed"
            :aria-valuemax="job.total"
            :aria-label="t('webui.admin.emoji_storage_sheet.progress_label')"
          >
            <span
              class="block h-full rounded-full bg-ink transition-[width] motion-reduce:transition-none"
              :style="{ width: `${job.total ? Math.min(100, ((job.done + job.failed) / job.total) * 100) : 100}%` }"
            />
          </span>
          <span v-if="jobDetail(job)" class="text-small text-mute">{{ jobDetail(job) }}</span>
        </div>

        <section aria-labelledby="emoji-storage-where" class="flex flex-col">
          <h3 id="emoji-storage-where" class="font-display text-[18px] font-bold">
            {{ t('webui.admin.emoji_storage_sheet.where') }}
          </h3>
          <div class="flex flex-col gap-2.5 pt-2 pb-2">
            <span class="flex items-baseline gap-2">
              <span class="font-display text-[26px] font-bold tabular-nums">
                {{ fileCount(summary.files) }}
              </span>
              <span class="text-small text-mute">{{ emojiBytes(summary.bytes) }}</span>
            </span>
            <span v-if="meter" class="flex h-2.5 gap-[3px] overflow-hidden rounded-full" aria-hidden="true">
              <span v-if="meter.here" class="rounded-full bg-ink" :style="{ flex: meter.here }" />
              <span v-if="meter.cloud" class="rounded-full bg-accent" :style="{ flex: meter.cloud }" />
            </span>
            <span class="flex flex-wrap gap-x-4 gap-y-1 text-small">
              <span class="inline-flex items-center gap-1.5">
                <span class="size-2.5 rounded-full bg-ink" aria-hidden="true" />
                <b class="font-semibold tabular-nums">{{ formatCount(summary.local.files) }}</b>
                <span class="text-mute">{{ t('webui.admin.emoji_storage_sheet.on_local') }}</span>
              </span>
              <span class="inline-flex items-center gap-1.5">
                <span class="size-2.5 rounded-full bg-accent" aria-hidden="true" />
                <b class="font-semibold tabular-nums">{{ formatCount(summary.cloud.files) }}</b>
                <span class="text-mute">{{ t('webui.admin.emoji_storage_sheet.on_cloud') }}</span>
              </span>
            </span>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.emoji_storage_sheet.move_to_cloud') }}</span>
              <span class="text-small text-mute">
                {{
                  data!.cloud_ready
                    ? t(
                        data!.target === 'cloud'
                          ? 'webui.admin.emoji_storage_sheet.local_target_cloud'
                          : 'webui.admin.emoji_storage_sheet.local_target_local',
                        { count: formatCount(summary.local.files) },
                        summary.local.files,
                      )
                    : t('webui.admin.emoji_storage_sheet.cloud_needed')
                }}
              </span>
            </span>
            <button
              type="button"
              :class="outline"
              :disabled="!data!.cloud_ready || !summary.local.files || running"
              @click="open('move-cloud')"
            >
              <AppIcon name="cloud-upload-outline" :size="16" />
              {{ t('webui.admin.emoji_storage_sheet.move') }}
            </button>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.emoji_storage_sheet.move_to_local') }}</span>
              <span class="text-small text-mute">
                {{
                  t(
                    'webui.admin.emoji_storage_sheet.cloud_files',
                    { count: formatCount(summary.cloud.files) },
                    summary.cloud.files,
                  )
                }}
              </span>
            </span>
            <button
              type="button"
              :class="outline"
              :disabled="!summary.cloud.files || running"
              @click="open('move-local')"
            >
              <AppIcon name="cloud-download-outline" :size="16" />
              {{ t('webui.admin.emoji_storage_sheet.move') }}
            </button>
          </div>
        </section>

        <section aria-labelledby="emoji-storage-limits" class="flex flex-col">
          <h3 id="emoji-storage-limits" class="font-display text-[18px] font-bold">
            {{ t('webui.admin.emoji_storage_sheet.limits') }}
          </h3>
          <form class="flex flex-col" @submit.prevent="saveLimits">
            <div class="flex items-center gap-4 py-3">
              <label for="emoji-limit" class="flex min-w-0 flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.emoji_storage_sheet.largest') }}</span>
                <span class="text-small text-mute">
                  {{ t('webui.admin.emoji_storage_sheet.largest_hint', { max: emojiBytes(settings.ceiling) }) }}
                </span>
              </label>
              <span class="relative w-[140px] shrink-0">
                <select
                  id="emoji-limit"
                  v-model="form.limit"
                  :class="selectClass"
                  class="h-10 bg-surface"
                  :disabled="!canEdit"
                >
                  <option v-for="value in settings.limits" :key="value" :value="value">{{ emojiBytes(value) }}</option>
                </select>
                <AppIcon name="chevron-down" :size="16" class="pointer-events-none absolute top-3 right-3" />
              </span>
            </div>
            <AdminSwitchRow
              v-model="form.shrink"
              :label="t('webui.admin.emoji_storage_sheet.shrink')"
              :hint="t('webui.admin.emoji_storage_sheet.shrink_hint', { size: form.shrink_size })"
              :disabled="!canEdit"
            />
            <div class="flex items-center gap-4 border-t border-line py-3">
              <label for="emoji-shrink-size" class="flex min-w-0 flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.emoji_storage_sheet.shrink_to') }}</span>
                <span class="text-small text-mute">{{ t('webui.admin.emoji_storage_sheet.shrink_to_hint') }}</span>
              </label>
              <span class="relative w-[140px] shrink-0">
                <select
                  id="emoji-shrink-size"
                  v-model="form.shrink_size"
                  :class="selectClass"
                  class="h-10 bg-surface"
                  :disabled="!canEdit"
                >
                  <option v-for="value in settings.sizes" :key="value" :value="value">{{ value }} × {{ value }}</option>
                </select>
                <AppIcon name="chevron-down" :size="16" class="pointer-events-none absolute top-3 right-3" />
              </span>
            </div>
            <AdminSwitchRow
              v-model="form.shrink_remote"
              :label="t('webui.admin.emoji_storage_sheet.shrink_remote')"
              :hint="t('webui.admin.emoji_storage_sheet.shrink_remote_hint', { example: ':shortcode:' })"
              :disabled="!canEdit"
            />
            <AdminSwitchRow
              v-model="form.webp_local"
              :label="t('webui.admin.emoji_storage_sheet.webp_local')"
              :hint="t('webui.admin.emoji_storage_sheet.webp_local_hint', { example: ':shortcode:' })"
              :disabled="!canEdit"
            />
            <p v-if="!canEdit" class="border-t border-line pt-3 text-small text-mute">
              {{ t('webui.admin.emoji_storage_sheet.staff_only') }}
            </p>
            <div
              v-else-if="limitsDirty || limitsSaved || limitsError"
              class="flex items-center gap-3 border-t border-line pt-3"
            >
              <span v-if="limitsError" class="flex-1 text-small text-like" role="alert">{{ limitsError }}</span>
              <span v-else-if="limitsSaved" class="flex-1 text-small text-mute" role="status">
                {{ t('webui.common.saved') }}
              </span>
              <span v-else class="flex-1" />
              <button
                v-if="limitsDirty"
                type="submit"
                :class="primaryButton"
                class="h-10"
                :disabled="limits.isPending.value"
              >
                {{
                  limits.isPending.value ? t('webui.common.saving') : t('webui.admin.emoji_storage_sheet.save_limits')
                }}
              </button>
            </div>
          </form>
        </section>

        <section aria-labelledby="emoji-storage-clean" class="flex flex-col">
          <h3 id="emoji-storage-clean" class="font-display text-[18px] font-bold">
            {{ t('webui.admin.emoji_storage_sheet.clean_up') }}
          </h3>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.emoji_storage_sheet.merge_duplicates') }}</span>
              <span class="text-small text-mute">
                {{
                  summary.unscanned
                    ? t(
                        'webui.admin.emoji_storage_sheet.unscanned',
                        { count: formatCount(summary.unscanned) },
                        summary.unscanned,
                      )
                    : summary.duplicates.groups
                      ? t(
                          'webui.admin.emoji_storage_sheet.duplicate_images',
                          { count: formatCount(summary.duplicates.groups) },
                          summary.duplicates.groups,
                        )
                      : t('webui.admin.emoji_storage_sheet.no_duplicates')
                }}
              </span>
            </span>
            <button
              v-if="summary.unscanned"
              type="button"
              :class="outline"
              :disabled="running || run.isPending.value"
              @click="check"
            >
              {{ t('webui.admin.emoji_storage_sheet.check_files') }}
            </button>
            <button
              v-else
              type="button"
              :class="outline"
              :disabled="!summary.duplicates.files || running"
              @click="open('merge')"
            >
              <AppIcon name="git-merge-outline" :size="16" />
              {{
                summary.duplicates.files
                  ? t(
                      'webui.admin.emoji_storage_sheet.merge_button',
                      { count: formatCount(summary.duplicates.files) },
                      summary.duplicates.files,
                    )
                  : t('webui.admin.emoji_storage_sheet.merge')
              }}
            </button>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.emoji_storage_sheet.clear_title') }}</span>
              <span class="text-small text-mute">
                {{
                  summary.remote.emoji
                    ? t('webui.admin.emoji_storage_sheet.remote_summary', {
                        emoji: emojiCount(summary.remote.emoji),
                        servers: serverCount(summary.remote.servers),
                      })
                    : t('webui.admin.emoji_storage_sheet.none_saved')
                }}
              </span>
            </span>
            <button type="button" :class="danger" :disabled="!summary.remote.emoji || running" @click="open('clear')">
              {{ t('webui.common.clear') }}
            </button>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.emoji_storage_sheet.remove_title') }}</span>
              <span class="text-small text-mute">{{ t('webui.admin.emoji_storage_sheet.remove_hint') }}</span>
            </span>
            <button type="button" :class="outline" :disabled="!servers.length || running" @click="open('remove')">
              {{ t('webui.admin.emoji_storage_sheet.choose') }}
            </button>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.emoji_storage_sheet.webp_title') }}</span>
              <span class="text-small text-mute">
                {{
                  summary.not_webp.all
                    ? t(
                        'webui.admin.emoji_storage_sheet.not_webp',
                        { count: formatCount(summary.not_webp.all), remote: formatCount(summary.not_webp.remote) },
                        summary.not_webp.all,
                      )
                    : t('webui.admin.emoji_storage_sheet.all_webp')
                }}
              </span>
            </span>
            <button type="button" :class="outline" :disabled="!summary.not_webp.all || running" @click="open('webp')">
              {{ t('webui.admin.emoji_storage_sheet.convert') }}
            </button>
          </div>
        </section>

        <p class="flex items-start gap-2 text-small text-mute">
          <AppIcon name="time-outline" :size="16" class="mt-0.5 shrink-0" />
          {{
            graceHours === 24
              ? t('webui.admin.emoji_storage_sheet.grace_day')
              : t('webui.admin.emoji_storage_sheet.grace_hours', { hours: graceHours })
          }}
        </p>
      </div>
    </section>
  </ModalShell>

  <ConfirmModal
    v-if="confirm && confirmCopy"
    :title="confirmCopy.title"
    :body="confirmCopy.body"
    :confirm-label="confirmCopy.label"
    :pending-label="t('webui.admin.emoji_storage_sheet.starting')"
    :tone="confirmCopy.danger ? 'danger' : 'default'"
    :pending="run.isPending.value"
    :disabled="confirmCopy.disabled"
    :error="confirmError"
    @confirm="confirmRun"
    @close="confirm = null"
  >
    <div
      v-if="moveOptions.length"
      role="radiogroup"
      :aria-label="t('webui.admin.emoji_storage_sheet.which_emoji')"
      class="flex flex-col"
    >
      <label
        v-for="option in moveOptions"
        :key="option.key"
        class="flex cursor-pointer items-center gap-3 border-t border-line py-3 first:border-t-0"
      >
        <input
          v-model="scope"
          type="radio"
          name="emoji-move-scope"
          :value="option.key"
          class="size-5 accent-[var(--color-ink)]"
        />
        <span class="flex-1">{{ option.label }}</span>
        <span class="text-small text-mute tabular-nums">{{ fileCount(option.count) }}</span>
      </label>
    </div>
    <ul
      v-else-if="confirm === 'remove'"
      class="m-0 flex max-h-[320px] list-none flex-col overflow-y-auto p-0"
      :aria-label="t('webui.admin.emoji_storage_sheet.servers')"
    >
      <li v-for="item in servers" :key="item.domain" class="border-t border-line first:border-t-0">
        <label class="flex cursor-pointer items-center gap-3 py-3">
          <input
            type="checkbox"
            :checked="domains.includes(item.domain)"
            class="size-5 accent-[var(--color-ink)]"
            @change="toggleDomain(item.domain)"
          />
          <span class="min-w-0 flex-1 truncate font-semibold">{{ item.domain }}</span>
          <span class="text-small text-mute tabular-nums">{{ emojiCount(item.emoji) }}</span>
        </label>
      </li>
    </ul>
    <p v-else-if="confirm === 'merge'" class="text-small text-mute">
      {{
        t('webui.admin.emoji_storage_sheet.frees', {
          size: emojiBytes(summary!.duplicates.bytes),
          domain: appConfig.domain,
        })
      }}
    </p>
  </ConfirmModal>
</template>
