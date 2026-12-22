<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import GroupPostCard from '@/components/groups/GroupPostCard.vue'
import { useGroupPinned } from '@/composables/useGroups'
import type { Group, GroupPost } from '@/types/groups'
import { groupPostRoute } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    group: Group
    canInteract?: boolean
    canComment?: boolean
    canModerate?: boolean
  }>(),
  {
    canInteract: false,
    canComment: false,
    canModerate: false,
  },
)

const { t } = useI18n()
const pinned = useGroupPinned(() => props.group.id)
const posts = computed(() => pinned.data.value ?? [])
const layout = computed(() => props.group.pinned_layout ?? 'shelf')

function lines(post: GroupPost): string[] {
  return post.content_text
    .split('\n')
    .map((line) => line.trim())
    .filter(Boolean)
}

function headline(post: GroupPost): string {
  if (post.title) {
    return post.title
  }
  return lines(post)[0] ?? (post.media_attachments.length > 1 ? t('webui.common.photos') : t('webui.common.photo'))
}

function excerpt(post: GroupPost): string {
  return (post.title ? lines(post) : lines(post).slice(1)).join(' ')
}

function thumb(post: GroupPost): string | null {
  const media = post.media_attachments[0]
  return media ? media.preview_url || media.url : null
}
</script>

<template>
  <section
    v-if="posts.length"
    class="flex flex-col gap-2.5"
    aria-labelledby="group-pinned-heading"
    data-group-pinned
    :data-pinned-layout="layout"
  >
    <h2
      id="group-pinned-heading"
      class="flex items-center gap-1.5 text-[15px] font-bold"
      :class="layout === 'full' ? 'sr-only' : ''"
    >
      <AppIcon name="pin" :size="16" />
      {{ t('webui.common.pinned') }}
    </h2>

    <ul v-if="layout === 'shelf'" class="-mx-1 flex snap-x [scrollbar-width:none] gap-2 overflow-x-auto px-1 pb-1">
      <li v-for="post in posts" :key="post.id" class="w-[calc((100%-16px)/3)] min-w-[176px] shrink-0 snap-start">
        <RouterLink
          :to="groupPostRoute(post.group_id, post.id)"
          class="flex h-full gap-2.5 rounded-[18px] bg-tile p-3 hover:bg-screen"
          data-pinned-item
        >
          <span class="flex min-w-0 flex-1 flex-col gap-1">
            <span class="flex min-w-0 items-center gap-1.5 text-caption text-mute">
              <Avatar :src="post.account.avatar" :name="post.account.username" :size="18" />
              <span class="truncate">{{ post.account.username }}</span>
            </span>
            <span class="line-clamp-2 text-[14px] leading-[1.3] font-semibold">
              <EmojiText :text="headline(post)" :emojis="post.emojis" />
            </span>
            <span v-if="excerpt(post)" class="line-clamp-2 text-small leading-[1.35] text-mute">
              <EmojiText :text="excerpt(post)" :emojis="post.emojis" />
            </span>
          </span>
          <img
            v-if="thumb(post)"
            :src="thumb(post) ?? undefined"
            alt=""
            loading="lazy"
            class="size-14 shrink-0 rounded-xl bg-screen object-cover"
          />
        </RouterLink>
      </li>
    </ul>

    <ul v-else-if="layout === 'lines'" class="flex flex-col overflow-hidden rounded-[20px] bg-tile">
      <li v-for="post in posts" :key="post.id" class="border-b border-line last:border-b-0">
        <RouterLink
          :to="groupPostRoute(post.group_id, post.id)"
          class="flex min-h-[52px] items-center gap-3 px-3.5 hover:bg-screen"
          data-pinned-item
        >
          <AppIcon name="pin" :size="16" class="shrink-0 text-ink-soft" />
          <span class="min-w-0 flex-1 truncate text-[14px] font-semibold">
            <EmojiText :text="headline(post)" :emojis="post.emojis" />
          </span>
          <span class="max-w-[30%] shrink-0 truncate text-small text-mute">{{ post.account.username }}</span>
          <AppIcon name="chevron-forward" :size="16" class="shrink-0 text-mute" />
        </RouterLink>
      </li>
    </ul>

    <div v-else class="flex flex-col">
      <GroupPostCard
        v-for="post in posts"
        :key="post.id"
        :post="post"
        :can-interact="canInteract"
        :can-comment="canComment"
        :can-moderate="canModerate"
        :layout="group.media_layout"
        class="mb-5 border-b border-line pb-5"
        data-pinned-item
      />
    </div>
  </section>
</template>
