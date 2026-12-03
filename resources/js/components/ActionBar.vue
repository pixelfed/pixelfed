<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import PostMenu from '@/components/PostMenu.vue'
import { useLikesModal } from '@/composables/useLikes'
import { useBookmark, useFavourite, useShareToggle } from '@/composables/useStatusActions'
import type { Status } from '@/types/pixelfed'
import { formatCount, pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    status: Status
    variant?: 'rail' | 'dock'
  }>(),
  {
    variant: 'rail',
  },
)

const emit = defineEmits<{
  comment: []
}>()

const like = useFavourite()
const toggleShare = useShareToggle()
const save = useBookmark()
const likes = useLikesModal()
</script>

<template>
  <div v-if="props.variant === 'rail'" class="-mx-[9px] flex h-12 items-center gap-0.5">
    <IconButton
      :icon="status.favourited ? 'heart' : 'heart-outline'"
      :label="status.favourited ? 'Unlike' : 'Like'"
      :pressed="status.favourited"
      :tone="status.favourited ? 'like' : 'default'"
      :size="27"
      @click="like.mutate(status)"
    />
    <IconButton icon="chatbubble-outline" label="Comment" :size="25" @click="emit('comment')" />
    <IconButton
      icon="sync"
      :label="status.reblogged ? 'Undo share' : 'Share'"
      :pressed="status.reblogged"
      :size="27"
      :class="status.reblogged ? 'text-accent' : ''"
      @click="toggleShare(status)"
    />
    <span class="flex-1" />
    <IconButton
      :icon="status.bookmarked ? 'bookmark' : 'bookmark-outline'"
      :label="status.bookmarked ? 'Remove bookmark' : 'Bookmark'"
      :pressed="!!status.bookmarked"
      :size="25"
      @click="save.mutate(status)"
    />
  </div>

  <div v-else class="-mr-2.5 flex max-w-full flex-wrap items-center">
    <span class="flex items-center rounded-full">
      <button
        type="button"
        :aria-label="status.favourited ? 'Unlike' : 'Like'"
        :aria-pressed="status.favourited"
        class="flex min-h-touch items-center rounded-full pr-1 pl-2 hover:bg-tile"
        :class="status.favourited ? 'text-like' : ''"
        @click="like.mutate(status)"
      >
        <AppIcon :name="status.favourited ? 'heart' : 'heart-outline'" :size="24" />
      </button>
      <button
        v-if="status.favourites_count > 0"
        type="button"
        :aria-label="`See who liked this, ${pluralize(status.favourites_count, 'like', 'likes')}`"
        class="flex min-h-touch min-w-8 items-center rounded-full pr-2 pl-1 text-label hover:bg-tile"
        @click="likes.open(status)"
      >
        {{ formatCount(status.favourites_count) }}
      </button>
      <span v-else aria-hidden="true" class="pr-2 pl-1 text-label text-mute">0</span>
    </span>
    <button
      type="button"
      :aria-label="`Comment, ${formatCount(status.reply_count)} comments`"
      class="flex min-h-touch items-center gap-1.5 rounded-full px-2 text-label hover:bg-tile"
      @click="emit('comment')"
    >
      <AppIcon name="chatbubble-outline" :size="22" />
      {{ formatCount(status.reply_count) }}
    </button>
    <IconButton
      icon="sync"
      :label="status.reblogged ? 'Undo share' : 'Share'"
      :pressed="status.reblogged"
      :class="status.reblogged ? 'text-accent' : ''"
      @click="toggleShare(status)"
    />
    <IconButton
      :icon="status.bookmarked ? 'bookmark' : 'bookmark-outline'"
      :label="status.bookmarked ? 'Remove bookmark' : 'Bookmark'"
      :pressed="!!status.bookmarked"
      :size="22"
      @click="save.mutate(status)"
    />
    <PostMenu :status="status" />
  </div>
</template>
