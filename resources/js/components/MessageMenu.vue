<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import ReportModal from '@/components/ReportModal.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useDeleteMessage } from '@/composables/useDirect'
import type { DirectMessage } from '@/types/direct'
import type { Account } from '@/types/pixelfed'
import { deleteCopy, messagePreview, messageText, storyContext } from '@/utils/direct'

const props = defineProps<{
  message: DirectMessage
  participants: Account[]
}>()

const emit = defineEmits<{ like: [] }>()

const remove = useDeleteMessage()

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const confirming = ref(false)
const reporting = ref(false)

let copiedTimer: ReturnType<typeof setTimeout> | null = null

const text = computed(() => messageText(props.message))
const copy = computed(() => deleteCopy(props.message, props.participants))
const kind = computed(() => storyContext(props.message)?.kind ?? null)
const sender = computed(() => props.participants.find((account) => account.id === props.message.sender_id) ?? null)
const noun = computed(() => (kind.value === 'reply' ? 'reply' : kind.value === 'reaction' ? 'reaction' : 'message'))
const excerpt = computed(() =>
  sender.value ? { account: sender.value, text: messagePreview(props.message), emojis: props.message.emojis } : null,
)
const title = computed(() => {
  if (!props.message.is_author) {
    return sender.value ? `Message from ${sender.value.username}` : 'Message'
  }
  return kind.value === 'reply' ? 'Your reply' : kind.value === 'reaction' ? 'Your reaction' : 'Your message'
})

async function copyText() {
  try {
    await navigator.clipboard.writeText(text.value)
    copied.value = true
    copiedTimer = setTimeout(() => {
      copied.value = false
      dropdown.value?.close()
    }, 900)
  } catch {
    dropdown.value?.close()
  }
}

function onDelete() {
  remove.mutate(props.message, {
    onSuccess: () => {
      confirming.value = false
    },
  })
}

function close() {
  confirming.value = false
  remove.reset()
}

onBeforeUnmount(() => {
  if (copiedTimer) {
    clearTimeout(copiedTimer)
  }
})

defineExpose({ open: () => dropdown.value?.open() })
</script>

<template>
  <DropdownMenu ref="dropdown" label="Message options" :align="message.is_author ? 'end' : 'start'" :title="title">
    <template #trigger="{ toggle, expanded }">
      <button
        type="button"
        aria-label="Message options"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        class="relative flex size-7 items-center justify-center rounded-full text-mute transition-opacity group-hover/message:opacity-100 before:absolute before:-inset-1.5 before:content-[''] hover:bg-hover hover:text-ink focus-visible:opacity-100"
        :class="expanded ? 'bg-hover text-ink opacity-100' : 'opacity-0'"
        data-message-menu
        @click="toggle"
      >
        <AppIcon name="ellipsis-horizontal" :size="16" />
      </button>
    </template>

    <DropdownItem :icon="message.liked ? 'heart' : 'heart-outline'" @select="emit('like')">
      {{ message.liked ? 'Unlike' : 'Like' }}
    </DropdownItem>
    <DropdownItem v-if="text" icon="copy-outline" keep-open @select="copyText">
      {{ copied ? 'Copied' : 'Copy text' }}
    </DropdownItem>
    <DropdownItem
      v-if="message.is_author"
      :icon="copy.icon"
      tone="danger"
      :sub="copy.sub"
      divided
      @select="confirming = true"
    >
      {{ copy.item }}
    </DropdownItem>
    <DropdownItem v-else icon="flag-outline" tone="danger" divided @select="reporting = true">Report</DropdownItem>
  </DropdownMenu>

  <ConfirmModal
    v-if="confirming"
    :title="copy.title"
    :body="copy.body"
    :confirm-label="copy.confirm"
    :pending-label="copy.pending"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? copy.failed : ''"
    @confirm="onDelete"
    @close="close"
  />

  <ReportModal
    v-if="reporting"
    object-type="direct_message"
    :object-id="message.id"
    :name="sender?.acct ?? ''"
    :noun="noun"
    :excerpt="excerpt"
    @close="reporting = false"
  />
</template>
