<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import { blockAccount } from '@/api/relationships'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import AvatarPair from '@/components/AvatarPair.vue'
import ConversationMenu from '@/components/ConversationMenu.vue'
import EmojiText from '@/components/EmojiText.vue'
import MessageBubble from '@/components/MessageBubble.vue'
import MessageComposer from '@/components/MessageComposer.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import {
  useConversation,
  useConversationAction,
  useConversationChat,
  useMarkConversationRead,
  useMessages,
} from '@/composables/useDirect'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { DirectMessage } from '@/types/direct'
import type { Account } from '@/types/pixelfed'
import { conversationTitle, dayLabel } from '@/utils/direct'

const props = withDefaults(
  defineProps<{
    conversationId: string
    variant?: 'rail' | 'dock'
    showBack?: boolean
    compact?: boolean
  }>(),
  {
    variant: 'rail',
    showBack: false,
    compact: false,
  },
)

interface Row {
  key: string
  stamp?: string
  message?: DirectMessage
  spaced?: boolean
  sender?: Account
}

const scroller = ref<HTMLElement | null>(null)
const content = ref<HTMLElement | null>(null)

let pinned = true
let observer: ResizeObserver | null = null

const conversation = useConversation(() => props.conversationId)
const messages = useMessages(() => props.conversationId)
const chat = useConversationChat(() => props.conversationId)
const chatNote = computed(() =>
  chat.data.value?.chat
    ? `Chatting with someone on ${chat.data.value.software ?? chat.data.value.host ?? 'another server'}. Photos go along as images inside the message.`
    : '',
)
const markRead = useMarkConversationRead()
const action = useConversationAction()
const toast = useToast()
const router = useRouter()
const queryClient = useQueryClient()
const confirmBlock = ref(false)

const ordered = computed(() => (messages.data.value?.pages.flatMap((page) => page.data) ?? []).toReversed())
const newestId = computed(() => ordered.value.at(-1)?.id ?? null)
const title = computed(() => (conversation.data.value ? conversationTitle(conversation.data.value) : ''))
const participants = computed(() => conversation.data.value?.participants ?? [])
const senders = computed(() => new Map(participants.value.map((account) => [account.id, account])))
const isGroup = computed(() => participants.value.length > 1)
const profile = computed(() =>
  participants.value.length === 1 ? { name: 'profile', params: { username: participants.value[0].acct } } : null,
)
const subtitle = computed(() => {
  if (participants.value.length === 1) {
    return participants.value[0].display_name ?? ''
  }
  return participants.value.length > 1 ? `${participants.value.length + 1} people` : ''
})
const recipient = computed(() =>
  participants.value.length === 1 ? participants.value[0].username || title.value : title.value,
)
const subtitleEmojis = computed(() => (participants.value.length === 1 ? (participants.value[0].emojis ?? null) : null))
const surface = computed(() => (props.variant === 'dock' ? 'bg' : 'tile'))
const headerClass = computed(() => {
  if (props.compact) {
    return 'h-[calc(3.5rem+env(safe-area-inset-top))] border-b border-line pt-[env(safe-area-inset-top)] pr-3 pl-4'
  }
  return props.variant === 'dock' ? 'h-[72px] pr-4 pl-6' : 'h-16 border-b border-line pr-3 pl-6'
})
const gutterClass = computed(() => (props.compact ? 'px-3' : 'px-6'))
const isRequest = computed(() => conversation.data.value?.state === 'request')
const blockTarget = computed(() => (participants.value.length === 1 ? participants.value[0] : null))
const block = useMutation({
  mutationFn: (id: string) => blockAccount(id),
  onSuccess: (next, id) => {
    queryClient.setQueryData(keys.relationship(id), next)
    queryClient.invalidateQueries({ queryKey: keys.profiles() })
  },
})

function acceptRequest() {
  const id = props.conversationId
  action.mutate(
    { id, action: 'accept' },
    {
      onSuccess: () => {
        toast.show({ message: 'Moved to Primary' })
        router.replace({ name: 'messages', params: { id } })
      },
      onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
    },
  )
}

function hideRequest() {
  const id = props.conversationId
  action.mutate(
    { id, action: 'hide' },
    {
      onSuccess: () => {
        toast.show({
          message: 'Request hidden',
          icon: 'eye-off-outline',
          action: { label: 'Undo', run: () => action.mutate({ id, action: 'unhide' }) },
        })
        router.push({ name: 'messages', query: { inbox: 'requests' } })
      },
      onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
    },
  )
}

function blockRequest() {
  const target = blockTarget.value
  if (!target) {
    return
  }
  const id = props.conversationId
  block.mutate(target.id, {
    onSuccess: () => {
      confirmBlock.value = false
      action.mutate({ id, action: 'hide' })
      toast.show({ message: `Blocked ${target.acct}` })
      router.push({ name: 'messages', query: { inbox: 'requests' } })
    },
  })
}

const rows = computed<Row[]>(() => {
  const out: Row[] = []
  let lastDay = ''
  let lastAuthor: boolean | null = null
  let lastSender: string | null = null

  for (const message of ordered.value) {
    const day = dayLabel(message.created_at)
    if (day !== lastDay) {
      out.push({ key: `day-${message.id}`, stamp: day })
      lastDay = day
      lastAuthor = null
      lastSender = null
    }
    const sender =
      isGroup.value && !message.is_author && message.sender_id !== lastSender
        ? senders.value.get(message.sender_id)
        : undefined
    out.push({ key: message.id, message, spaced: lastAuthor !== null && lastAuthor !== message.is_author, sender })
    lastAuthor = message.is_author
    lastSender = message.sender_id
  }

  return out
})

function pin() {
  if (scroller.value) {
    scroller.value.scrollTop = scroller.value.scrollHeight
  }
}

function toBottom() {
  pinned = true
  nextTick(pin)
}

function onScroll() {
  const el = scroller.value
  if (el) {
    pinned = el.scrollHeight - el.scrollTop - el.clientHeight < 80
  }
}

async function loadEarlier() {
  const el = scroller.value
  const before = el?.scrollHeight ?? 0
  await messages.fetchNextPage()
  await nextTick()
  if (el) {
    el.scrollTop += el.scrollHeight - before
  }
}

watch(newestId, toBottom, { immediate: true })

onMounted(() => {
  if (content.value) {
    observer = new ResizeObserver(() => {
      if (pinned) {
        pin()
      }
    })
    observer.observe(content.value)
    if (scroller.value) {
      observer.observe(scroller.value)
    }
  }
})

onBeforeUnmount(() => observer?.disconnect())

watch(
  [() => props.conversationId, newestId],
  ([id, newest]) => {
    if (id && newest) {
      markRead.mutate(id)
    }
  },
  { immediate: true },
)

watch(
  () =>
    [
      props.conversationId,
      messages.isSuccess.value && ordered.value.length === 0 && (conversation.data.value?.unread_count ?? 0) > 0,
    ] as const,
  ([id, stuck]) => {
    if (id && stuck) {
      markRead.mutate(id)
    }
  },
  { immediate: true },
)
</script>

<template>
  <section :aria-label="title ? `Conversation with ${title}` : 'Conversation'" class="flex min-h-0 min-w-0 flex-col">
    <header class="flex shrink-0 items-center gap-3" :class="headerClass" data-message-thread-header>
      <RouterLink
        v-if="showBack"
        :to="{ name: 'messages' }"
        aria-label="Back to messages"
        class="flex size-touch items-center justify-center rounded-full hover:bg-tile"
        :class="compact ? '-ml-2.5' : '-ml-3.5'"
      >
        <AppIcon name="chevron-back" :size="24" />
      </RouterLink>
      <component
        :is="profile ? 'RouterLink' : 'div'"
        :to="profile ?? undefined"
        class="group/profile flex min-w-0 flex-1 items-center gap-3"
        data-message-thread-profile
      >
        <AvatarPair v-if="participants.length > 0" :accounts="participants" :size="variant === 'dock' ? 40 : 36" />
        <span class="flex min-w-0 flex-col">
          <span
            class="truncate font-semibold underline-offset-2"
            :class="[
              variant === 'dock' ? 'text-body-lg' : 'text-[15px]',
              profile ? 'group-hover/profile:underline' : '',
            ]"
          >
            {{ title }}
          </span>
          <span v-if="subtitle" class="truncate text-caption text-mute">
            <EmojiText :text="subtitle" :emojis="subtitleEmojis" />
          </span>
        </span>
      </component>
      <ConversationMenu v-if="conversation.data.value" :conversation="conversation.data.value" trigger="header" />
    </header>

    <div
      ref="scroller"
      class="flex min-h-0 flex-1 flex-col overflow-y-auto"
      :class="[gutterClass, variant === 'dock' ? 'pt-2 pb-4' : compact ? 'py-3' : 'py-4']"
      @scroll.passive="onScroll"
    >
      <div class="flex-1" />

      <div ref="content" class="flex flex-col gap-1">
        <button
          v-if="messages.hasNextPage.value"
          type="button"
          class="min-h-touch self-center text-small font-semibold text-accent disabled:text-mute"
          :disabled="messages.isFetchingNextPage.value"
          @click="loadEarlier"
        >
          {{ messages.isFetchingNextPage.value ? 'Loading' : 'Load earlier messages' }}
        </button>

        <p v-if="messages.isPending.value" class="self-center py-6 text-mute">Loading messages</p>

        <p v-else-if="messages.isError.value" class="self-center py-6 text-mute">Messages did not load.</p>

        <p v-else-if="ordered.length === 0" class="self-center py-6 text-mute">No messages yet. Say hello.</p>

        <template v-for="row in rows" :key="row.key">
          <p v-if="row.stamp" class="self-center pt-3 pb-2 text-caption text-mute">{{ row.stamp }}</p>
          <template v-else-if="row.message">
            <RouterLink
              v-if="row.sender"
              :to="{ name: 'profile', params: { username: row.sender.acct } }"
              class="mt-2 flex max-w-full min-w-0 items-center gap-1.5 self-start rounded-full pr-1 text-caption font-semibold text-mute underline-offset-2 hover:text-ink hover:underline"
              data-message-sender
            >
              <Avatar :src="row.sender.avatar" :name="row.sender.username" :size="20" />
              <span class="truncate">
                <EmojiText :text="row.sender.display_name || row.sender.username" :emojis="row.sender.emojis ?? null" />
              </span>
            </RouterLink>
            <MessageBubble
              :message="row.message"
              :surface="surface"
              :participants="participants"
              :class="row.spaced && !row.sender ? 'mt-2' : ''"
            />
          </template>
        </template>
      </div>
    </div>

    <p
      v-if="chatNote"
      class="flex items-start gap-2 rounded-[14px] px-3 py-2.5 text-caption text-pretty text-ink-soft"
      :class="variant === 'dock' ? 'mx-4 mb-2 bg-tile' : compact ? 'mx-3 mb-2 bg-tile' : 'mx-6 mb-2 bg-bg'"
      data-message-chat-note
    >
      <AppIcon name="information-circle-outline" :size="16" class="mt-px shrink-0" />
      <span>{{ chatNote }}</span>
    </p>

    <div
      v-if="isRequest"
      class="flex flex-wrap items-center gap-x-3 gap-y-2"
      :class="
        variant === 'dock'
          ? 'mx-4 mb-3'
          : compact
            ? 'mx-3 mb-2 border-t border-line pt-3'
            : 'mx-6 mb-3 border-t border-line pt-3.5'
      "
      data-message-request
    >
      <p class="min-w-[200px] flex-1 text-body text-pretty">Accept to move this to Primary. Replying accepts it too.</p>
      <span class="flex items-center gap-2">
        <button
          v-if="blockTarget"
          type="button"
          class="h-touch rounded-full px-3 text-small font-semibold"
          :class="surface === 'bg' ? 'hover:bg-bg' : 'hover:bg-tile'"
          @click="confirmBlock = true"
        >
          Block
        </button>
        <button
          type="button"
          class="h-touch rounded-full px-[18px] text-small font-semibold hover:bg-hover disabled:opacity-40"
          :class="surface === 'bg' ? 'bg-bg' : 'bg-tile'"
          :disabled="action.isPending.value"
          @click="hideRequest"
        >
          Hide
        </button>
        <button
          type="button"
          class="h-touch rounded-full bg-primary px-[18px] text-small font-semibold text-on-primary disabled:opacity-40"
          :disabled="action.isPending.value"
          @click="acceptRequest"
        >
          Accept
        </button>
      </span>
    </div>

    <MessageComposer
      :conversation-id="conversationId"
      :surface="surface"
      :recipient="recipient"
      :compact="compact"
      :class="
        variant === 'dock'
          ? 'px-4 pb-4'
          : compact
            ? 'px-3 pt-1 pb-[max(0.75rem,env(safe-area-inset-bottom))]'
            : 'px-6 pb-6'
      "
    />

    <ConfirmModal
      v-if="confirmBlock && blockTarget"
      :title="`Block ${blockTarget.acct}?`"
      body="They will not be able to follow you or see your posts, and you will not see theirs. They will not be told."
      confirm-label="Block"
      pending-label="Blocking"
      tone="danger"
      :pending="block.isPending.value"
      :error="block.isError.value ? getErrorMessage(block.error.value) : ''"
      @confirm="blockRequest"
      @close="confirmBlock = false"
    />
  </section>
</template>
