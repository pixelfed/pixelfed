<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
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
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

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

const statusTabs = computed(() => [
  { key: 'held' as const, label: t('webui.admin.autospam.tab_held') },
  { key: 'spam' as const, label: t('webui.admin.autospam.spam') },
  { key: 'released' as const, label: t('webui.admin.autospam.tab_released') },
])

const chips = computed(() =>
  (
    [
      ['all', t('webui.common.all')],
      ['post', t('webui.common.posts')],
      ['comment', t('webui.common.comments')],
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
    heldNote: s.held_day
      ? t('webui.admin.autospam.held_day', { count: formatCount(s.held_day) })
      : t('webui.admin.autospam.held_day_none'),
    confirmed: compactNumber(s.confirmed_month),
    released: compactNumber(s.released_month),
    releasedNote:
      s.accuracy === null || !decided
        ? t('webui.admin.autospam.accuracy_none')
        : t('webui.admin.autospam.accuracy', { percent: s.accuracy }),
    examples: compactNumber(s.training.examples),
    trainingNote:
      s.training.examples < s.training.minimum
        ? t('webui.admin.autospam.needs_more', { count: formatCount(s.training.minimum - s.training.examples) })
        : s.training.last_run_at
          ? t('webui.admin.autospam.trained_at', { time: timeAgo(s.training.last_run_at) })
          : t('webui.admin.autospam.not_trained'),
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
  const who = `@${target.item.account?.acct ?? t('webui.admin.autospam.this_account')}`
  if (target.action === 'block_delete_account') {
    return {
      title: t('webui.admin.autospam.block_delete_title'),
      body: t('webui.admin.autospam.block_delete_body', { who }),
      confirm: t('webui.admin.autospam.block_delete_confirm'),
    }
  }
  return {
    title: t('webui.admin.autospam.delete_account'),
    body: t('webui.admin.autospam.delete_body', { who }),
    confirm: t('webui.admin.autospam.delete_account'),
  }
})

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function doneText(item: AutospamItem, action: AutospamAction, closed: number): string {
  const who = `@${item.account?.acct ?? t('webui.admin.autospam.this_account')}`
  switch (action) {
    case 'spam':
      return t(
        item.kind === 'post' ? 'webui.admin.autospam.notice_spam_post' : 'webui.admin.autospam.notice_spam_comment',
        { who },
      )
    case 'not_spam':
      return t(
        item.kind === 'post'
          ? 'webui.admin.autospam.notice_released_post'
          : 'webui.admin.autospam.notice_released_comment',
        { who },
      )
    case 'spam_account':
      return t('webui.admin.autospam.notice_spam_account', { count: formatCount(closed), who }, closed)
    case 'not_spam_account':
      return t('webui.admin.autospam.notice_released_account', { count: formatCount(closed), who }, closed)
    default:
      return t('webui.admin.autospam.notice_deleting', { who })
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
        const message = getErrorMessage(err, t('webui.admin.autospam.action_failed'))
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
    onSuccess: () => (trainMessage.value = t('webui.admin.autospam.train_started')),
    onError: (err) => (trainMessage.value = getErrorMessage(err, t('webui.admin.autospam.train_failed'))),
  })
}

function toggleSetting(key: 'enabled' | 'filter', value: boolean) {
  settingsError.value = ''
  saveSettings.mutate(
    { [key]: value },
    {
      onError: (err) => (settingsError.value = getErrorMessage(err, t('webui.admin.autospam.setting_failed'))),
    },
  )
}

function verdictText(item: AutospamItem): string {
  const when = item.decided_at ? timeAgo(item.decided_at) : ''
  return item.verdict === 'spam'
    ? t('webui.admin.autospam.verdict_spam', { when })
    : t('webui.admin.autospam.verdict_released', { when })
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
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.autospam.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.autospam.subtitle') }}</p>
      </div>
      <button type="button" :class="secondaryButton" :disabled="!settings" @click="settingsOpen = true">
        {{ t('webui.common.settings') }}
      </button>
    </div>

    <div
      v-if="settings && !settings.enabled"
      class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[24px] bg-tile px-6 py-4"
    >
      <span class="flex-1 text-body-lg">{{ t('webui.admin.autospam.off_notice') }}</span>
      <button
        type="button"
        class="inline-flex h-10 items-center rounded-full bg-ink px-5 text-body font-semibold text-bg disabled:opacity-40"
        :disabled="saveSettings.isPending.value"
        @click="toggleSetting('enabled', true)"
      >
        {{ t('webui.admin.autospam.turn_on') }}
      </button>
    </div>

    <div class="grid grid-cols-2 gap-2.5 sm:gap-3.5 xl:grid-cols-4" :aria-busy="!tiles">
      <template v-if="tiles">
        <section
          :aria-label="t('webui.admin.autospam.tile_held')"
          class="flex flex-col gap-1.5 rounded-[32px] bg-ink p-5 text-bg sm:p-[26px]"
        >
          <span class="text-body font-semibold opacity-75">{{ t('webui.admin.autospam.tile_held') }}</span>
          <span
            class="font-display text-[36px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[48px]"
          >
            {{ tiles.held }}
          </span>
          <span class="text-body opacity-75">{{ tiles.heldNote }}</span>
        </section>
        <section
          :aria-label="t('webui.admin.autospam.tile_confirmed')"
          class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-5 sm:p-[26px]"
        >
          <span class="text-label text-mute">{{ t('webui.admin.autospam.tile_confirmed') }}</span>
          <span
            class="font-display text-[36px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[48px]"
          >
            {{ tiles.confirmed }}
          </span>
          <span class="text-body text-ink-soft">{{ t('webui.admin.autospam.tile_confirmed_note') }}</span>
        </section>
        <section
          :aria-label="t('webui.admin.autospam.tile_released')"
          class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-5 sm:p-[26px]"
        >
          <span class="text-label text-mute">{{ t('webui.admin.autospam.tile_released') }}</span>
          <span
            class="font-display text-[36px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[48px]"
          >
            {{ tiles.released }}
          </span>
          <span class="text-body text-ink-soft">{{ tiles.releasedNote }}</span>
        </section>
        <section
          :aria-label="t('webui.admin.autospam.tile_training_label')"
          class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-5 sm:p-[26px]"
        >
          <span class="text-label text-mute">{{ t('webui.admin.autospam.tile_trained') }}</span>
          <span
            class="font-display text-[36px] leading-none font-extrabold tracking-[-0.05em] tabular-nums sm:text-[48px]"
          >
            {{ tiles.examples }}
          </span>
          <span class="text-body text-ink-soft">{{ tiles.trainingNote }}</span>
          <span class="mt-auto flex flex-wrap items-center gap-x-3">
            <button v-if="can('autospam')" type="button" :class="textButton" :disabled="!canTrain" @click="runTraining">
              {{
                train.isPending.value
                  ? t('webui.admin.autospam.train_starting')
                  : training?.cooling_down
                    ? t('webui.admin.autospam.train_cooling')
                    : t('webui.admin.autospam.train_now')
              }}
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
      <div role="group" :aria-label="t('webui.admin.autospam.filter_label')" class="flex flex-wrap gap-1.5">
        <button
          v-for="chip in chips"
          :key="chip.key"
          type="button"
          :aria-pressed="chip.on"
          class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
          :class="chip.on ? 'bg-ink text-bg' : 'border border-edge text-ink-soft hover:bg-tile'"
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
      <SegmentedTabs v-model="status" :options="statusTabs" :label="t('webui.common.show')" variant="pill" />
    </div>

    <div v-if="list.isError.value && !items.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.autospam.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div
      v-else-if="list.isPending.value"
      class="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-3.5"
      aria-busy="true"
    >
      <div v-for="n in 8" :key="n" class="h-[380px] rounded-[28px] bg-tile" />
    </div>

    <div v-else-if="!items.length" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
      <span class="font-display text-title">
        {{ status === 'held' ? t('webui.admin.autospam.empty_held_title') : t('webui.admin.autospam.empty_title') }}
      </span>
      <span class="text-body text-mute">
        {{
          status === 'held' ? t('webui.admin.autospam.empty_held_body') : t('webui.admin.autospam.empty_decided_body')
        }}
      </span>
    </div>

    <template v-else>
      <div class="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-3.5">
        <article
          v-for="item in items"
          :id="`autospam-${item.id}`"
          :key="item.id"
          :aria-label="
            t(
              item.kind === 'post' ? 'webui.admin.autospam.item_post_label' : 'webui.admin.autospam.item_comment_label',
              {
                acct: item.account?.acct ?? t('webui.admin.autospam.deleted_account_handle'),
              },
            )
          "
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
            <template v-else>{{ t('webui.admin.autospam.no_text') }}</template>
          </p>
          <div class="flex items-center gap-2.5 px-1">
            <Avatar
              :src="item.account?.avatar ?? null"
              :name="item.account?.acct ?? t('webui.admin.autospam.deleted_account')"
              :size="28"
            />
            <a
              v-if="item.account?.url"
              :href="item.account.url"
              target="_blank"
              rel="noopener"
              class="min-w-0 flex-1 truncate font-semibold"
            >
              @{{ item.account.acct }}
            </a>
            <span v-else class="min-w-0 flex-1 truncate font-semibold">
              {{ t('webui.admin.autospam.deleted_account') }}
            </span>
            <span class="shrink-0 text-caption text-mute">
              {{
                t(item.kind === 'post' ? 'webui.admin.autospam.meta_post' : 'webui.admin.autospam.meta_comment', {
                  time: timeAgo(item.held_at, 'short'),
                })
              }}
            </span>
          </div>
          <p v-if="item.status?.media.length && item.text" class="m-0 line-clamp-3 px-1 text-body text-ink-soft">
            <EmojiText :text="item.text" :emojis="item.status?.emojis" />
          </p>
          <p v-if="item.gone" class="m-0 px-1 text-small text-mute">{{ t('webui.admin.autospam.post_gone') }}</p>
          <ul
            v-if="item.signals.length"
            :aria-label="t('webui.admin.autospam.signals_label')"
            class="m-0 flex list-none flex-wrap gap-1 px-1"
          >
            <li
              v-for="signal in item.signals"
              :key="signal.key"
              class="inline-flex h-[26px] items-center rounded-full bg-surface px-2.5 text-caption font-semibold text-ink-soft"
            >
              {{ signalLabel(signal) }}
            </li>
          </ul>
          <p v-if="item.appealed" class="m-0 px-1 text-small font-semibold text-accent">
            {{ t('webui.admin.autospam.appealed') }}
          </p>

          <div v-if="item.verdict === null" class="mt-auto flex flex-col gap-1.5">
            <div class="flex gap-1.5">
              <button
                type="button"
                class="h-10 flex-1 rounded-full bg-ink text-body font-semibold text-bg disabled:opacity-40"
                :disabled="!!pendingId"
                @click="decide(item, 'spam')"
              >
                {{ pendingId === item.id ? t('webui.common.saving') : t('webui.admin.autospam.spam') }}
              </button>
              <button
                type="button"
                class="h-10 flex-1 rounded-full bg-surface text-body font-semibold text-ink disabled:opacity-40"
                :disabled="!!pendingId || item.gone"
                @click="decide(item, 'not_spam')"
              >
                {{ t('webui.admin.autospam.not_spam') }}
              </button>
              <DropdownMenu
                :label="t('webui.admin.autospam.more_decisions')"
                :width="300"
                :title="`@${item.account?.acct ?? ''}`"
              >
                <template #trigger="{ toggle, expanded }">
                  <IconButton
                    icon="ellipsis-horizontal"
                    :label="t('webui.admin.autospam.more_decisions')"
                    :size="20"
                    aria-haspopup="menu"
                    :aria-expanded="expanded"
                    @click="toggle"
                  />
                </template>
                <DropdownItem @select="decide(item, 'spam_account')">
                  {{ t('webui.admin.autospam.spam_account') }}
                </DropdownItem>
                <DropdownItem :disabled="item.gone" @select="decide(item, 'not_spam_account')">
                  {{ t('webui.admin.autospam.not_spam_account') }}
                </DropdownItem>
                <template v-if="can('users.act') && settings?.account_deletion">
                  <DropdownItem tone="danger" divided @select="decide(item, 'delete_account')">
                    {{ t('webui.admin.autospam.delete_account') }}
                  </DropdownItem>
                  <DropdownItem tone="danger" @select="decide(item, 'block_delete_account')">
                    {{ t('webui.admin.autospam.block_delete_title') }}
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
        {{ list.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.show_more') }}
      </button>
    </template>

    <ConfirmModal
      v-if="confirming && confirmCopy"
      :title="confirmCopy.title"
      :body="confirmCopy.body"
      :confirm-label="confirmCopy.confirm"
      :pending-label="t('webui.admin.autospam.working')"
      tone="danger"
      :pending="!!pendingId"
      :error="confirmError"
      @confirm="confirmRun"
      @close="confirming = null"
    />

    <ModalShell
      v-if="settingsOpen && settings"
      :label="t('webui.admin.autospam.settings_title')"
      @close="settingsOpen = false"
    >
      <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
        <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
          <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.autospam.settings_title') }}</h2>
          <IconButton icon="close" :label="t('webui.common.close')" @click="settingsOpen = false" />
        </header>
        <div class="flex flex-col overflow-y-auto px-7 py-3">
          <SwitchRow
            :label="t('webui.admin.autospam.hold_label')"
            :hint="t('webui.admin.autospam.hold_hint')"
            :model-value="settings.enabled"
            :disabled="saveSettings.isPending.value"
            @update:model-value="toggleSetting('enabled', $event)"
          />
          <div class="border-t border-line">
            <SwitchRow
              :label="t('webui.admin.autospam.filter_title')"
              :hint="
                settings.filter_ready
                  ? t('webui.admin.autospam.filter_hint_ready')
                  : t('webui.admin.autospam.filter_hint_untrained')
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
            {{ t('webui.admin.autospam.custom_words') }}
          </button>
        </div>
      </div>
    </ModalShell>
    <AutospamWordsModal v-if="wordsOpen" @close="closeWords" />
  </div>
</template>
