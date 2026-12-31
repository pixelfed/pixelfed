<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AdminMediaPreview from '@/components/admin/AdminMediaPreview.vue'
import AutospamWordsModal from '@/components/admin/AutospamWordsModal.vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useAdminSession } from '@/composables/useAdmin'
import {
  useAutospam,
  useAutospamAction,
  useAutospamSettings,
  useAutospamStats,
  useTrainAutospam,
} from '@/composables/useAdminModeration'
import { getErrorMessage } from '@/lib/http'
import type { AutospamAction, AutospamItem, AutospamKind, AutospamStatus } from '@/types/admin'
import { compactNumber, signalLabel } from '@/utils/admin'
import { secondaryButton, textButton } from '@/utils/form'
import { formatCount, pluralize, timeAgo } from '@/utils/format'

const route = useRoute()
const router = useRouter()
const { session, can } = useAdminSession()

const status = ref<AutospamStatus>('held')
const kind = ref<AutospamKind>('all')
const list = useAutospam(status, kind)
const stats = useAutospamStats()
const act = useAutospamAction()
const train = useTrainAutospam()
const saveSettings = useAutospamSettings()

const items = computed<AutospamItem[]>(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const kinds = computed(() => list.data.value?.pages[0]?.kinds ?? { all: 0, post: 0, comment: 0 })
const settings = computed(() => stats.data.value?.settings ?? null)
const training = computed(() => stats.data.value?.training ?? null)
const highlight = computed(() => (typeof route.query.id === 'string' ? route.query.id : null))

const notice = ref('')
const pendingId = ref<string | null>(null)
const error = ref<{ id: string; message: string } | null>(null)
const confirming = ref<{ item: AutospamItem; action: AutospamAction } | null>(null)
const confirmError = ref('')
const settingsOpen = ref(false)
const wordsOpen = ref(useRoute().query.words === '1')

function openWords() {
  settingsOpen.value = false
  wordsOpen.value = true
}

function closeWords() {
  wordsOpen.value = false
  const url = new URL(window.location.href)
  if (url.searchParams.has('words')) {
    url.searchParams.delete('words')
    window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
  }
}
const settingsError = ref('')
const trainMessage = ref('')
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const statusTabs = [
  { key: 'held' as const, label: 'Held' },
  { key: 'spam' as const, label: 'Spam' },
  { key: 'released' as const, label: 'Released' },
]

const chips = computed(() =>
  (
    [
      ['all', 'All'],
      ['post', 'Posts'],
      ['comment', 'Comments'],
    ] as const
  ).map(([key, label]) => ({ key, label, count: kinds.value[key], on: kind.value === key })),
)

const tiles = computed(() => {
  const s = stats.data.value
  if (!s) {
    return null
  }
  const decided = s.confirmed_month + s.released_month
  return {
    held: compactNumber(s.held),
    heldNote: s.held_day ? `${formatCount(s.held_day)} in the last day` : 'None in the last day',
    confirmed: compactNumber(s.confirmed_month),
    released: compactNumber(s.released_month),
    releasedNote:
      s.accuracy === null || !decided
        ? 'No decisions in the last 30 days'
        : `Autospam was right ${s.accuracy}% of the time`,
    examples: compactNumber(s.training.examples),
    trainingNote:
      s.training.examples < s.training.minimum
        ? `Needs ${formatCount(s.training.minimum - s.training.examples)} more to train`
        : s.training.last_run_at
          ? `confirmed spam posts · last trained ${timeAgo(s.training.last_run_at)}`
          : 'confirmed spam posts · not trained yet',
  }
})

const canTrain = computed(
  () =>
    !!training.value &&
    training.value.examples >= training.value.minimum &&
    !training.value.cooling_down &&
    !train.isPending.value,
)

const confirmCopy = computed(() => {
  const target = confirming.value
  if (!target) {
    return null
  }
  const who = `@${target.item.account?.acct ?? 'this account'}`
  if (target.action === 'block_delete_account') {
    return {
      title: 'Delete and block signup IP',
      body: `${who} will be deleted, and new signups from the IP address they joined from are blocked. This cannot be undone.`,
      confirm: 'Delete and block',
    }
  }
  return {
    title: 'Delete account',
    body: `${who} and everything they posted will be deleted. This cannot be undone.`,
    confirm: 'Delete account',
  }
})

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function doneText(item: AutospamItem, action: AutospamAction, closed: number): string {
  const who = `@${item.account?.acct ?? 'this account'}`
  switch (action) {
    case 'spam':
      return `Marked the ${item.kind} from ${who} as spam.`
    case 'not_spam':
      return `Released the ${item.kind} from ${who}.`
    case 'spam_account':
      return `Marked ${pluralize(closed, 'held item', 'held items')} from ${who} as spam.`
    case 'not_spam_account':
      return `Released ${pluralize(closed, 'held item', 'held items')} from ${who}.`
    default:
      return `${who} is being deleted.`
  }
}

function decide(item: AutospamItem, action: AutospamAction) {
  if (action === 'delete_account' || action === 'block_delete_account') {
    confirmError.value = ''
    confirming.value = { item, action }
    return
  }
  perform(item, action)
}

function perform(item: AutospamItem, action: AutospamAction) {
  if (pendingId.value) {
    return
  }
  pendingId.value = item.id
  error.value = null
  confirmError.value = ''
  act.mutate(
    { id: item.id, action, accountId: item.account?.id ?? null },
    {
      onSuccess: (result) => {
        confirming.value = null
        showNotice(doneText(item, action, result.closed))
      },
      onError: (err) => {
        const message = getErrorMessage(err, 'That did not work. Try again.')
        if (confirming.value) {
          confirmError.value = message
        } else {
          error.value = { id: item.id, message }
        }
      },
      onSettled: () => {
        pendingId.value = null
      },
    },
  )
}

function confirmRun() {
  if (confirming.value) {
    perform(confirming.value.item, confirming.value.action)
  }
}

function runTraining() {
  trainMessage.value = ''
  train.mutate(undefined, {
    onSuccess: () => (trainMessage.value = 'Training started. It runs in the background.'),
    onError: (err) => (trainMessage.value = getErrorMessage(err, 'Training could not start.')),
  })
}

function toggleSetting(key: 'enabled' | 'filter', value: boolean) {
  settingsError.value = ''
  saveSettings.mutate(
    { [key]: value },
    {
      onError: (err) => (settingsError.value = getErrorMessage(err, 'That change could not be saved.')),
    },
  )
}

function verdictText(item: AutospamItem): string {
  const when = item.decided_at ? timeAgo(item.decided_at) : ''
  return item.verdict === 'spam' ? `Marked as spam ${when}` : `Released ${when}`
}

async function focusHighlight() {
  if (!highlight.value) {
    return
  }
  await nextTick()
  document.getElementById(`autospam-${highlight.value}`)?.scrollIntoView({ block: 'center' })
}

watch(
  () => items.value.length,
  (length, previous) => {
    if (length && !previous) {
      focusHighlight()
    }
  },
)

watch(status, () => {
  error.value = null
  if (highlight.value) {
    router.replace({ query: {} })
  }
})

onMounted(focusHighlight)
onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Autospam</h1>
        <p class="text-body-lg text-ink-soft">Posts and comments held before anyone saw them</p>
      </div>
      <button type="button" :class="secondaryButton" :disabled="!settings" @click="settingsOpen = true">
        Settings
      </button>
    </div>

    <div
      v-if="settings && !settings.enabled"
      class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[24px] bg-tile px-6 py-4"
    >
      <span class="flex-1 text-body-lg">Autospam is off, so new posts are not checked.</span>
      <button
        type="button"
        class="inline-flex h-10 items-center rounded-full bg-primary px-5 text-body font-semibold text-on-primary disabled:opacity-40"
        :disabled="saveSettings.isPending.value"
        @click="toggleSetting('enabled', true)"
      >
        Turn on
      </button>
    </div>

    <div class="grid grid-cols-2 gap-2.5 sm:gap-3.5 xl:grid-cols-4" :aria-busy="!tiles">
      <template v-if="tiles">
        <section aria-label="Held now" class="flex flex-col gap-1.5 rounded-[32px] bg-ink p-5 text-bg sm:p-[26px]">
          <span class="text-body font-semibold opacity-75">Held now</span>
          <span
            class="font-display text-[36px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[48px]"
          >
            {{ tiles.held }}
          </span>
          <span class="text-body opacity-75">{{ tiles.heldNote }}</span>
        </section>
        <section aria-label="Marked as spam" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-5 sm:p-[26px]">
          <span class="text-label text-mute">Marked as spam</span>
          <span
            class="font-display text-[36px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[48px]"
          >
            {{ tiles.confirmed }}
          </span>
          <span class="text-body text-ink-soft">by staff in the last 30 days</span>
        </section>
        <section aria-label="Released by staff" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-5 sm:p-[26px]">
          <span class="text-label text-mute">Released by staff</span>
          <span
            class="font-display text-[36px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[48px]"
          >
            {{ tiles.released }}
          </span>
          <span class="text-body text-ink-soft">{{ tiles.releasedNote }}</span>
        </section>
        <section aria-label="Training" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-5 sm:p-[26px]">
          <span class="text-label text-mute">Trained on</span>
          <span
            class="font-display text-[36px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[48px]"
          >
            {{ tiles.examples }}
          </span>
          <span class="text-body text-ink-soft">{{ tiles.trainingNote }}</span>
          <span class="mt-auto flex flex-wrap items-center gap-x-3">
            <button v-if="can('autospam')" type="button" :class="textButton" :disabled="!canTrain" @click="runTraining">
              {{ train.isPending.value ? 'Starting' : training?.cooling_down ? 'Trained recently' : 'Train now' }}
            </button>
            <span v-if="trainMessage" class="text-small text-mute" role="status">{{ trainMessage }}</span>
          </span>
        </section>
      </template>
      <template v-else>
        <div v-for="n in 4" :key="n" class="h-[168px] rounded-[32px] bg-tile" />
      </template>
    </div>

    <div class="flex flex-wrap items-center gap-x-4 gap-y-2.5">
      <div role="group" aria-label="Filter by type" class="flex flex-wrap gap-1.5">
        <button
          v-for="chip in chips"
          :key="chip.key"
          type="button"
          :aria-pressed="chip.on"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
          :class="chip.on ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft hover:bg-tile'"
          @click="kind = chip.key"
        >
          {{ chip.label }}
          <span class="opacity-60">{{ formatCount(chip.count) }}</span>
        </button>
      </div>
      <p
        v-if="notice"
        role="status"
        class="inline-flex h-10 items-center rounded-full bg-tile px-4 text-body font-semibold"
      >
        {{ notice }}
      </p>
      <span class="flex-1" />
      <SegmentedTabs v-model="status" :options="statusTabs" label="Show" variant="pill" />
    </div>

    <div v-if="list.isError.value && !items.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Held posts could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>

    <div
      v-else-if="list.isPending.value"
      class="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-3.5"
      aria-busy="true"
    >
      <div v-for="n in 8" :key="n" class="h-[380px] rounded-[28px] bg-tile" />
    </div>

    <div v-else-if="!items.length" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
      <span class="font-display text-title">Nothing {{ status === 'held' ? 'held' : 'here' }}</span>
      <span class="text-body text-mute">
        {{
          status === 'held'
            ? 'New catches show up as soon as autospam holds them.'
            : 'Decisions from the last while show up here.'
        }}
      </span>
    </div>

    <template v-else>
      <div class="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-3.5">
        <article
          v-for="item in items"
          :id="`autospam-${item.id}`"
          :key="item.id"
          :aria-label="`${item.kind === 'post' ? 'Post' : 'Comment'} by @${item.account?.acct ?? 'deleted account'}`"
          class="flex scroll-mt-24 flex-col gap-3 rounded-[28px] bg-tile p-3.5"
          :class="highlight === item.id ? 'ring-2 ring-accent' : ''"
        >
          <AdminMediaPreview
            v-if="item.status?.media.length"
            :media="item.status.media"
            :sensitive="item.status.sensitive"
            rounded="rounded-[18px]"
          />
          <p
            v-else
            class="m-0 min-h-[120px] rounded-[18px] bg-surface px-[18px] py-4 text-[18px] leading-[1.35] break-words"
          >
            <EmojiText v-if="item.text" :text="item.text" :emojis="item.status?.emojis" />
            <template v-else>No text</template>
          </p>
          <div class="flex items-center gap-2.5 px-1">
            <Avatar :src="item.account?.avatar ?? null" :name="item.account?.acct ?? 'Deleted account'" :size="28" />
            <a
              v-if="item.account?.url"
              :href="item.account.url"
              target="_blank"
              rel="noopener"
              class="min-w-0 flex-1 truncate font-semibold"
            >
              @{{ item.account.acct }}
            </a>
            <span v-else class="min-w-0 flex-1 truncate font-semibold">Deleted account</span>
            <span class="shrink-0 text-caption text-mute">
              {{ item.kind === 'post' ? 'Post' : 'Comment' }} · {{ timeAgo(item.held_at, 'short') }}
            </span>
          </div>
          <p v-if="item.status?.media.length && item.text" class="m-0 line-clamp-3 px-1 text-body text-ink-soft">
            <EmojiText :text="item.text" :emojis="item.status?.emojis" />
          </p>
          <p v-if="item.gone" class="m-0 px-1 text-small text-mute">The post was deleted after it was held.</p>
          <ul v-if="item.signals.length" aria-label="Why it was held" class="m-0 flex list-none flex-wrap gap-1 px-1">
            <li
              v-for="signal in item.signals"
              :key="signal.key"
              class="inline-flex h-[26px] items-center rounded-full bg-surface px-2.5 text-caption font-semibold text-ink-soft"
            >
              {{ signalLabel(signal) }}
            </li>
          </ul>
          <p v-if="item.appealed" class="m-0 px-1 text-small font-semibold text-accent">They appealed this hold</p>

          <div v-if="item.verdict === null" class="mt-auto flex flex-col gap-1.5">
            <div class="flex gap-1.5">
              <button
                type="button"
                class="h-10 flex-1 rounded-full bg-primary text-body font-semibold text-on-primary disabled:opacity-40"
                :disabled="!!pendingId"
                @click="decide(item, 'spam')"
              >
                {{ pendingId === item.id ? 'Saving' : 'Spam' }}
              </button>
              <button
                type="button"
                class="h-10 flex-1 rounded-full bg-surface text-body font-semibold text-ink disabled:opacity-40"
                :disabled="!!pendingId || item.gone"
                @click="decide(item, 'not_spam')"
              >
                Not spam
              </button>
              <DropdownMenu label="More decisions" :width="300" :title="`@${item.account?.acct ?? ''}`">
                <template #trigger="{ toggle, expanded }">
                  <IconButton
                    icon="ellipsis-horizontal"
                    label="More decisions"
                    :size="20"
                    aria-haspopup="menu"
                    :aria-expanded="expanded"
                    @click="toggle"
                  />
                </template>
                <DropdownItem @select="decide(item, 'spam_account')">Spam, and everything held from them</DropdownItem>
                <DropdownItem :disabled="item.gone" @select="decide(item, 'not_spam_account')">
                  Not spam, release everything from them
                </DropdownItem>
                <template v-if="can('users.act') && settings?.account_deletion">
                  <DropdownItem tone="danger" divided @select="decide(item, 'delete_account')">
                    Delete account
                  </DropdownItem>
                  <DropdownItem tone="danger" @select="decide(item, 'block_delete_account')">
                    Delete and block signup IP
                  </DropdownItem>
                </template>
              </DropdownMenu>
            </div>
            <p v-if="error?.id === item.id" class="m-0 px-1 text-small text-like" role="alert">{{ error.message }}</p>
          </div>
          <p v-else class="m-0 mt-auto px-1 pb-1 text-body font-semibold">{{ verdictText(item) }}</p>
        </article>
      </div>
      <button
        v-if="list.hasNextPage.value"
        type="button"
        :class="textButton"
        class="self-center"
        :disabled="list.isFetchingNextPage.value"
        @click="list.fetchNextPage()"
      >
        {{ list.isFetchingNextPage.value ? 'Loading' : 'Show more' }}
      </button>
    </template>

    <ConfirmModal
      v-if="confirming && confirmCopy"
      :title="confirmCopy.title"
      :body="confirmCopy.body"
      :confirm-label="confirmCopy.confirm"
      pending-label="Working"
      tone="danger"
      :pending="!!pendingId"
      :error="confirmError"
      @confirm="confirmRun"
      @close="confirming = null"
    />

    <ModalShell v-if="settingsOpen && settings" label="Autospam settings" @close="settingsOpen = false">
      <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
        <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
          <h2 class="truncate font-display text-title-sm">Autospam settings</h2>
          <IconButton icon="close" label="Close" @click="settingsOpen = false" />
        </header>
        <div class="flex flex-col overflow-y-auto px-7 py-3">
          <SwitchRow
            label="Hold suspicious posts"
            hint="Public posts with links from new accounts wait for review"
            :model-value="settings.enabled"
            :disabled="saveSettings.isPending.value"
            @update:model-value="toggleSetting('enabled', $event)"
          />
          <div class="border-t border-line">
            <SwitchRow
              label="Use the trained filter"
              :hint="
                settings.filter_ready
                  ? 'Also hold posts that read like spam you confirmed before'
                  : 'Train autospam first. It needs confirmed spam to learn from.'
              "
              :model-value="settings.filter"
              :disabled="saveSettings.isPending.value || (!settings.filter_ready && !settings.filter)"
              @update:model-value="toggleSetting('filter', $event)"
            />
          </div>
          <p v-if="settingsError" class="pb-2 text-small text-like" role="alert">{{ settingsError }}</p>
          <button
            type="button"
            class="inline-flex min-h-touch items-center gap-1.5 border-t border-line text-small font-semibold text-accent"
            @click="openWords"
          >
            Custom words
          </button>
        </div>
      </div>
    </ModalShell>
    <AutospamWordsModal v-if="wordsOpen" @close="closeWords" />
  </div>
</template>
