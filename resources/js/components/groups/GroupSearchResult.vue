<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import type { GroupPost } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
import { highlight, snippet } from '@/utils/groupSearch'
import { groupPostPreview, groupPostRoute } from '@/utils/groups'
const { t } = useI18n()

const props = defineProps<{
  post: GroupPost
  terms: string[]
}>()

const emit = defineEmits<{
  open: []
}>()

const preview = computed(() => groupPostPreview(props.post))
const warning = computed(() => props.post.spoiler_text?.trim() ?? '')
const headline = computed(() =>
  highlight(warning.value && !props.post.title?.trim() ? warning.value : preview.value.headline, props.terms),
)
const excerpt = computed(() =>
  warning.value ? [] : highlight(snippet(preview.value.excerpt, props.terms), props.terms),
)
const label = computed(() =>
  [
    warning.value && !props.post.title?.trim() ? warning.value : preview.value.headline,
    props.post.account.acct,
    timeAgo(props.post.created_at),
    t(
      'webui.groups.group_search_result.comment_count',
      { count: formatCount(props.post.reply_count) },
      props.post.reply_count,
    ),
    t(
      'webui.groups.group_search_result.like_count',
      { count: formatCount(props.post.favourites_count) },
      props.post.favourites_count,
    ),
  ]
    .filter(Boolean)
    .join(', '),
)

const mark = 'rounded-[4px] bg-accent/20 px-0.5 text-inherit dark:bg-accent/35'
</script>

<template>
  <RouterLink
    :to="groupPostRoute(post.group_id, post.id)"
    :aria-label="label"
    class="-mx-3 flex gap-3 rounded-2xl px-3 py-3.5 hover:bg-tile focus-visible:bg-tile"
    data-group-search-result
    @click="emit('open')"
  >
    <span class="flex min-w-0 flex-1 flex-col gap-1">
      <span class="text-[15px] leading-[1.3] font-semibold wrap-anywhere" data-search-headline>
        <template v-for="(part, index) in headline" :key="index">
          <mark v-if="part.hit" :class="mark"><EmojiText :text="part.text" :emojis="post.emojis" /></mark>
          <EmojiText v-else :text="part.text" :emojis="post.emojis" />
        </template>
      </span>
      <span
        v-if="excerpt.length"
        class="line-clamp-2 text-[14px] leading-[1.45] wrap-anywhere text-ink-soft"
        data-search-snippet
      >
        <template v-for="(part, index) in excerpt" :key="index">
          <mark v-if="part.hit" :class="mark"><EmojiText :text="part.text" :emojis="post.emojis" /></mark>
          <EmojiText v-else :text="part.text" :emojis="post.emojis" />
        </template>
      </span>
      <span class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-caption text-mute" aria-hidden="true">
        <Avatar :src="post.account.avatar" :name="post.account.username" :size="16" />
        <span class="max-w-[14rem] truncate">{{ post.account.acct }}</span>
        <span>·</span>
        <time :datetime="post.created_at">{{ timeAgo(post.created_at, 'short') }}</time>
        <template v-if="warning">
          <span>·</span>
          <span class="inline-flex items-center gap-1">
            <AppIcon name="eye-off-outline" :size="12" />
            {{ t('webui.groups.group_search_result.warning') }}
          </span>
        </template>
        <span>·</span>
        <span class="inline-flex items-center gap-1">
          <AppIcon name="chatbubble-outline" :size="12" />
          {{ formatCount(post.reply_count) }}
        </span>
        <span class="inline-flex items-center gap-1">
          <AppIcon name="heart-outline" :size="12" />
          {{ formatCount(post.favourites_count) }}
        </span>
      </span>
    </span>
    <span
      v-if="preview.image && (post.sensitive || warning)"
      class="flex size-14 shrink-0 items-center justify-center rounded-[10px] bg-tile text-ink-soft"
      data-search-sensitive
    >
      <AppIcon name="eye-off-outline" :size="18" />
    </span>
    <img
      v-else-if="preview.image"
      :src="preview.image"
      alt=""
      loading="lazy"
      class="size-14 shrink-0 rounded-[10px] bg-tile object-cover"
      data-search-thumb
    />
  </RouterLink>
</template>
