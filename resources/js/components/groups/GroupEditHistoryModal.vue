<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import RichText from '@/components/RichText.vue'
import { useGroupHistory } from '@/composables/useGroups'
import { getErrorMessage } from '@/lib/http'
import type { GroupEditKind, GroupRevision } from '@/types/groups'
import { formatDateTime, pluralize, timeAgo } from '@/utils/format'
import { secondaryButton } from '@/utils/form'

const props = defineProps<{
  groupId: string
  kind: GroupEditKind
  itemId: string
}>()

const emit = defineEmits<{
  close: []
}>()

const history = useGroupHistory(
  () => props.groupId,
  () => props.kind,
  () => props.itemId,
)

const noun = computed(() => (props.kind === 'post' ? 'post' : 'comment'))
const versions = computed(() => history.data.value ?? [])
const failure = computed(() =>
  history.isError.value
    ? getErrorMessage(history.error.value, `This ${noun.value}'s history could not be loaded.`)
    : '',
)

function heading(index: number): string {
  return index === versions.value.length - 1 ? 'Posted' : 'Edited'
}

function warning(version: GroupRevision): string {
  return version.spoiler_text || (version.sensitive ? 'Marked sensitive' : '')
}

function described(version: GroupRevision): number {
  return version.media.filter((item) => item.description?.trim()).length
}
</script>

<template>
  <ModalShell label="Edit history" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" data-group-history>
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
        This {{ noun }} hasn't been edited.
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

          <p v-if="warning(version)" class="flex items-center gap-1.5 text-small text-mute">
            <AppIcon name="warning-outline" :size="16" />
            <span class="min-w-0"><EmojiText :text="warning(version)" :emojis="version.emojis" /></span>
          </p>

          <p
            v-if="version.title"
            class="font-display text-[17px] leading-[1.25] font-bold tracking-[-0.02em] break-words"
          >
            <EmojiText :text="version.title" :emojis="version.emojis" />
          </p>
          <RichText
            v-if="version.content_text"
            :text="version.content_text"
            :emojis="version.emojis"
            class="leading-[1.45] break-words"
          />
          <p v-else-if="!version.title" class="text-mute">No text</p>

          <p v-if="version.media.length" class="flex items-center gap-1.5 text-small text-mute">
            <AppIcon name="images-outline" :size="16" />
            {{ pluralize(version.media.length, 'photo', 'photos') }}
            <template v-if="described(version)">
              <span aria-hidden="true">·</span>
              {{ described(version) === version.media.length ? 'all' : described(version) }} with alt text
            </template>
          </p>
        </li>
      </ol>
    </div>
  </ModalShell>
</template>
