<script setup lang="ts">
import { ref } from 'vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useRemoveFromDiscover } from '@/composables/useAdminDiscover'
import { getErrorMessage } from '@/lib/http'
import type { AdminDiscoverRemoval } from '@/types/admin'
import type { Account } from '@/types/pixelfed'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'

const props = defineProps<{
  account: Account
}>()

const emit = defineEmits<{
  close: []
  saved: [removal: AdminDiscoverRemoval]
}>()

const remove = useRemoveFromDiscover()
const note = ref('')
const error = ref('')

function submit() {
  if (remove.isPending.value) {
    return
  }
  error.value = ''
  remove.mutate(
    { kind: 'account', id: props.account.id, ...(note.value.trim() ? { note: note.value.trim() } : {}) },
    {
      onSuccess: (removal) => emit('saved', removal),
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'That account could not be kept out.')
      },
    },
  )
}
</script>

<template>
  <ModalShell :label="`Keep ${account.acct} out of Discover`" panel="w-full max-w-[460px]" @close="emit('close')">
    <form
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      data-discover-keep-out
      @submit.prevent="submit"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Keep out of Discover</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <div class="flex items-center gap-3">
          <Avatar :src="account.avatar" :name="account.username" :size="44" />
          <span class="flex min-w-0 flex-col">
            <span class="truncate font-semibold">{{ account.acct }}</span>
            <span v-if="account.display_name" class="truncate text-small text-mute">
              <EmojiText :text="account.display_name" :emojis="account.emojis" />
            </span>
          </span>
        </div>
        <p class="text-body text-pretty text-ink-soft">
          Their posts stop showing in For you, Trending and categories. Their account is not limited anywhere else. You
          can undo this from Removed.
        </p>
        <FormField label="Note for other staff" for="keep-out-note" :count="note.length" :max="500">
          <input
            id="keep-out-note"
            v-model="note"
            type="text"
            maxlength="500"
            autocomplete="off"
            placeholder="Optional, like Spam"
            :class="inputClass"
          />
        </FormField>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="remove.isPending.value">
          {{ remove.isPending.value ? 'Keeping out' : 'Keep out' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
