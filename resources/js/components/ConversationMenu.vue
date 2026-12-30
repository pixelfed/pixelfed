<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import { blockAccount, unblockAccount } from '@/api/relationships'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useConversationAction, useMarkConversationRead } from '@/composables/useDirect'
import { useRelationship } from '@/composables/useFollow'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { Conversation, ConversationAction } from '@/types/direct'
import { conversationTitle } from '@/utils/direct'

const props = withDefaults(
  defineProps<{
    conversation: Conversation
    trigger?: 'row' | 'header'
  }>(),
  {
    trigger: 'row',
  },
)

const emit = defineEmits<{
  open: []
  close: []
}>()

const route = useRoute()
const router = useRouter()
const toast = useToast()
const action = useConversationAction()
const markRead = useMarkConversationRead()

const leaving = ref(false)
const opened = ref(false)
const confirmBlock = ref(false)
const queryClient = useQueryClient()

const title = computed(() => conversationTitle(props.conversation))
const isGroup = computed(() => props.conversation.participants.length > 1)
const isRequest = computed(() => props.conversation.state === 'request')
const isOpen = computed(() => route.name === 'messages' && route.params.id === props.conversation.id)
const partner = computed(() =>
  props.conversation.participants.length === 1 ? props.conversation.participants[0] : null,
)
const profile = computed(() => (partner.value ? { name: 'profile', params: { username: partner.value.acct } } : null))
const relationship = useRelationship(() => partner.value?.id, opened)
const blocking = computed(() => !!relationship.data.value?.blocking)
const block = useMutation({
  mutationFn: (id: string) => (blocking.value ? unblockAccount(id) : blockAccount(id)),
  onSuccess: (next, id) => {
    queryClient.setQueryData(keys.relationship(id), next)
    queryClient.invalidateQueries({ queryKey: keys.profiles() })
    queryClient.invalidateQueries({ queryKey: keys.messages(props.conversation.id) })
    queryClient.invalidateQueries({ queryKey: keys.conversations() })
    confirmBlock.value = false
    const acct = partner.value?.acct ?? ''
    toast.show({ message: next.blocking ? `Blocked ${acct}` : `Unblocked ${acct}` })
  },
  onError: (error) => {
    if (!confirmBlock.value) {
      toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') })
    }
  },
})

function run(next: ConversationAction, done?: () => void) {
  const id = props.conversation.id
  action.mutate(
    { id, action: next },
    {
      onSuccess: () => done?.(),
      onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
    },
  )
}

function hide() {
  const id = props.conversation.id
  run('hide', () =>
    toast.show({
      message: isRequest.value ? 'Request hidden' : 'Conversation hidden',
      icon: 'eye-off-outline',
      action: { label: 'Undo', run: () => action.mutate({ id, action: 'unhide' }) },
    }),
  )
}

function unhide() {
  const id = props.conversation.id
  run('unhide', () =>
    toast.show({
      message: isRequest.value ? 'Moved back to Requests' : 'Moved back to Primary',
      action: { label: 'Undo', run: () => action.mutate({ id, action: 'hide' }) },
    }),
  )
}

function mute() {
  const muting = !props.conversation.muted
  run(muting ? 'mute' : 'unmute', () =>
    toast.show({
      message: muting ? 'Muted. You will not get notifications for it.' : 'Unmuted',
      icon: muting ? 'notifications-off-outline' : 'notifications-outline',
    }),
  )
}

function accept() {
  run('accept', () => toast.show({ message: 'Moved to Primary' }))
}

function onOpen() {
  opened.value = true
  emit('open')
}

function onBlock() {
  const target = partner.value
  if (!target) {
    return
  }
  if (blocking.value) {
    block.mutate(target.id)
  } else {
    block.reset()
    confirmBlock.value = true
  }
}

function leave() {
  run('leave', () => {
    leaving.value = false
    toast.show({ message: `You left ${title.value}` })
    if (isOpen.value) {
      router.push({ name: 'messages' })
    }
  })
}
</script>

<template>
  <DropdownMenu label="Conversation options" :title="title" @open="onOpen" @close="emit('close')">
    <template #trigger="{ toggle, expanded }">
      <button
        v-if="trigger === 'row'"
        type="button"
        aria-label="Conversation options"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        class="flex size-9 items-center justify-center rounded-full bg-hover-strong text-ink transition-opacity group-hover/row:opacity-100 focus-visible:opacity-100 [@media(hover:none)]:hidden"
        :class="expanded ? 'opacity-100' : 'opacity-0'"
        data-conversation-menu
        @click.stop.prevent="toggle"
      >
        <AppIcon name="ellipsis-horizontal" :size="18" />
      </button>
      <button
        v-else
        type="button"
        aria-label="Conversation options"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        class="flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile"
        :class="expanded ? 'bg-tile' : ''"
        data-conversation-menu
        @click="toggle"
      >
        <AppIcon name="ellipsis-horizontal" :size="22" />
      </button>
    </template>

    <DropdownItem v-if="isRequest" icon="checkmark-outline" @select="accept">Accept</DropdownItem>
    <DropdownItem v-if="conversation.unread_count > 0" icon="mail-outline" @select="markRead.mutate(conversation.id)">
      Mark as read
    </DropdownItem>
    <DropdownItem :icon="conversation.muted ? 'notifications-outline' : 'notifications-off-outline'" @select="mute">
      {{ conversation.muted ? 'Unmute' : 'Mute' }}
    </DropdownItem>
    <DropdownItem v-if="conversation.hidden" icon="eye-outline" @select="unhide">Unhide</DropdownItem>
    <DropdownItem v-else icon="eye-off-outline" @select="hide">Hide</DropdownItem>
    <template v-if="partner">
      <DropdownItem icon="person-outline" divided :to="profile">View profile</DropdownItem>
      <DropdownItem
        icon="ban-outline"
        tone="danger"
        :disabled="block.isPending.value || relationship.isPending.value"
        @select="onBlock"
      >
        {{ blocking ? 'Unblock' : 'Block' }}
      </DropdownItem>
    </template>
    <DropdownItem v-if="isGroup && !isRequest" icon="exit-outline" tone="danger" divided @select="leaving = true">
      Leave group
    </DropdownItem>
  </DropdownMenu>

  <ConfirmModal
    v-if="leaving"
    :title="`Leave ${title}?`"
    body="You will stop getting messages from this group."
    confirm-label="Leave"
    pending-label="Leaving"
    tone="danger"
    :pending="action.isPending.value"
    :error="action.isError.value ? getErrorMessage(action.error.value) : ''"
    @confirm="leave"
    @close="leaving = false"
  />

  <ConfirmModal
    v-if="confirmBlock && partner"
    :title="`Block ${partner.acct}?`"
    body="They will not be able to follow you or see your posts, and you will not see theirs. They will not be told."
    confirm-label="Block"
    pending-label="Blocking"
    tone="danger"
    :pending="block.isPending.value"
    :error="block.isError.value ? getErrorMessage(block.error.value) : ''"
    @confirm="block.mutate(partner.id)"
    @close="confirmBlock = false"
  />
</template>
