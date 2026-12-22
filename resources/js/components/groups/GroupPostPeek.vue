<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import type { GroupPost } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
import { groupPostPreview, groupPostRoute } from '@/utils/groups'

const props = defineProps<{
  post: GroupPost
}>()

const emit = defineEmits<{
  close: []
  open: []
}>()

const { t } = useI18n()
const preview = computed(() => groupPostPreview(props.post))
const warning = computed(() => props.post.spoiler_text?.trim() ?? '')
const title = computed(() => props.post.title?.trim() || '')
const body = computed(() => (title.value ? props.post.content_text.trim() : preview.value.excerpt))
const heading = computed(() => title.value || (warning.value ? warning.value : preview.value.headline))
const reply = computed(() => props.post.top_comment ?? null)
</script>

<template>
  <ModalShell
    :label="heading"
    padding="p-0 sm:p-6"
    panel="mt-auto w-full sm:mt-0 sm:max-w-[460px]"
    @close="emit('close')"
  >
    <div
      class="flex max-h-[88dvh] w-full flex-col gap-3.5 overflow-y-auto rounded-t-[26px] bg-surface px-[22px] pt-2.5 pb-[max(1.5rem,env(safe-area-inset-bottom))] sm:rounded-tile sm:pt-5"
      data-group-peek
    >
      <span class="mx-auto h-[5px] w-9 shrink-0 rounded-full bg-edge sm:hidden" aria-hidden="true" />

      <header class="flex items-center gap-2.5">
        <Avatar :src="post.account.avatar" :name="post.account.username" :size="36" />
        <span class="flex min-w-0 flex-1 flex-col">
          <strong class="truncate text-[14px] font-semibold">{{ post.account.acct }}</strong>
          <time :datetime="post.created_at" class="text-caption text-mute">{{ timeAgo(post.created_at) }}</time>
        </span>
        <span class="-mr-2.5 shrink-0">
          <IconButton icon="close" :label="t('webui.common.close')" :size="20" @click="emit('close')" />
        </span>
      </header>

      <h2 class="font-display text-[19px] leading-[1.25] font-bold tracking-[-0.02em] wrap-anywhere">
        <EmojiText :text="heading" :emojis="post.emojis" />
      </h2>

      <p
        v-if="warning"
        class="flex items-center gap-2 rounded-2xl bg-tile px-3.5 py-3 text-small text-ink-soft"
        data-peek-warning
      >
        <AppIcon name="eye-off-outline" :size="16" class="shrink-0" />
        <span>{{ t('webui.groups.group_post_peek.warning_hint') }}</span>
      </p>
      <p
        v-else-if="body"
        class="line-clamp-6 text-[14.5px] leading-[1.5] wrap-anywhere whitespace-pre-line text-ink-soft"
        data-peek-body
      >
        <EmojiText :text="body" :emojis="post.emojis" />
      </p>

      <div v-if="reply && !warning" class="flex gap-2.5 rounded-2xl bg-tile p-3" data-peek-reply>
        <Avatar :src="reply.account.avatar" :name="reply.account.username" :size="26" />
        <span class="flex min-w-0 flex-col gap-0.5">
          <span class="truncate text-[13px] font-semibold">
            {{ reply.account.acct }}
            <span class="text-[11.5px] text-accent">· {{ t('webui.groups.group_post_peek.most_liked_reply') }}</span>
          </span>
          <span class="line-clamp-3 text-[13px] leading-[1.45] wrap-anywhere text-ink-soft">
            <EmojiText :text="reply.content_text" :emojis="reply.emojis" />
          </span>
        </span>
      </div>

      <span class="flex items-center gap-3 text-caption text-mute">
        <span class="inline-flex items-center gap-1">
          <AppIcon name="chatbubble-outline" :size="14" />
          {{
            t('webui.groups.group_post_peek.comment_count', { count: formatCount(post.reply_count) }, post.reply_count)
          }}
        </span>
        <span class="inline-flex items-center gap-1">
          <AppIcon name="heart-outline" :size="14" />
          {{ formatCount(post.favourites_count) }}
        </span>
      </span>

      <div class="mt-1 flex gap-2.5">
        <button
          type="button"
          class="inline-flex h-12 flex-1 items-center justify-center rounded-full bg-tile text-[15px] font-semibold"
          data-peek-keep
          @click="emit('close')"
        >
          {{ t('webui.groups.group_post_peek.keep_writing') }}
        </button>
        <RouterLink
          :to="groupPostRoute(post.group_id, post.id)"
          class="inline-flex h-12 flex-1 items-center justify-center gap-1.5 rounded-full bg-ink text-[15px] font-semibold text-bg"
          data-peek-open
          @click="emit('open')"
        >
          {{ t('webui.common.open_post') }}
          <AppIcon name="arrow-forward" :size="16" />
        </RouterLink>
      </div>
      <span class="text-center text-caption text-mute">{{ t('webui.groups.group_post_peek.kept_hint') }}</span>
    </div>
  </ModalShell>
</template>
