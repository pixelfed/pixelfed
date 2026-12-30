<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import AvatarPair from '@/components/AvatarPair.vue'
import ConversationMenu from '@/components/ConversationMenu.vue'
import EmojiText from '@/components/EmojiText.vue'
import type { Conversation, Inbox } from '@/types/direct'
import { conversationTitle, inboxPreview } from '@/utils/direct'
import { timeAgo } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    conversation: Conversation
    active?: boolean
    inbox?: Inbox
    unhiding?: boolean
  }>(),
  {
    active: false,
    inbox: 'primary',
    unhiding: false,
  },
)

const emit = defineEmits<{
  unhide: [conversation: Conversation]
}>()

const menuOpen = ref(false)

const unread = computed(() => props.conversation.unread_count > 0)
const hiddenList = computed(() => props.inbox === 'hidden')
const stamp = computed(() =>
  timeAgo(props.conversation.last_message?.created_at ?? props.conversation.updated_at, 'short'),
)
const link = computed(() => ({
  name: 'messages',
  params: { id: props.conversation.id },
  query: props.inbox === 'primary' ? {} : { inbox: props.inbox },
}))
</script>

<template>
  <div class="group/row relative" data-conversation-row>
    <RouterLink
      :to="link"
      :aria-current="active ? 'true' : undefined"
      class="flex min-h-[72px] items-center gap-3 rounded-2xl py-2 pl-3 hover:bg-tile"
      :class="[
        active ? 'bg-tile' : '',
        hiddenList ? 'pr-24' : menuOpen ? 'pr-14' : 'pr-3 group-focus-within/row:pr-14 group-hover/row:pr-14',
      ]"
    >
      <AvatarPair :accounts="conversation.participants" :size="56" />
      <span class="flex min-w-0 flex-1 flex-col">
        <span class="flex min-w-0 items-center gap-1.5">
          <span class="truncate text-[15px]" :class="unread || active ? 'font-semibold' : ''">
            {{ conversationTitle(conversation) }}
          </span>
          <span v-if="conversation.muted" role="img" aria-label="Muted" class="shrink-0 text-dim">
            <AppIcon name="notifications-off-outline" :size="14" />
          </span>
        </span>
        <span class="flex min-w-0 gap-1 text-small" :class="unread ? 'font-semibold' : 'text-mute'">
          <span class="truncate">
            <EmojiText :text="inboxPreview(conversation.last_message)" :emojis="conversation.last_message?.emojis" />
          </span>
          <span v-if="stamp" class="shrink-0">· {{ stamp }}</span>
        </span>
      </span>
      <span v-if="unread" role="img" aria-label="Unread" class="size-2.5 shrink-0 rounded-full bg-accent" />
    </RouterLink>

    <div class="absolute top-1/2 right-3 flex -translate-y-1/2 items-center">
      <button
        v-if="hiddenList"
        type="button"
        class="min-h-touch px-1 text-small font-semibold text-accent disabled:text-mute"
        :disabled="unhiding"
        :aria-label="`Unhide ${conversationTitle(conversation)}`"
        @click="emit('unhide', conversation)"
      >
        Unhide
      </button>
      <ConversationMenu
        v-else
        :conversation="conversation"
        trigger="row"
        @open="menuOpen = true"
        @close="menuOpen = false"
      />
    </div>
  </div>
</template>
