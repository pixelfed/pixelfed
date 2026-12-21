<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import {
  useAccountConversation,
  useAccountMessages,
  useRemoveAccountMessage,
  useUnlockConversation,
} from '@/composables/useAdminContent'
import { getErrorMessage } from '@/lib/http'
import type {
  AccountConversation,
  AccountDirectMessage,
  AdminStatusMedia,
  AccountMessageOpening,
  AccountMessageReason,
  AccountScope,
} from '@/types/admin'
import { compactNumber, reasonLabel } from '@/utils/admin'
import { primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'

const props = defineProps<{
  scope: AccountScope
  id: string
  acct: string
}>()

const REASON_KEYS: Record<AccountMessageReason, string> = {
  report: 'webui.admin.account_messages.reason_report',
  investigation: 'webui.admin.account_messages.reason_investigation',
  legal: 'webui.admin.account_messages.reason_legal',
}

const WRITTEN_REASONS: { key: 'investigation' | 'legal'; hint: string }[] = [
  { key: 'investigation', hint: 'webui.admin.account_messages.reason_investigation_hint' },
  { key: 'legal', hint: 'webui.admin.account_messages.reason_legal_hint' },
]

const { t } = useI18n()

const list = useAccountMessages(
  () => props.scope,
  () => props.id,
)
const unlock = useUnlockConversation(
  () => props.scope,
  () => props.id,
)
const removeMessage = useRemoveAccountMessage(
  () => props.scope,
  () => props.id,
)

const openId = ref<string | null>(null)
const conversation = useAccountConversation(
  () => props.scope,
  () => props.id,
  openId,
)

const unlocking = ref<AccountConversation | null>(null)
const choice = ref<string>('')
const note = ref('')
const unlockError = ref('')
const removing = ref<AccountDirectMessage | null>(null)
const removeError = ref('')
const revealed = ref<string[]>([])
const now = ref(Date.now())
let clock: ReturnType<typeof setInterval> | undefined

const pages = computed(() => list.data.value?.pages ?? [])
const rows = computed(() => pages.value.flatMap((page) => page.data))
const canRead = computed(() => pages.value[0]?.can_read ?? false)
const grantMinutes = computed(() => pages.value[0]?.grant_minutes ?? 30)
const opened = computed(() => pages.value[0]?.opened ?? [])
const openRow = computed(
  () => conversation.data.value?.pages[0]?.conversation ?? rows.value.find((row) => row.id === openId.value) ?? null,
)
const messages = computed(() => (conversation.data.value?.pages ?? []).toReversed().flatMap((page) => page.messages))
const unlockedUntil = computed(() => conversation.data.value?.pages[0]?.unlocked_until ?? null)
const minutesLeft = computed(() => {
  if (!unlockedUntil.value) {
    return 0
  }
  return Math.max(0, Math.ceil((new Date(unlockedUntil.value).getTime() - now.value) / 60_000))
})
const locked = computed(() => {
  const error = conversation.error.value as { response?: { status?: number } } | null
  return error?.response?.status === 403
})

const reasonNeedsNote = computed(() => choice.value === 'investigation' || choice.value === 'legal')
const canSubmit = computed(() => !!choice.value && (!reasonNeedsNote.value || note.value.trim().length > 0))

function people(row: AccountConversation): string {
  if (row.name) {
    return row.name
  }
  const names = row.participants.map((person) => `@${person.acct}`)
  if (!names.length) {
    return t('webui.admin.account_messages.only_them')
  }
  if (row.participant_count <= 2) {
    return names.length > 1
      ? t('webui.admin.account_messages.two_people', { first: names[0], second: names[1] })
      : names[0]
  }
  const others = row.participant_count - 2
  return t(
    'webui.admin.account_messages.people_and_others',
    { first: names[0], second: names[1] ?? '', count: formatCount(others) },
    others,
  )
}

function subline(row: AccountConversation): string {
  if (row.type === 'group') {
    return t(
      'webui.admin.account_messages.group_chat',
      { count: formatCount(row.participant_count + 1) },
      row.participant_count + 1,
    )
  }
  const person = row.participants[0]
  if (!person) {
    return t('webui.admin.account_messages.direct_message')
  }
  return person.local
    ? t('webui.admin.account_messages.on_this_server')
    : (person.acct.split('@')[1] ?? t('webui.admin.account_messages.another_server'))
}

function states(row: AccountConversation): { label: string; tone: 'like' | 'default' }[] {
  const out: { label: string; tone: 'like' | 'default' }[] = []
  if (row.reports.length) {
    out.push({
      label: t(
        'webui.admin.account_messages.report_count',
        { count: formatCount(row.reports.length) },
        row.reports.length,
      ),
      tone: 'like',
    })
  }
  if (row.messages >= 3 && row.from_account === row.messages) {
    out.push({ label: t('webui.admin.account_messages.no_replies'), tone: 'default' })
  }
  if (row.state === 'request') {
    out.push({ label: t('webui.admin.account_messages.state_request'), tone: 'default' })
  }
  if (row.state === 'left') {
    out.push({ label: t('webui.admin.account_messages.state_left'), tone: 'default' })
  }
  return out
}

function isUnlocked(row: AccountConversation): boolean {
  return !!row.unlocked_until && new Date(row.unlocked_until).getTime() > now.value
}

function read(row: AccountConversation) {
  if (isUnlocked(row)) {
    revealed.value = []
    openId.value = row.id
    return
  }
  unlockError.value = ''
  note.value = ''
  choice.value = row.reports[0] ? `report:${row.reports[0].id}` : ''
  unlocking.value = row
}

function submitUnlock() {
  const row = unlocking.value
  if (!row || !canSubmit.value) {
    return
  }
  const [reason, reportId] = choice.value.split(':') as [AccountMessageReason, string | undefined]
  unlock.mutate(
    {
      conversationId: row.id,
      input: {
        reason,
        ...(reportId ? { report_id: reportId } : {}),
        ...(note.value.trim() ? { note: note.value.trim() } : {}),
      },
    },
    {
      onSuccess: () => {
        unlocking.value = null
        revealed.value = []
        openId.value = row.id
      },
      onError: (error) => {
        unlockError.value = getErrorMessage(error, t('webui.admin.account_messages.error_fallback'))
      },
    },
  )
}

function confirmRemove() {
  const target = removing.value
  if (!target || !openId.value) {
    return
  }
  removeMessage.mutate(
    { conversationId: openId.value, messageId: target.id },
    {
      onSuccess: () => {
        removing.value = null
      },
      onError: (error) => {
        removeError.value = getErrorMessage(error, t('webui.admin.account_messages.error_fallback'))
      },
    },
  )
}

function askRemove(message: AccountDirectMessage) {
  removeError.value = ''
  removing.value = message
}

function openingText(item: AccountMessageOpening): string {
  const who = item.actor ? `@${item.actor}` : t('webui.admin.account_messages.an_admin')
  if (item.action === 'remove') {
    return t('webui.admin.account_messages.removed_message', { who })
  }
  return item.reason
    ? t('webui.admin.account_messages.opened_with_reason', { who, reason: t(REASON_KEYS[item.reason]) })
    : t('webui.admin.account_messages.opened', { who })
}

function openMedia(message: AccountDirectMessage, media: AdminStatusMedia) {
  if (message.sensitive && !revealed.value.includes(media.id)) {
    revealed.value = [...revealed.value, media.id]
    return
  }
  if (media.url) {
    window.open(media.url, '_blank', 'noopener')
  }
}

function messageLabel(message: AccountDirectMessage): string {
  if (message.type === 'story:react') {
    return t('webui.admin.account_messages.reacted_to_story')
  }
  if (message.type === 'story:comment') {
    return t('webui.admin.account_messages.replied_to_story')
  }
  return ''
}

function close() {
  openId.value = null
}

watch(
  () => props.id,
  () => {
    openId.value = null
  },
)

watch(minutesLeft, (value, previous) => {
  if (previous > 0 && value === 0) {
    openId.value = null
    void list.refetch()
  }
})

onMounted(() => {
  clock = setInterval(() => (now.value = Date.now()), 30_000)
})

onBeforeUnmount(() => clearInterval(clock))
</script>

<template>
  <div class="flex flex-col gap-5">
    <div class="flex items-start gap-3.5 rounded-[24px] bg-tile px-5 py-4">
      <AppIcon name="lock-closed-outline" :size="22" class="mt-0.5 shrink-0" />
      <div class="flex flex-col gap-0.5">
        <span class="text-[15px] font-semibold">{{ t('webui.admin.account_messages.private_title') }}</span>
        <span class="text-body text-ink-soft">
          {{
            canRead
              ? t('webui.admin.account_messages.intro_can_read', { acct, minutes: grantMinutes })
              : t('webui.admin.account_messages.intro_cannot_read', { acct })
          }}
        </span>
      </div>
    </div>

    <div v-if="list.isError.value && !rows.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.account_messages.load_error') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="grid items-start gap-5" :class="openId ? 'xl:grid-cols-[minmax(0,1fr)_460px]' : ''">
      <div class="flex min-w-0 flex-col gap-4">
        <div class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
          <table class="w-full border-collapse text-body" :class="openId ? 'min-w-[640px]' : 'min-w-[820px]'">
            <thead>
              <tr class="text-left text-caption font-semibold text-mute">
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.account_messages.conversation') }}</th>
                <th class="border-b border-line px-2 py-3 text-right">
                  {{ t('webui.admin.account_messages.messages') }}
                </th>
                <th class="border-b border-line px-2 py-3 text-right">
                  {{ t('webui.admin.account_messages.from_them') }}
                </th>
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.account_messages.last_message') }}</th>
                <th class="border-b border-line px-2 py-3">{{ t('webui.admin.account_messages.state') }}</th>
                <th v-if="canRead" class="border-b border-line px-2 py-3">
                  <span class="sr-only">{{ t('webui.admin.account_messages.read') }}</span>
                </th>
              </tr>
            </thead>
            <tbody v-if="!list.isPending.value">
              <tr v-for="row in rows" :key="row.id" :class="openId === row.id ? 'bg-tile' : ''">
                <td class="border-b border-line px-2 py-2.5">
                  <span class="flex min-w-0 items-center gap-3">
                    <span class="flex shrink-0">
                      <span
                        v-for="(person, index) in row.participants.slice(0, 3)"
                        :key="person.id"
                        class="block rounded-full shadow-[0_0_0_2px_var(--color-bg)]"
                        :class="index ? '-ml-3' : ''"
                      >
                        <Avatar :src="person.avatar" :name="person.acct" :size="36" />
                      </span>
                      <span v-if="!row.participants.length" class="size-9 rounded-full bg-tile" />
                    </span>
                    <span class="flex min-w-0 flex-col leading-tight">
                      <span class="max-w-[280px] truncate font-semibold">{{ people(row) }}</span>
                      <span class="max-w-[280px] truncate text-small text-mute">{{ subline(row) }}</span>
                    </span>
                  </span>
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ compactNumber(row.messages) }}
                </td>
                <td class="border-b border-line px-2 py-2.5 text-right tabular-nums">
                  {{ compactNumber(row.from_account) }}
                </td>
                <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">
                  {{ row.last_message_at ? timeAgo(row.last_message_at, 'short') : t('webui.common.never') }}
                </td>
                <td class="border-b border-line px-2 py-2.5">
                  <span class="flex flex-wrap gap-1">
                    <span
                      v-for="state in states(row)"
                      :key="state.label"
                      class="rounded-full bg-tile px-2 text-caption leading-6 font-semibold whitespace-nowrap"
                      :class="state.tone === 'like' ? 'text-like' : 'text-ink-soft'"
                    >
                      {{ state.label }}
                    </span>
                  </span>
                </td>
                <td v-if="canRead" class="border-b border-line px-2 py-1.5 text-right">
                  <button
                    type="button"
                    class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
                    :class="isUnlocked(row) ? 'border border-edge hover:bg-tile' : 'bg-tile hover:bg-screen'"
                    :aria-label="
                      isUnlocked(row)
                        ? t('webui.admin.account_messages.open_messages_with', { people: people(row) })
                        : t('webui.admin.account_messages.read_messages_with', { people: people(row) })
                    "
                    @click="read(row)"
                  >
                    <AppIcon :name="isUnlocked(row) ? 'lock-open-outline' : 'lock-closed-outline'" :size="15" />
                    {{ isUnlocked(row) ? t('webui.common.open') : t('webui.admin.account_messages.read') }}
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
          <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
            <div v-for="n in 6" :key="n" class="h-[58px] rounded-[16px] bg-tile" />
          </div>
          <div v-else-if="!rows.length" class="mt-4 flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
            <span class="font-display text-title">{{ t('webui.admin.account_messages.empty_title') }}</span>
            <span class="text-body text-mute">{{ t('webui.admin.account_messages.empty_body') }}</span>
          </div>
        </div>

        <div v-if="list.hasNextPage.value" class="flex justify-center">
          <button
            type="button"
            :class="secondaryButton"
            :disabled="list.isFetchingNextPage.value"
            @click="list.fetchNextPage()"
          >
            {{ list.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.load_more') }}
          </button>
        </div>

        <section v-if="opened.length" aria-labelledby="messages-opened" class="flex flex-col gap-2">
          <h2 id="messages-opened" class="text-small font-semibold text-mute">
            {{ t('webui.admin.account_messages.opened_by_staff') }}
          </h2>
          <ul class="flex flex-col">
            <li
              v-for="item in opened"
              :key="item.id"
              class="flex flex-col gap-0.5 border-b border-line py-2.5 last:border-0"
            >
              <span class="flex flex-wrap items-baseline gap-x-2">
                <span class="font-semibold">{{ openingText(item) }}</span>
                <span class="text-small text-mute">{{ timeAgo(item.created_at) }}</span>
              </span>
              <span v-if="item.note" class="text-small text-ink-soft">{{ item.note }}</span>
            </li>
          </ul>
        </section>
      </div>

      <aside
        v-if="openId"
        :aria-label="t('webui.admin.account_messages.conversation')"
        class="flex flex-col gap-3 rounded-[32px] bg-tile p-5 xl:sticky xl:top-[100px]"
      >
        <div class="flex items-start gap-3">
          <div class="flex min-w-0 flex-1 flex-col">
            <span class="truncate text-[17px] font-semibold">
              {{ openRow ? people(openRow) : t('webui.admin.account_messages.conversation') }}
            </span>
            <span v-if="minutesLeft" class="text-small text-mute">
              {{ t('webui.admin.account_messages.open_for', { count: formatCount(minutesLeft) }, minutesLeft) }}
            </span>
          </div>
          <IconButton icon="close" :label="t('webui.admin.account_messages.close_conversation')" @click="close" />
        </div>

        <div v-if="locked" class="flex flex-col gap-2 rounded-[20px] bg-surface p-5">
          <span class="font-semibold">{{ t('webui.admin.account_messages.locked_title') }}</span>
          <span class="text-body text-mute">{{ t('webui.admin.account_messages.locked_body') }}</span>
          <button v-if="openRow" type="button" :class="textButton" class="self-start" @click="read(openRow)">
            {{ t('webui.admin.account_messages.read_again') }}
          </button>
        </div>

        <div v-else-if="conversation.isError.value" class="flex flex-col gap-2 rounded-[20px] bg-surface p-5">
          <span class="font-semibold">{{ t('webui.admin.account_messages.messages_load_error') }}</span>
          <span class="text-body text-mute">{{ getErrorMessage(conversation.error.value) }}</span>
        </div>

        <div v-else-if="conversation.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 5" :key="n" class="h-16 rounded-[16px] bg-surface" />
        </div>

        <div v-else class="flex max-h-[70vh] flex-col gap-2 overflow-y-auto pr-1">
          <button
            v-if="conversation.hasNextPage.value"
            type="button"
            :class="textButton"
            class="self-center"
            :disabled="conversation.isFetchingNextPage.value"
            @click="conversation.fetchNextPage()"
          >
            {{
              conversation.isFetchingNextPage.value
                ? t('webui.common.loading')
                : t('webui.admin.account_messages.load_older')
            }}
          </button>
          <p v-if="!messages.length" class="py-6 text-center text-body text-mute">
            {{ t('webui.admin.account_messages.no_messages') }}
          </p>
          <article
            v-for="message in messages"
            :key="message.id"
            class="group flex gap-3 rounded-[16px] p-3"
            :class="message.is_author ? 'bg-surface' : ''"
          >
            <Avatar :src="message.sender?.avatar" :name="message.sender?.acct ?? ''" :size="32" />
            <div class="flex min-w-0 flex-1 flex-col gap-1">
              <div class="flex items-baseline gap-2 text-small">
                <span class="min-w-0 truncate font-semibold">
                  @{{ message.sender?.acct ?? t('webui.admin.account_messages.unknown_sender') }}
                </span>
                <span class="shrink-0 text-mute">{{ timeAgo(message.created_at, 'short') }}</span>
                <span v-if="message.edited_at" class="shrink-0 text-mute">
                  {{ t('webui.admin.account_messages.edited') }}
                </span>
                <span class="flex-1" />
                <IconButton
                  icon="trash-outline"
                  :label="t('webui.admin.account_messages.remove_message_label')"
                  :size="18"
                  class="opacity-60 group-hover:opacity-100 focus-visible:opacity-100"
                  @click="askRemove(message)"
                />
              </div>
              <span v-if="messageLabel(message)" class="text-small text-mute">{{ messageLabel(message) }}</span>
              <p v-if="message.text" class="text-body break-words whitespace-pre-wrap">
                <EmojiText :text="message.text" :emojis="message.emojis" />
              </p>
              <div v-if="message.media.length" class="flex flex-wrap gap-1.5">
                <button
                  v-for="media in message.media"
                  :key="media.id"
                  type="button"
                  class="relative size-24 overflow-hidden rounded-[12px] bg-screen"
                  :aria-label="
                    message.sensitive && !revealed.includes(media.id)
                      ? t('webui.admin.account_messages.show_sensitive_media')
                      : t('webui.admin.account_messages.open_media')
                  "
                  @click="openMedia(message, media)"
                >
                  <img
                    v-if="media.preview_url || media.url"
                    :src="media.preview_url ?? media.url ?? undefined"
                    :alt="media.description ?? ''"
                    loading="lazy"
                    class="size-full object-cover"
                    :class="message.sensitive && !revealed.includes(media.id) ? 'blur-md' : ''"
                  />
                  <span
                    v-if="media.type === 'video' || media.type === 'gifv'"
                    class="absolute inset-0 flex items-center justify-center text-white"
                    aria-hidden="true"
                  >
                    <AppIcon name="play" :size="18" />
                  </span>
                </button>
              </div>
            </div>
          </article>
        </div>
      </aside>
    </div>

    <ModalShell
      v-if="unlocking"
      :label="t('webui.admin.account_messages.read_dialog_label')"
      panel="w-full max-w-[520px]"
      @close="unlocking = null"
    >
      <form
        class="flex max-h-full w-full flex-col gap-4 overflow-y-auto rounded-tile bg-surface p-6"
        @submit.prevent="submitUnlock"
      >
        <div class="flex items-start justify-between gap-3">
          <h2 class="text-title">{{ t('webui.admin.account_messages.read_title', { people: people(unlocking) }) }}</h2>
          <IconButton icon="close" :label="t('webui.common.close')" @click="unlocking = null" />
        </div>
        <p class="text-body text-ink-soft">
          {{ t('webui.admin.account_messages.read_body', { minutes: grantMinutes }) }}
        </p>
        <fieldset class="flex flex-col gap-2">
          <legend class="sr-only">{{ t('webui.admin.account_messages.reason') }}</legend>
          <label
            v-for="report in unlocking.reports"
            :key="report.id"
            class="flex cursor-pointer items-start gap-3 rounded-[16px] px-3.5 py-3"
            :class="choice === `report:${report.id}` ? 'bg-tile' : 'border border-line'"
          >
            <input v-model="choice" type="radio" name="reason" :value="`report:${report.id}`" class="mt-1 accent-ink" />
            <span class="flex flex-col">
              <span class="font-semibold">
                {{
                  report.reporter
                    ? t('webui.admin.account_messages.report_from', { reporter: report.reporter })
                    : t(REASON_KEYS.report)
                }}
              </span>
              <span class="text-small text-mute">
                {{
                  t(
                    report.about_message
                      ? 'webui.admin.account_messages.report_detail_about_message'
                      : 'webui.admin.account_messages.report_detail',
                    {
                      reason: reasonLabel(report.reason),
                      time: timeAgo(report.created_at),
                    },
                  )
                }}
              </span>
            </span>
          </label>
          <label
            v-for="reason in WRITTEN_REASONS"
            :key="reason.key"
            class="flex cursor-pointer items-start gap-3 rounded-[16px] px-3.5 py-3"
            :class="choice === reason.key ? 'bg-tile' : 'border border-line'"
          >
            <input v-model="choice" type="radio" name="reason" :value="reason.key" class="mt-1 accent-ink" />
            <span class="flex flex-col">
              <span class="font-semibold">{{ t(REASON_KEYS[reason.key]) }}</span>
              <span class="text-small text-mute">{{ t(reason.hint) }}</span>
            </span>
          </label>
        </fieldset>
        <label class="flex flex-col gap-1.5">
          <span class="text-small font-semibold">
            {{
              reasonNeedsNote
                ? t('webui.admin.account_messages.note_label')
                : t('webui.admin.account_messages.note_label_optional')
            }}
          </span>
          <textarea v-model="note" rows="2" maxlength="500" :class="textareaClass" />
        </label>
        <p v-if="unlockError" role="alert" class="text-body text-like">{{ unlockError }}</p>
        <div class="flex justify-end gap-2.5">
          <button type="button" :class="secondaryButton" @click="unlocking = null">
            {{ t('webui.common.cancel') }}
          </button>
          <button type="submit" :class="primaryButton" :disabled="!canSubmit || unlock.isPending.value">
            {{
              unlock.isPending.value
                ? t('webui.admin.account_messages.opening')
                : t('webui.admin.account_messages.open_messages')
            }}
          </button>
        </div>
      </form>
    </ModalShell>

    <ConfirmModal
      v-if="removing"
      :title="t('webui.admin.account_messages.remove_title')"
      :body="t('webui.admin.account_messages.remove_body')"
      :confirm-label="t('webui.common.remove')"
      :pending-label="t('webui.common.removing')"
      tone="danger"
      :pending="removeMessage.isPending.value"
      :error="removeError"
      @confirm="confirmRemove"
      @close="removing = null"
    />
  </div>
</template>
