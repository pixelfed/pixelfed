<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useDeleteMessage } from '@/composables/useDirect'
import type { DirectMessage } from '@/types/direct'
import type { Account } from '@/types/pixelfed'
import { deleteCopy, messageText, storyContext } from '@/utils/direct'

const props = defineProps<{
  message: DirectMessage
  participants: Account[]
}>()

const remove = useDeleteMessage()

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const confirming = ref(false)

let copiedTimer: ReturnType<typeof setTimeout> | null = null

const text = computed(() => messageText(props.message))
const copy = computed(() => deleteCopy(props.message, props.participants))
const title = computed(() => {
  if (!props.message.is_author) {
    const sender = props.participants.find((account) => account.id === props.message.sender_id)
    return sender ? `Message from ${sender.username}` : 'Message'
  }
  const kind = storyContext(props.message)?.kind
  return kind === 'reply' ? 'Your reply' : kind === 'reaction' ? 'Your reaction' : 'Your message'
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

    <DropdownItem v-if="text" icon="copy-outline" keep-open @select="copyText">
      {{ copied ? 'Copied' : 'Copy text' }}
    </DropdownItem>
    <DropdownItem
      v-if="message.is_author"
      :icon="copy.icon"
      tone="danger"
      :sub="copy.sub"
      :divided="!!text"
      @select="confirming = true"
    >
      {{ copy.item }}
    </DropdownItem>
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
</template>
