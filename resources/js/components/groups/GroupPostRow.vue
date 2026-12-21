<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import EmojiText from '@/components/EmojiText.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import type { GroupPost } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
import { groupPostPreview, groupPostRoute } from '@/utils/groups'

const props = defineProps<{
  post: GroupPost
}>()

const { t } = useI18n()
const preview = computed(() => groupPostPreview(props.post))
const route = computed(() => groupPostRoute(props.post.group_id, props.post.id))
const label = computed(() =>
  [
    preview.value.headline,
    props.post.group?.name,
    props.post.account.acct,
    t(
      'webui.groups.group_post_row.like_count',
      { count: formatCount(props.post.favourites_count) },
      props.post.favourites_count,
    ),
    t(
      'webui.groups.group_post_row.comment_count',
      { count: formatCount(props.post.reply_count) },
      props.post.reply_count,
    ),
  ]
    .filter(Boolean)
    .join(', '),
)
</script>

<template>
  <RouterLink
    :to="route"
    :aria-label="label"
    class="flex items-center gap-3.5 rounded-2xl p-3 hover:bg-tile focus-visible:bg-tile"
    data-group-feed-row
  >
    <GroupAvatar :src="post.group?.avatar ?? null" :name="post.group?.name ?? ''" :size="44" class="self-start" />
    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
      <span class="truncate text-small text-mute">
        <span class="font-semibold text-ink">{{ post.group?.name }}</span>
        · {{ post.account.acct }} ·
        <time :datetime="post.created_at">{{ timeAgo(post.created_at, 'short') }}</time>
        <template v-if="post.origin">· {{ post.origin.domain }}</template>
      </span>
      <span class="truncate text-[16px] leading-[1.3] font-semibold" data-group-feed-headline>
        <EmojiText :text="preview.headline" :emojis="post.emojis" />
      </span>
      <span v-if="preview.excerpt" class="truncate text-[14px] text-ink-soft">
        <EmojiText :text="preview.excerpt" :emojis="post.emojis" />
      </span>
      <span class="mt-0.5 flex items-center gap-3.5 text-small font-semibold text-ink-soft" aria-hidden="true">
        <span class="inline-flex items-center gap-1" :class="post.favourited ? 'text-like' : ''">
          <AppIcon :name="post.favourited ? 'heart' : 'heart-outline'" :size="16" />
          {{ formatCount(post.favourites_count) }}
        </span>
        <span class="inline-flex items-center gap-1" :class="post.comments_disabled ? 'text-off' : ''">
          <AppIcon name="chatbubble-outline" :size="15" />
          {{ formatCount(post.reply_count) }}
        </span>
      </span>
    </span>
    <span
      v-if="preview.image && post.sensitive"
      class="flex size-15 shrink-0 items-center justify-center rounded-xl bg-tile text-ink-soft @lg:size-[76px]"
      data-group-feed-sensitive
    >
      <AppIcon name="eye-off-outline" :size="20" />
    </span>
    <img
      v-else-if="preview.image"
      :src="preview.image"
      alt=""
      loading="lazy"
      class="size-15 shrink-0 rounded-xl bg-tile object-cover @lg:size-[76px]"
    />
  </RouterLink>
</template>
