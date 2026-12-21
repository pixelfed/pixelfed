<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import RichText from '@/components/RichText.vue'
import { useGroupHistory } from '@/composables/useGroups'
import { getErrorMessage } from '@/lib/http'
import type { GroupEditKind, GroupRevision } from '@/types/groups'
import { formatCount, formatDateTime, timeAgo } from '@/utils/format'
import { secondaryButton } from '@/utils/form'

const props = defineProps<{
  groupId: string
  kind: GroupEditKind
  itemId: string
}>()

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const history = useGroupHistory(
  () => props.groupId,
  () => props.kind,
  () => props.itemId,
)

const versions = computed(() => history.data.value ?? [])
const failure = computed(() =>
  history.isError.value
    ? getErrorMessage(
        history.error.value,
        props.kind === 'post'
          ? t('webui.groups.group_edit_history_modal.load_failed_post')
          : t('webui.groups.group_edit_history_modal.load_failed_comment'),
      )
    : '',
)

function heading(index: number, created: string): string {
  const time = timeAgo(created, 'long')
  return index === versions.value.length - 1
    ? t('webui.groups.group_edit_history_modal.posted', { time })
    : t('webui.groups.group_edit_history_modal.edited', { time })
}

function warning(version: GroupRevision): string {
  return version.spoiler_text || (version.sensitive ? t('webui.groups.group_edit_history_modal.marked_sensitive') : '')
}

function described(version: GroupRevision): number {
  return version.media.filter((item) => item.description?.trim()).length
}
</script>

<template>
  <ModalShell :label="t('webui.groups.group_edit_history_modal.title')" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" data-group-history>
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.groups.group_edit_history_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>

      <div v-if="history.isPending.value" class="flex min-h-60 items-center justify-center text-mute" role="status">
        {{ t('webui.groups.group_edit_history_modal.loading') }}
      </div>

      <div v-else-if="failure" class="flex min-h-60 flex-col items-center justify-center gap-4 p-7 text-center">
        <p class="text-mute" role="alert">{{ failure }}</p>
        <button type="button" :class="secondaryButton" @click="history.refetch()">
          {{ t('webui.common.try_again') }}
        </button>
      </div>

      <p v-else-if="versions.length === 0" class="flex min-h-60 items-center justify-center p-7 text-center text-mute">
        {{
          kind === 'post'
            ? t('webui.groups.group_edit_history_modal.unedited_post')
            : t('webui.groups.group_edit_history_modal.unedited_comment')
        }}
      </p>

      <ol
        v-else
        class="flex min-h-0 flex-col overflow-y-auto"
        :aria-label="t('webui.groups.group_edit_history_modal.versions')"
      >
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
                {{ heading(index, version.created_at) }}
              </time>
            </div>
            <span v-if="index === 0" class="shrink-0 rounded-full bg-tile px-2.5 py-1 text-caption font-semibold">
              {{ t('webui.groups.group_edit_history_modal.current') }}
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
          <p v-else-if="!version.title" class="text-mute">{{ t('webui.groups.group_edit_history_modal.no_text') }}</p>

          <p v-if="version.media.length" class="flex items-center gap-1.5 text-small text-mute">
            <AppIcon name="images-outline" :size="16" />
            {{
              t(
                'webui.groups.group_edit_history_modal.photo_count',
                { count: formatCount(version.media.length) },
                version.media.length,
              )
            }}
            <template v-if="described(version)">
              <span aria-hidden="true">·</span>
              {{
                described(version) === version.media.length
                  ? t('webui.groups.group_edit_history_modal.alt_all')
                  : t('webui.groups.group_edit_history_modal.alt_some', { count: described(version) })
              }}
            </template>
          </p>
        </li>
      </ol>
    </div>
  </ModalShell>
</template>
