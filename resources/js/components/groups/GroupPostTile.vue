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
const textOnly = computed(() => !preview.value.image)
const label = computed(() =>
  [
    preview.value.headline,
    props.post.group?.name,
    props.post.account.acct,
    t(
      'webui.groups.group_post_tile.like_count',
      { count: formatCount(props.post.favourites_count) },
      props.post.favourites_count,
    ),
    t(
      'webui.groups.group_post_tile.comment_count',
      { count: formatCount(props.post.reply_count) },
      props.post.reply_count,
    ),
  ]
    .filter(Boolean)
    .join(', '),
)
</script>

<template>
  <article
    class="overflow-hidden rounded-[22px] bg-surface ring-1 ring-line ring-inset dark:bg-screen"
    data-group-feed-card
  >
    <RouterLink :to="route" :aria-label="label" class="flex flex-col">
      <span
        v-if="preview.image && post.sensitive"
        class="flex aspect-[16/10] flex-col items-center justify-center gap-1.5 bg-tile text-ink-soft"
        data-group-feed-sensitive
      >
        <AppIcon name="eye-off-outline" :size="24" />
        <span class="text-small font-semibold">{{ t('webui.common.sensitive_content') }}</span>
      </span>
      <span v-else-if="preview.image" class="relative block bg-tile" :style="{ aspectRatio: String(preview.aspect) }">
        <img :src="preview.image" alt="" loading="lazy" class="absolute inset-0 size-full object-cover" />
        <span
          v-if="preview.photos > 1"
          class="absolute top-2.5 right-2.5 inline-flex h-6 items-center gap-1 rounded-full bg-black/55 px-2 text-caption font-semibold text-white"
        >
          <AppIcon name="images-outline" :size="13" />
          {{ preview.photos }}
        </span>
      </span>

      <span class="flex flex-col gap-2 px-5 pt-4 pb-[18px]">
        <span class="flex min-w-0 items-center gap-2 text-small text-mute">
          <GroupAvatar :src="post.group?.avatar ?? null" :name="post.group?.name ?? ''" :size="22" />
          <span class="truncate font-semibold text-ink">{{ post.group?.name }}</span>
          <time :datetime="post.created_at" class="shrink-0">{{ timeAgo(post.created_at, 'short') }}</time>
          <span v-if="post.origin" class="truncate">· {{ post.origin.domain }}</span>
        </span>
        <span
          class="font-display leading-[1.2] font-bold tracking-[-0.02em] text-pretty break-words"
          :class="textOnly ? 'line-clamp-4 text-[20px]' : 'line-clamp-3 text-[17px]'"
          data-group-feed-headline
        >
          <EmojiText :text="preview.headline" :emojis="post.emojis" />
        </span>
        <span
          v-if="preview.excerpt"
          class="text-[14px] leading-[1.45] break-words"
          :class="textOnly ? 'line-clamp-6 text-[15px] text-ink' : 'line-clamp-2 text-ink-soft'"
        >
          <EmojiText :text="preview.excerpt" :emojis="post.emojis" />
        </span>
        <span class="flex items-center gap-4 text-small font-semibold text-ink-soft" aria-hidden="true">
          <span class="inline-flex items-center gap-1" :class="post.favourited ? 'text-like' : ''">
            <AppIcon :name="post.favourited ? 'heart' : 'heart-outline'" :size="17" />
            {{ formatCount(post.favourites_count) }}
          </span>
          <span class="inline-flex items-center gap-1" :class="post.comments_disabled ? 'text-off' : ''">
            <AppIcon name="chatbubble-outline" :size="16" />
            {{ formatCount(post.reply_count) }}
          </span>
        </span>
      </span>
    </RouterLink>
  </article>
</template>
