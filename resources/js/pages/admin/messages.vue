<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import {
  useAdminMessage,
  useAdminMessages,
  useReplyToMessage,
  useResolveMessage,
} from '@/composables/useAdminModeration'
import { getErrorMessage } from '@/lib/http'
import type { ContactMessage, MessageStatus } from '@/types/admin'
import { compactNumber } from '@/utils/admin'
import { textareaClass, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const STATUSES: MessageStatus[] = ['open', 'closed', 'all']

const route = useRoute()
const router = useRouter()

const status = computed<MessageStatus>({
  get: () => {
    const value = route.query.status
    return typeof value === 'string' && STATUSES.includes(value as MessageStatus) ? (value as MessageStatus) : 'open'
  },
  set: (value) => router.replace({ query: value === 'open' ? {} : { status: value } }),
})

const list = useAdminMessages(status)
const reply = useReplyToMessage()
const resolve = useResolveMessage()

const messages = computed<ContactMessage[]>(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const meta = computed(() => list.data.value?.pages[0] ?? null)
const requestedId = computed(() => (typeof route.query.id === 'string' ? route.query.id : null))
const selectedId = computed(() => requestedId.value ?? messages.value[0]?.id ?? null)
const inList = computed(() => messages.value.find((message) => message.id === selectedId.value) ?? null)
const single = useAdminMessage(selectedId, () => !!requestedId.value && !inList.value && !list.isPending.value)
const selected = computed(() => inList.value ?? single.data.value ?? null)

const draft = ref('')
const replyError = ref('')
const resolveError = ref('')
const detailEl = ref<HTMLElement | null>(null)

const tabs = computed(() => [
  {
    key: 'open' as const,
    label: meta.value
      ? t('webui.admin.messages.tab_open_count', { count: compactNumber(meta.value.stats.open) })
      : t('webui.common.open'),
  },
  { key: 'closed' as const, label: t('webui.admin.messages.tab_closed') },
  { key: 'all' as const, label: t('webui.common.all') },
])

const subtitle = computed(() => {
  const stats = meta.value?.stats
  if (!stats) {
    return t('webui.admin.messages.subtitle')
  }
  return t('webui.admin.messages.subtitle_stats', {
    open: formatCount(stats.open),
    waiting: formatCount(stats.waiting),
  })
})

const replyMax = computed(() => meta.value?.reply_max ?? 500)
const replyFrom = computed(() => meta.value?.reply_from ?? null)
const remaining = computed(() => replyMax.value - draft.value.length)

watch(selectedId, () => {
  draft.value = ''
  replyError.value = ''
  resolveError.value = ''
})

function senderName(message: ContactMessage): string {
  if (!message.account) {
    return t('webui.admin.messages.deleted_account')
  }
  return message.account.display_name || `@${message.account.acct}`
}

function subject(message: ContactMessage): string {
  const sentences = message.message
    .trim()
    .replace(/\s+/g, ' ')
    .split(/(?<=[.!?])\s/)
  let line = ''
  for (const sentence of sentences) {
    line = line ? `${line} ${sentence}` : sentence
    if (line.length >= 24) {
      break
    }
  }
  return line.length > 90 ? `${line.slice(0, 89)}…` : line
}

function paragraphs(text: string): string[] {
  return text
    .split(/\n{2,}/)
    .map((part) => part.trim())
    .filter(Boolean)
}

function rowState(message: ContactMessage): string {
  if (message.responded_at) {
    return t('webui.admin.messages.state_answered')
  }
  if (message.read_at) {
    return t('webui.admin.messages.state_resolved')
  }
  return message.wants_reply ? t('webui.admin.messages.state_wants_reply') : ''
}

function select(message: ContactMessage) {
  router.replace({ query: { ...route.query, id: message.id } })
  if (window.matchMedia('(max-width: 899px)').matches) {
    nextTick(() => detailEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
  }
}

function send() {
  const message = selected.value
  const text = draft.value.trim()
  if (!message || !text || remaining.value < 0 || reply.isPending.value) {
    return
  }
  replyError.value = ''
  reply.mutate(
    { id: message.id, message: text },
    {
      onSuccess: () => {
        draft.value = ''
      },
      onError: (error) => {
        replyError.value = getErrorMessage(error, t('webui.admin.messages.reply_failed'))
      },
    },
  )
}

function toggleResolved() {
  const message = selected.value
  if (!message) {
    return
  }
  resolveError.value = ''
  resolve.mutate(
    { id: message.id, resolved: !message.read_at },
    {
      onError: (error) => {
        resolveError.value = getErrorMessage(error, t('webui.admin.messages.resolve_failed'))
      },
    },
  )
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.messages.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ subtitle }}</p>
      </div>
      <SegmentedTabs v-model="status" :options="tabs" :label="t('webui.admin.messages.status_label')" variant="pill" />
    </div>

    <div v-if="list.isError.value && !messages.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.messages.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else-if="list.isPending.value" class="flex flex-wrap items-start gap-5" aria-busy="true">
      <div class="flex w-full flex-col gap-1 md:max-w-[420px] md:flex-[1_1_340px]">
        <div v-for="n in 5" :key="n" class="h-[88px] rounded-[20px] bg-tile" />
      </div>
      <div class="h-[520px] min-w-0 flex-[2_1_520px] rounded-[32px] bg-tile" />
    </div>

    <div
      v-else-if="!messages.length && !selected"
      class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center"
    >
      <span class="font-display text-title">
        {{ status === 'open' ? t('webui.admin.messages.empty_open_title') : t('webui.admin.messages.empty_title') }}
      </span>
      <span class="text-body text-mute">
        {{ status === 'open' ? t('webui.admin.messages.empty_open_body') : t('webui.admin.messages.empty_body') }}
      </span>
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div class="flex w-full min-w-0 flex-col gap-2 md:max-w-[420px] md:flex-[1_1_340px]">
        <ul :aria-label="t('webui.admin.messages.title')" class="m-0 flex list-none flex-col gap-1 p-0">
          <li v-for="message in messages" :key="message.id">
            <button
              type="button"
              class="flex w-full items-start gap-2.5 rounded-[20px] py-3.5 pr-3.5 pl-2.5 text-left"
              :class="[
                message.id === selectedId ? 'bg-tile' : 'hover:bg-tile/60',
                message.read_at && status === 'open' ? 'opacity-55' : '',
              ]"
              :aria-current="message.id === selectedId ? 'true' : undefined"
              @click="select(message)"
            >
              <span class="w-2.5 shrink-0 pt-[7px]">
                <span
                  class="block size-2 rounded-full"
                  :class="message.wants_reply && !message.responded_at && !message.read_at ? 'bg-accent' : ''"
                />
              </span>
              <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="flex items-baseline gap-2">
                  <span class="min-w-0 flex-1 truncate font-semibold">
                    <EmojiText :text="senderName(message)" :emojis="message.account?.emojis" />
                  </span>
                  <span class="shrink-0 text-caption text-mute">{{ timeAgo(message.created_at, 'short') }}</span>
                </span>
                <span class="truncate text-body font-semibold">{{ subject(message) }}</span>
                <span v-if="rowState(message)" class="truncate text-small text-mute">{{ rowState(message) }}</span>
              </span>
            </button>
          </li>
        </ul>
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
      </div>

      <div ref="detailEl" class="w-full min-w-0 scroll-mt-4 md:flex-[2_1_520px]">
        <article
          v-if="selected"
          aria-labelledby="admin-message-subject"
          class="flex flex-col gap-5 rounded-[32px] bg-tile p-6 sm:p-8"
        >
          <header class="flex flex-wrap items-start gap-x-5 gap-y-3">
            <div class="flex min-w-[min(100%,320px)] flex-1 flex-col gap-1.5">
              <span class="text-label text-mute">
                {{
                  t(
                    selected.wants_reply
                      ? 'webui.admin.messages.meta_wants_reply'
                      : 'webui.admin.messages.meta_no_reply',
                    { time: timeAgo(selected.created_at) },
                  )
                }}
              </span>
              <h2
                id="admin-message-subject"
                class="m-0 font-display text-[28px] leading-[1.1] font-extrabold tracking-[-0.04em] break-words sm:text-[36px]"
              >
                {{ subject(selected) }}
              </h2>
            </div>
            <button
              type="button"
              class="inline-flex h-11 items-center rounded-full bg-surface px-5 text-body font-semibold hover:bg-screen disabled:opacity-40"
              :disabled="resolve.isPending.value"
              @click="toggleResolved"
            >
              {{ selected.read_at ? t('webui.admin.messages.reopen') : t('webui.admin.messages.mark_resolved') }}
            </button>
          </header>
          <p v-if="resolveError" class="-mt-2 text-small text-like" role="alert">{{ resolveError }}</p>

          <div class="flex items-center gap-3">
            <Avatar
              :src="selected.account?.avatar ?? null"
              :name="selected.account?.acct ?? t('webui.admin.messages.deleted_account')"
              :size="44"
            />
            <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
              <span class="truncate font-semibold">
                <EmojiText :text="senderName(selected)" :emojis="selected.account?.emojis" />
              </span>
              <span class="truncate text-body text-mute">
                {{ [selected.account ? `@${selected.account.acct}` : '', selected.email].filter(Boolean).join(' · ') }}
              </span>
            </span>
            <a
              v-if="selected.account?.url"
              :href="selected.account.url"
              target="_blank"
              rel="noopener"
              class="inline-flex shrink-0 items-center gap-1 text-body font-semibold text-accent"
            >
              {{ t('webui.common.view_profile') }}
              <AppIcon name="open-outline" :size="14" />
            </a>
          </div>

          <div class="flex flex-col gap-3 rounded-[20px] bg-surface px-6 py-[22px] text-[16px] leading-[1.55]">
            <p
              v-for="(part, index) in paragraphs(selected.message)"
              :key="index"
              class="m-0 break-words whitespace-pre-line"
            >
              {{ part }}
            </p>
          </div>

          <div v-if="selected.responded_at" class="flex flex-col gap-2 rounded-[20px] bg-surface px-6 py-[22px]">
            <span class="text-small font-semibold text-mute">
              {{ t('webui.admin.messages.your_reply', { time: timeAgo(selected.responded_at) }) }}
            </span>
            <p class="m-0 text-[16px] leading-[1.55] break-words whitespace-pre-line">{{ selected.response }}</p>
          </div>

          <p v-else-if="selected.gone" class="rounded-[18px] bg-surface px-[18px] py-3.5 text-body text-ink-soft">
            {{ t('webui.admin.messages.account_gone') }}
          </p>

          <form v-else class="flex flex-col gap-2.5" @submit.prevent="send">
            <label for="admin-message-reply" class="text-body font-semibold">
              {{ t('webui.admin.messages.reply_label') }}
            </label>
            <textarea
              id="admin-message-reply"
              v-model="draft"
              rows="4"
              :maxlength="replyMax + 100"
              :placeholder="t('webui.admin.messages.reply_placeholder', { name: senderName(selected) })"
              :class="textareaClass"
              class="resize-y bg-surface"
            />
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
              <button
                type="submit"
                class="inline-flex h-12 items-center rounded-full bg-ink px-[22px] font-semibold text-bg disabled:opacity-40"
                :disabled="!draft.trim() || remaining < 0 || reply.isPending.value"
              >
                {{ reply.isPending.value ? t('webui.common.sending') : t('webui.admin.messages.send_reply') }}
              </button>
              <span class="text-small tabular-nums" :class="remaining < 0 ? 'text-like' : 'text-mute'">
                {{
                  remaining < 0
                    ? t('webui.admin.messages.over', { count: formatCount(-remaining) })
                    : t('webui.admin.messages.characters_left', { count: formatCount(remaining) }, remaining)
                }}
              </span>
              <span class="flex-1" />
              <span v-if="replyFrom" class="text-small text-mute">
                {{ t('webui.admin.messages.replies_from', { address: replyFrom }) }}
              </span>
            </div>
            <p v-if="replyError" class="text-small text-like" role="alert">{{ replyError }}</p>
          </form>
        </article>
        <div v-else-if="single.isError.value" class="rounded-[32px] bg-tile p-8">
          <p class="text-body-lg font-semibold">{{ t('webui.admin.messages.single_failed') }}</p>
          <p class="mt-1 text-body text-mute">{{ getErrorMessage(single.error.value) }}</p>
        </div>
        <div v-else class="h-[520px] rounded-[32px] bg-tile" aria-busy="true" />
      </div>
    </div>
  </div>
</template>
