<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
import { keys } from '@/api/keys'
import { fetchPrivacySettings } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import ConversationRow from '@/components/ConversationRow.vue'
import IconButton from '@/components/IconButton.vue'
import InboxMenu from '@/components/InboxMenu.vue'
import { useConversationAction, useConversations } from '@/composables/useDirect'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useToast } from '@/composables/useToast'
import { useUnreadCounts } from '@/composables/useUnreadCounts'
import { getErrorMessage } from '@/lib/http'
import type { Conversation, Inbox } from '@/types/direct'
import { conversationTitle } from '@/utils/direct'
import { formatBadge } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    activeId?: string
    variant?: 'rail' | 'dock'
    inbox?: Inbox
  }>(),
  {
    activeId: '',
    variant: 'rail',
    inbox: 'primary',
  },
)

const emit = defineEmits<{
  compose: []
}>()

const filter = ref('')
const sentinel = ref<HTMLElement | null>(null)
const unhidingId = ref<string | null>(null)
const query = useConversations(() => props.inbox)
const counts = useUnreadCounts()
const privacy = useQuery({ queryKey: keys.settings('privacy'), queryFn: fetchPrivacySettings, staleTime: 60_000 })
const action = useConversationAction()
const toast = useToast()

const hidden = computed(() => props.inbox === 'hidden')
const requests = computed(() => counts.data.value?.messages.requests ?? 0)
const showTabs = computed(
  () => !hidden.value && (props.inbox === 'requests' || requests.value > 0 || privacy.data.value?.public_dm === false),
)
const tabs = computed(() =>
  (['primary', 'requests'] as const).map((key) => ({
    key,
    label: key === 'primary' ? 'Primary' : 'Requests',
    count: key === 'requests' ? requests.value : 0,
    to: {
      name: 'messages',
      ...(props.activeId ? { params: { id: props.activeId } } : {}),
      query: key === 'primary' ? {} : { inbox: key },
    },
  })),
)

const conversations = computed(() => query.data.value?.pages.flatMap((page) => page.data) ?? [])
const visible = computed(() => {
  const term = filter.value.trim().toLowerCase()
  if (!term) {
    return conversations.value
  }
  return conversations.value.filter((conversation) => conversationTitle(conversation).toLowerCase().includes(term))
})
const emptyText = computed(() => {
  if (filter.value) {
    return 'No conversations match.'
  }
  return props.inbox === 'requests'
    ? 'No message requests.'
    : props.inbox === 'hidden'
      ? 'No hidden conversations.'
      : 'No messages yet.'
})

watch(
  () => props.inbox,
  () => {
    filter.value = ''
  },
)

function unhide(conversation: Conversation) {
  unhidingId.value = conversation.id
  action.mutate(
    { id: conversation.id, action: 'unhide' },
    {
      onSuccess: () =>
        toast.show({
          message: `Moved ${conversationTitle(conversation)} back to ${conversation.state === 'request' ? 'Requests' : 'Primary'}`,
          action: { label: 'Undo', run: () => action.mutate({ id: conversation.id, action: 'hide' }) },
        }),
      onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
      onSettled: () => {
        unhidingId.value = null
      },
    },
  )
}

useInfiniteScroll(
  sentinel,
  () => {
    if (query.hasNextPage.value && !query.isFetchingNextPage.value) {
      query.fetchNextPage()
    }
  },
  '200px',
)
</script>

<template>
  <section aria-label="Conversations" class="flex min-h-0 min-w-0 flex-col" :class="variant === 'dock' ? 'gap-3' : ''">
    <header
      v-if="hidden"
      class="flex shrink-0 items-center gap-1"
      :class="variant === 'rail' ? 'h-16 px-3' : 'h-[52px]'"
    >
      <RouterLink
        :to="{ name: 'messages' }"
        aria-label="Back to messages"
        class="flex size-touch items-center justify-center rounded-full hover:bg-tile"
        :class="variant === 'dock' ? '-ml-2.5' : ''"
      >
        <AppIcon name="chevron-back" :size="24" />
      </RouterLink>
      <h1 class="font-display text-title">Hidden</h1>
    </header>
    <header v-else-if="variant === 'rail'" class="flex h-16 shrink-0 items-center justify-between pr-3 pl-6">
      <h1 class="font-display text-title">Messages</h1>
      <span class="flex items-center">
        <InboxMenu :inbox="inbox" variant="rail" />
        <IconButton icon="create-outline" label="New message" @click="emit('compose')" />
      </span>
    </header>

    <p
      v-if="hidden"
      class="shrink-0 text-small text-pretty text-mute"
      :class="variant === 'rail' ? 'px-6 pb-3' : 'px-1'"
      data-hidden-note
    >
      Hidden conversations don't notify you, even when new messages arrive. Unhide one or reply to bring it back.
    </p>

    <div v-else class="flex shrink-0 items-center gap-2" :class="variant === 'rail' ? 'px-4 pb-3' : ''">
      <label
        class="flex min-w-0 flex-1 items-center gap-2.5 rounded-full bg-tile"
        :class="variant === 'dock' ? 'h-[52px] px-5' : 'h-touch px-4'"
      >
        <span class="text-mute">
          <AppIcon name="search-outline" :size="variant === 'dock' ? 20 : 18" />
        </span>
        <input
          v-model="filter"
          type="search"
          placeholder="Search messages"
          aria-label="Search messages"
          class="min-w-0 flex-1 bg-transparent outline-none placeholder:text-mute [&::-webkit-search-cancel-button]:hidden"
          :class="variant === 'dock' ? 'text-[16px]' : 'text-[15px]'"
        />
      </label>
      <template v-if="variant === 'dock'">
        <InboxMenu :inbox="inbox" variant="dock" />
        <button
          type="button"
          aria-label="New message"
          class="flex size-[52px] shrink-0 items-center justify-center rounded-full bg-primary text-on-primary"
          @click="emit('compose')"
        >
          <AppIcon name="create-outline" :size="22" />
        </button>
      </template>
    </div>

    <nav
      v-if="showTabs"
      aria-label="Inbox"
      class="flex shrink-0 gap-2"
      :class="variant === 'rail' ? 'px-4 pb-2' : ''"
      data-inbox-tabs
    >
      <RouterLink
        v-for="tab in tabs"
        :key="tab.key"
        :to="tab.to"
        :aria-current="inbox === tab.key ? 'page' : undefined"
        class="inline-flex h-9 items-center gap-2 rounded-full text-[14px] font-semibold"
        :class="[
          inbox === tab.key ? 'bg-primary text-on-primary' : 'bg-tile text-ink hover:bg-hover',
          tab.count ? 'pr-2 pl-4' : 'px-4',
        ]"
      >
        {{ tab.label }}
        <span
          v-if="tab.count"
          class="min-w-5 rounded-full bg-accent px-1.5 text-center text-caption leading-5 font-semibold text-on-accent"
        >
          {{ formatBadge(tab.count) }}
        </span>
      </RouterLink>
    </nav>

    <p
      v-if="inbox === 'requests'"
      class="shrink-0 text-small text-pretty text-mute"
      :class="variant === 'rail' ? 'px-6 pb-2' : 'px-1'"
      data-requests-note
    >
      Messages from people you don't follow. Accept one to move it to Primary.
    </p>

    <div class="flex min-h-0 flex-1 flex-col gap-0.5 overflow-y-auto" :class="variant === 'rail' ? 'px-3 pb-4' : ''">
      <div
        v-if="query.isPending.value"
        class="flex animate-pulse flex-col gap-4 p-3 motion-reduce:animate-none"
        aria-hidden="true"
      >
        <div v-for="n in 4" :key="n" class="flex items-center gap-3">
          <span class="size-14 rounded-full bg-tile" />
          <span class="h-3.5 flex-1 rounded-full bg-tile" />
        </div>
      </div>

      <p v-else-if="query.isError.value" class="p-3 text-mute">Messages did not load.</p>

      <p v-else-if="visible.length === 0" class="p-3 text-mute">{{ emptyText }}</p>

      <ConversationRow
        v-for="conversation in visible"
        v-else
        :key="conversation.id"
        :conversation="conversation"
        :active="conversation.id === props.activeId"
        :inbox="inbox"
        :unhiding="unhidingId === conversation.id"
        @unhide="unhide"
      />

      <div ref="sentinel" class="h-px shrink-0" />
    </div>
  </section>
</template>
