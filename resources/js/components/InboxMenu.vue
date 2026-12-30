<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import { useMarkAllRead } from '@/composables/useDirect'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { Inbox } from '@/types/direct'
import { pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    inbox?: Inbox
    variant?: 'rail' | 'dock'
  }>(),
  {
    inbox: 'primary',
    variant: 'rail',
  },
)

const toast = useToast()
const markAll = useMarkAllRead()

function readAll() {
  markAll.mutate(props.inbox, {
    onSuccess: (result) =>
      toast.show({
        message: result.marked
          ? `Marked ${pluralize(result.marked, 'conversation', 'conversations')} as read`
          : 'Everything is already read',
        icon: 'checkmark-done-outline',
      }),
    onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
  })
}
</script>

<template>
  <DropdownMenu label="More options" title="Messages" align="start" :width="272">
    <template #trigger="{ toggle, expanded }">
      <button
        type="button"
        aria-label="More options"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        class="flex shrink-0 items-center justify-center rounded-full"
        :class="
          variant === 'dock'
            ? 'size-[52px] bg-tile hover:bg-hover'
            : ['size-touch hover:bg-tile', expanded ? 'bg-tile' : '']
        "
        data-inbox-menu
        @click="toggle"
      >
        <AppIcon name="ellipsis-horizontal" :size="22" />
      </button>
    </template>

    <DropdownItem icon="checkmark-done-outline" :disabled="markAll.isPending.value" @select="readAll">
      Mark all as read
    </DropdownItem>
    <DropdownItem icon="eye-off-outline" :to="{ name: 'messages', query: { inbox: 'hidden' } }">
      Hidden conversations
    </DropdownItem>
    <DropdownItem icon="options-outline" :to="{ name: 'settingsPrivacy' }" sub="Who can message you" divided>
      Message settings
    </DropdownItem>
  </DropdownMenu>
</template>
