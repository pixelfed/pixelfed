<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { COMMENT_POLICIES, type SettableCommentPolicy } from '@/api/compose'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import {
  useCommentBlocks,
  useCommentSettings,
  useUnblockComments,
  useUpdateCommentSettings,
} from '@/composables/useProtectedComments'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import { primaryButton, secondaryButton } from '@/utils/form'

const props = defineProps<{
  status: Status
}>()

const emit = defineEmits<{
  close: []
}>()

const settings = useCommentSettings(() => props.status.id, true)
const update = useUpdateCommentSettings(() => props.status.id)
const blocks = useCommentBlocks(() => props.status.id)
const unblock = useUnblockComments()

const policy = ref<SettableCommentPolicy>('followers')
const locked = ref(false)
const hideNew = ref(false)

watch(
  () => settings.data.value,
  (value) => {
    if (!value) {
      return
    }
    policy.value = value.policy === 'circle' || value.policy === 'open' ? 'followers' : value.policy
    locked.value = value.locked
    hideNew.value = value.hide_new_accounts ?? false
  },
  { immediate: true },
)

const error = computed(() => {
  const failure = update.error.value ?? unblock.error.value
  return failure ? getErrorMessage(failure) : ''
})

function save() {
  update.mutate(
    { policy: policy.value, locked: locked.value, hide_new_accounts: hideNew.value },
    { onSuccess: () => emit('close') },
  )
}
</script>

<template>
  <ModalShell label="Comment settings" @close="emit('close')">
    <form
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      data-comment-settings
      @submit.prevent="save"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Comment settings</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-5 overflow-y-auto px-7 py-5">
        <fieldset class="flex flex-col gap-2">
          <legend class="mb-2 text-small font-semibold text-mute">Who can comment</legend>
          <label
            v-for="option in COMMENT_POLICIES"
            :key="option.value"
            class="flex cursor-pointer items-start gap-3 rounded-2xl border px-3.5 py-3"
            :class="policy === option.value ? 'border-ink' : 'border-line'"
          >
            <input
              v-model="policy"
              type="radio"
              name="comment-policy"
              :value="option.value"
              class="mt-0.5 size-[18px] shrink-0 accent-[var(--color-ink)]"
            />
            <span class="flex flex-col gap-0.5">
              <span class="text-[15px] font-semibold">{{ option.label }}</span>
              <span class="text-caption text-mute">{{ option.hint }}</span>
            </span>
          </label>
        </fieldset>

        <div class="flex flex-col">
          <SwitchRow v-model="locked" label="Lock comments" hint="No new comments. The ones here stay." />
          <SwitchRow
            v-model="hideNew"
            label="Hide comments from new accounts"
            hint="Comments from accounts less than a week old wait for you."
          />
        </div>

        <section class="flex flex-col gap-2" data-comment-blocks>
          <h3 class="text-small font-semibold text-mute">Blocked on this post</h3>
          <p v-if="blocks.isPending.value" class="text-caption text-mute">Loading</p>
          <p v-else-if="!blocks.data.value?.length" class="text-caption text-mute">Nobody is blocked here.</p>
          <ul v-else class="flex flex-col">
            <li v-for="block in blocks.data.value" :key="block.id" class="flex min-h-touch items-center gap-3">
              <span class="min-w-0 flex-1 truncate text-[15px]">
                {{ block.account ? block.account.acct : block.domain }}
                <span v-if="!block.account" class="text-caption text-mute">Whole server</span>
              </span>
              <button
                type="button"
                class="min-h-touch text-small font-semibold text-accent disabled:opacity-40"
                :disabled="unblock.isPending.value"
                @click="unblock.mutate(block.id)"
              >
                Unblock
              </button>
            </li>
          </ul>
          <p class="text-caption text-mute">
            Blocks on all your posts are in
            <RouterLink :to="{ name: 'settingsCommentBlocks' }" class="font-semibold text-accent">
              Privacy settings
            </RouterLink>
          </p>
        </section>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="update.isPending.value || !settings.data.value">
          {{ update.isPending.value ? 'Saving' : 'Save' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
