<script setup lang="ts">
import { computed, ref, watch } from 'vue'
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
import { formatCount, formatDateTime, pluralize } from '@/utils/format'
import { primaryButton, secondaryButton, selectClass } from '@/utils/form'

const emit = defineEmits<{
  close: []
  changed: []
}>()

type Confirm = 'move-cloud' | 'move-local' | 'merge' | 'clear' | 'remove' | 'webp'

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

const ACTION_LABELS: Record<EmojiStorageAction, [string, string]> = {
  scan: ['Checking files', 'Checked'],
  move: ['Moving', 'Moved'],
  merge: ['Merging duplicates', 'Merged'],
  clear: ['Clearing emoji from other servers', 'Cleared'],
  remove: ['Removing emoji by server', 'Removed'],
  webp: ['Converting to WebP', 'Converted'],
}

function jobTitle(value: EmojiStorageRun): string {
  const [running_, done] = ACTION_LABELS[value.action]
  const where = value.params.to === 'local' ? 'this server' : 'cloud'
  if (value.state === 'running') {
    return value.action === 'move' ? `Moving to ${where}` : running_
  }
  if (value.state === 'failed') {
    return 'Stopped before it finished'
  }
  const count = value.done
  const noun =
    value.action === 'merge'
      ? pluralize(count, 'duplicate image', 'duplicate images')
      : value.action === 'scan'
        ? pluralize(count, 'file', 'files')
        : pluralize(count, 'emoji', 'emoji')
  if (value.action === 'webp') {
    const converted = Math.max(0, count - value.kept)
    return value.failed
      ? `Converted ${formatCount(converted)} of ${formatCount(count + value.failed)}`
      : `Converted ${pluralize(converted, 'file', 'files')} to WebP`
  }
  const suffix = value.action === 'move' ? ` to ${where}` : ''
  return value.failed
    ? `${done} ${formatCount(count)} of ${formatCount(count + value.failed)}${suffix}`
    : `${done} ${noun}${suffix}`
}

function jobDetail(value: EmojiStorageRun): string {
  if (value.state === 'running') {
    return 'Runs in the background. You can close this.'
  }
  const parts: string[] = []
  if (value.failed) {
    const names = value.failed_names.map((name) => `:${name}:`).join(', ')
    parts.push(`${names || 'Some files'} could not be read. They stay where they are.`)
  }
  if (value.action === 'webp' && value.kept) {
    parts.push(`${pluralize(value.kept, 'file stays', 'files stay')} as is, WebP was not smaller.`)
  }
  if (value.delete_at && !value.failed) {
    parts.push(`Old files are deleted ${formatDateTime(value.delete_at)}.`)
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
      { key: 'remote' as const, label: 'Emoji from other servers', count: s.not_webp.remote },
      { key: 'all' as const, label: 'Everything, with emoji made here', count: s.not_webp.all },
    ]
  }
  if (!s || (confirm.value !== 'move-cloud' && confirm.value !== 'move-local')) {
    return []
  }
  const side = confirm.value === 'move-cloud' ? s.local : s.cloud
  return [
    { key: 'local' as const, label: 'Emoji made here', count: side.files_here },
    { key: 'all' as const, label: 'Everything, with emoji from other servers', count: side.files },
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
        title: confirm.value === 'move-cloud' ? 'Move to cloud' : 'Move to this server',
        body: 'Files are copied first, then each emoji points at the new file. Posts keep working the whole time.',
        label: `Move ${pluralize(files, 'file', 'files')}`,
        disabled: files === 0,
        danger: false,
      }
    }
    case 'merge':
      return {
        title: `Merge ${pluralize(s.duplicates.groups, 'duplicate image', 'duplicate images')}`,
        body: 'Each image keeps one file. Every name stays and keeps working, and turning one off still only turns that name off.',
        label: `Merge, frees ${pluralize(s.duplicates.files, 'file', 'files')}`,
        disabled: s.duplicates.files === 0,
        danger: false,
      }
    case 'clear':
      return {
        title: 'Clear emoji from other servers',
        body: `${pluralize(s.remote.emoji, 'emoji', 'emoji')} from ${pluralize(s.remote.servers, 'server', 'servers')}. Posts show them as :shortcode: text until a post from that server uses them again, then they come back.`,
        label: `Clear ${formatCount(s.remote.emoji)}`,
        disabled: s.remote.emoji === 0,
        danger: true,
      }
    case 'webp': {
      const files = scope.value === 'all' ? s.not_webp.all : s.not_webp.remote
      return {
        title: 'Convert to WebP',
        body:
          scope.value === 'all'
            ? 'Emoji made here are sent to other servers too. A few servers may show WebP emoji as :shortcode: text.'
            : 'Emoji from other servers are only shown here, so converting them is safe.',
        label: `Convert ${pluralize(files, 'file', 'files')}`,
        disabled: files === 0,
        danger: false,
      }
    }
    default: {
      const count = servers.value.filter((item) => domains.value.includes(item.domain)).reduce((t, i) => t + i.emoji, 0)
      return {
        title: 'Remove by server',
        body: 'Their emoji come back if a post from that server uses them again.',
        label: count ? `Remove ${formatCount(count)}` : 'Remove',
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
      confirmError.value = getErrorMessage(error, 'That could not be started.')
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
      limitsError.value = getErrorMessage(error, 'The limits could not be saved.')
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
    label="Storage and limits"
    padding="p-0"
    panel="ml-auto h-full w-full max-w-[480px] self-stretch"
    @close="emit('close')"
  >
    <section class="flex h-full w-full flex-col bg-surface sm:rounded-l-tile" data-emoji-storage>
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Storage and limits</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div v-if="storage.isError.value && !data" class="flex flex-col gap-2 px-7 py-6">
        <p class="font-semibold">Storage details could not be loaded.</p>
        <button type="button" :class="secondaryButton" class="self-start" @click="storage.refetch()">Try again</button>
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
              {{ formatCount(job.done + job.failed) }} of {{ formatCount(job.total) }}
            </span>
            <IconButton
              v-else
              icon="close"
              label="Dismiss"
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
            aria-label="Progress"
          >
            <span
              class="block h-full rounded-full bg-ink transition-[width] motion-reduce:transition-none"
              :style="{ width: `${job.total ? Math.min(100, ((job.done + job.failed) / job.total) * 100) : 100}%` }"
            />
          </span>
          <span v-if="jobDetail(job)" class="text-small text-mute">{{ jobDetail(job) }}</span>
        </div>

        <section aria-labelledby="emoji-storage-where" class="flex flex-col">
          <h3 id="emoji-storage-where" class="font-display text-[18px] font-bold">Where files live</h3>
          <div class="flex flex-col gap-2.5 pt-2 pb-2">
            <span class="flex items-baseline gap-2">
              <span class="font-display text-[26px] font-bold tabular-nums">
                {{ pluralize(summary.files, 'file', 'files') }}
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
                <span class="text-mute">on this server</span>
              </span>
              <span class="inline-flex items-center gap-1.5">
                <span class="size-2.5 rounded-full bg-accent" aria-hidden="true" />
                <b class="font-semibold tabular-nums">{{ formatCount(summary.cloud.files) }}</b>
                <span class="text-mute">on cloud</span>
              </span>
            </span>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">Move to cloud</span>
              <span class="text-small text-mute">
                {{
                  data!.cloud_ready
                    ? `${pluralize(summary.local.files, 'file', 'files')} on this server. New emoji go to ${data!.target === 'cloud' ? 'cloud' : 'this server'}, like media.`
                    : 'Turn on cloud storage in Storage settings first.'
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
              Move
            </button>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">Move to this server</span>
              <span class="text-small text-mute">{{ pluralize(summary.cloud.files, 'file', 'files') }} on cloud.</span>
            </span>
            <button
              type="button"
              :class="outline"
              :disabled="!summary.cloud.files || running"
              @click="open('move-local')"
            >
              <AppIcon name="cloud-download-outline" :size="16" />
              Move
            </button>
          </div>
        </section>

        <section aria-labelledby="emoji-storage-limits" class="flex flex-col">
          <h3 id="emoji-storage-limits" class="font-display text-[18px] font-bold">Limits</h3>
          <form class="flex flex-col" @submit.prevent="saveLimits">
            <div class="flex items-center gap-4 py-3">
              <label for="emoji-limit" class="flex min-w-0 flex-1 flex-col">
                <span class="font-semibold">Largest file</span>
                <span class="text-small text-mute">
                  For uploads, copies and emoji from other servers. Staff can keep originals up to
                  {{ emojiBytes(settings.ceiling) }}.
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
              label="Shrink uploads and copies"
              :hint="`Resized to fit ${form.shrink_size} × ${form.shrink_size} and recompressed. Animated GIFs keep moving. You can keep the original per upload.`"
              :disabled="!canEdit"
            />
            <div class="flex items-center gap-4 border-t border-line py-3">
              <label for="emoji-shrink-size" class="flex min-w-0 flex-1 flex-col">
                <span class="font-semibold">Shrink to</span>
                <span class="text-small text-mute">The longest side. Most apps show emoji at 20 to 64 pixels.</span>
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
              label="Shrink emoji from other servers"
              hint="When off, ones over the limit are skipped and show as :shortcode: text. They are always saved as WebP."
              :disabled="!canEdit"
            />
            <AdminSwitchRow
              v-model="form.webp_local"
              label="Save emoji made here as WebP"
              hint="Smaller files when shrinking uploads and copies. A few servers may show them as :shortcode: text."
              :disabled="!canEdit"
            />
            <p v-if="!canEdit" class="border-t border-line pt-3 text-small text-mute">
              Only staff who can change settings can edit limits.
            </p>
            <div
              v-else-if="limitsDirty || limitsSaved || limitsError"
              class="flex items-center gap-3 border-t border-line pt-3"
            >
              <span v-if="limitsError" class="flex-1 text-small text-like" role="alert">{{ limitsError }}</span>
              <span v-else-if="limitsSaved" class="flex-1 text-small text-mute" role="status">Saved.</span>
              <span v-else class="flex-1" />
              <button
                v-if="limitsDirty"
                type="submit"
                :class="primaryButton"
                class="h-10"
                :disabled="limits.isPending.value"
              >
                {{ limits.isPending.value ? 'Saving' : 'Save limits' }}
              </button>
            </div>
          </form>
        </section>

        <section aria-labelledby="emoji-storage-clean" class="flex flex-col">
          <h3 id="emoji-storage-clean" class="font-display text-[18px] font-bold">Clean up</h3>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">Merge duplicates</span>
              <span class="text-small text-mute">
                {{
                  summary.unscanned
                    ? `${pluralize(summary.unscanned, 'file has', 'files have')} not been checked yet.`
                    : summary.duplicates.groups
                      ? `${pluralize(summary.duplicates.groups, 'image is', 'images are')} saved more than once. Every name keeps working.`
                      : 'No image is saved twice.'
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
              Check files
            </button>
            <button
              v-else
              type="button"
              :class="outline"
              :disabled="!summary.duplicates.files || running"
              @click="open('merge')"
            >
              <AppIcon name="git-merge-outline" :size="16" />
              {{ summary.duplicates.files ? `Merge ${pluralize(summary.duplicates.files, 'file', 'files')}` : 'Merge' }}
            </button>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">Clear emoji from other servers</span>
              <span class="text-small text-mute">
                {{
                  summary.remote.emoji
                    ? `${pluralize(summary.remote.emoji, 'emoji', 'emoji')} from ${pluralize(summary.remote.servers, 'server', 'servers')}. They come back when a post uses them.`
                    : 'None saved right now.'
                }}
              </span>
            </span>
            <button type="button" :class="danger" :disabled="!summary.remote.emoji || running" @click="open('clear')">
              Clear
            </button>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">Remove by server</span>
              <span class="text-small text-mute">Pick servers and remove only their emoji.</span>
            </span>
            <button type="button" :class="outline" :disabled="!servers.length || running" @click="open('remove')">
              Choose
            </button>
          </div>
          <div :class="row">
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">Convert to WebP</span>
              <span class="text-small text-mute">
                {{
                  summary.not_webp.all
                    ? `${pluralize(summary.not_webp.all, 'file is', 'files are')} PNG, GIF or JPEG, ${formatCount(summary.not_webp.remote)} from other servers.`
                    : 'Every file is WebP.'
                }}
              </span>
            </span>
            <button type="button" :class="outline" :disabled="!summary.not_webp.all || running" @click="open('webp')">
              Convert
            </button>
          </div>
        </section>

        <p class="flex items-start gap-2 text-small text-mute">
          <AppIcon name="time-outline" :size="16" class="mt-0.5 shrink-0" />
          Old files are kept for {{ graceHours === 24 ? 'a day' : `${graceHours} hours` }} after a move, merge or clear,
          so cached posts and profiles keep loading.
        </p>
      </div>
    </section>
  </ModalShell>

  <ConfirmModal
    v-if="confirm && confirmCopy"
    :title="confirmCopy.title"
    :body="confirmCopy.body"
    :confirm-label="confirmCopy.label"
    pending-label="Starting"
    :tone="confirmCopy.danger ? 'danger' : 'default'"
    :pending="run.isPending.value"
    :disabled="confirmCopy.disabled"
    :error="confirmError"
    @confirm="confirmRun"
    @close="confirm = null"
  >
    <div v-if="moveOptions.length" role="radiogroup" aria-label="Which emoji" class="flex flex-col">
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
        <span class="text-small text-mute tabular-nums">{{ pluralize(option.count, 'file', 'files') }}</span>
      </label>
    </div>
    <ul
      v-else-if="confirm === 'remove'"
      class="m-0 flex max-h-[320px] list-none flex-col overflow-y-auto p-0"
      aria-label="Servers"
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
          <span class="text-small text-mute tabular-nums">{{ pluralize(item.emoji, 'emoji', 'emoji') }}</span>
        </label>
      </li>
    </ul>
    <p v-else-if="confirm === 'merge'" class="text-small text-mute">
      Frees about {{ emojiBytes(summary!.duplicates.bytes) }} on {{ appConfig.domain }}'s storage.
    </p>
  </ConfirmModal>
</template>
