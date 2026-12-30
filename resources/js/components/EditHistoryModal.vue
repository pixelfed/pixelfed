<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import RichText from '@/components/RichText.vue'
import { useStatusHistory } from '@/composables/usePostEditor'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import { formatDateTime, timeAgo } from '@/utils/format'
import { secondaryButton } from '@/utils/form'

const props = defineProps<{
  status: Status
}>()

const emit = defineEmits<{
  close: []
}>()

const history = useStatusHistory(() => props.status.id)

const versions = computed(() => history.data.value ?? [])
const failure = computed(() =>
  history.isError.value ? getErrorMessage(history.error.value, "This post's history could not be loaded.") : '',
)

function heading(index: number): string {
  if (index === versions.value.length - 1) {
    return 'Posted'
  }
  return 'Edited'
}
</script>

<template>
  <ModalShell label="Edit history" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Edit history</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div v-if="history.isPending.value" class="flex min-h-60 items-center justify-center text-mute" role="status">
        Loading history
      </div>

      <div v-else-if="failure" class="flex min-h-60 flex-col items-center justify-center gap-4 p-7 text-center">
        <p class="text-mute" role="alert">{{ failure }}</p>
        <button type="button" :class="secondaryButton" @click="history.refetch()">Try again</button>
      </div>

      <p v-else-if="versions.length === 0" class="flex min-h-60 items-center justify-center p-7 text-center text-mute">
        This post hasn't been edited.
      </p>

      <ol v-else class="flex min-h-0 flex-col overflow-y-auto" aria-label="Versions, newest first">
        <li
          v-for="(version, index) in versions"
          :key="`${version.created_at}-${index}`"
          class="flex flex-col gap-2.5 border-b border-line px-7 py-4 last:border-b-0"
        >
          <div class="flex items-center gap-2.5">
            <Avatar :src="version.account.avatar" :name="version.account.username" :size="28" />
            <div class="flex min-w-0 flex-1 flex-col">
              <span class="truncate text-[15px] font-semibold">{{ version.account.username }}</span>
              <time
                :datetime="version.created_at"
                :title="formatDateTime(version.created_at)"
                class="text-caption text-mute"
              >
                {{ heading(index) }} {{ timeAgo(version.created_at, 'long') }}
              </time>
            </div>
            <span v-if="index === 0" class="shrink-0 rounded-full bg-tile px-2.5 py-1 text-caption font-semibold">
              Current
            </span>
          </div>

          <p v-if="version.sensitive" class="flex items-center gap-1.5 text-small text-mute">
            <AppIcon name="eye-off-outline" :size="16" />
            <span class="min-w-0">
              <EmojiText v-if="version.spoiler_text" :text="version.spoiler_text" :emojis="version.emojis" />
              <template v-else>Marked sensitive</template>
            </span>
          </p>

          <RichText
            v-if="version.content"
            :html="version.content"
            :emojis="version.emojis"
            class="leading-[1.45] break-words"
          />
          <p v-else class="text-mute">No caption</p>
        </li>
      </ol>
    </div>
  </ModalShell>
</template>
