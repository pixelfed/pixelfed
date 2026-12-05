<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupCommentComposer from '@/components/groups/GroupCommentComposer.vue'
import GroupCommentItem from '@/components/groups/GroupCommentItem.vue'
import GroupEditedLabel from '@/components/groups/GroupEditedLabel.vue'
import GroupLikesModal from '@/components/groups/GroupLikesModal.vue'
import GroupPostMedia from '@/components/groups/GroupPostMedia.vue'
import GroupPostMenu from '@/components/groups/GroupPostMenu.vue'
import RichText from '@/components/RichText.vue'
import { useGroupPostLike } from '@/composables/useGroups'
import { requireSignIn } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import type { GroupComment, GroupMediaLayout, GroupPost } from '@/types/groups'
import { formatCount, pluralize, timeAgo } from '@/utils/format'
import { groupPostRoute, groupPostUrl, groupRoute, groupTopicRoute } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    post: GroupPost
    canInteract?: boolean
    canModerate?: boolean
    showGroup?: boolean
    detail?: boolean
    layout?: GroupMediaLayout | null
    canComment?: boolean
  }>(),
  {
    layout: null,
    canComment: false,
    canInteract: false,
    canModerate: false,
    showGroup: false,
    detail: false,
  },
)

const like = useGroupPostLike()
const guest = appConfig.guest
const shared = ref(false)
const revealed = ref(false)
const showLikes = ref(false)
const replyTo = ref<GroupComment | null>(null)

const postRoute = computed(() => groupPostRoute(props.post.group_id, props.post.id))
const profileRoute = computed(() => ({ name: 'profile', params: { username: props.post.account.acct } }))
const topic = computed(() => props.post.content_text.match(/(?:^|\s)#([\p{L}\p{N}_]+)/u)?.[1] ?? null)
const tagRoute = (name: string) => groupTopicRoute(props.post.group_id, name)
const comment = computed(() => (props.detail ? null : props.post.latest_comment))

function toggleLike() {
  if (requireSignIn()) {
    like.mutate(props.post)
  }
}

async function share() {
  const url = groupPostUrl(props.post.group_id, props.post.id)
  try {
    if (navigator.share) {
      await navigator.share({ url })
      return
    }
    await navigator.clipboard.writeText(url)
    shared.value = true
    setTimeout(() => {
      shared.value = false
    }, 1500)
  } catch {
    shared.value = false
  }
}

const action = 'inline-flex min-h-touch items-center gap-1.5 text-[14px] font-semibold text-ink-soft'
</script>

<template>
  <article class="flex flex-col gap-3">
    <header class="flex items-center gap-3">
      <RouterLink v-if="showGroup && post.group" :to="groupRoute(post.group.id)" class="relative shrink-0">
        <GroupAvatar :src="post.group.avatar" :name="post.group.name" :size="40" />
        <Avatar
          :src="post.account.avatar"
          :name="post.account.username"
          :size="22"
          class="absolute -right-1.5 -bottom-1.5 ring-2 ring-bg"
        />
      </RouterLink>
      <RouterLink v-else :to="profileRoute" class="shrink-0">
        <Avatar :src="post.account.avatar" :name="post.account.username" :size="40" />
      </RouterLink>

      <div class="flex min-w-0 flex-1 flex-col leading-[1.3]">
        <RouterLink
          v-if="showGroup && post.group"
          :to="groupRoute(post.group.id)"
          class="truncate font-semibold hover:underline"
        >
          {{ post.group.name }}
        </RouterLink>
        <RouterLink v-else :to="profileRoute" class="truncate font-semibold hover:underline">
          {{ post.account.acct }}
        </RouterLink>
        <span class="truncate text-small text-mute">
          <template v-if="showGroup && post.group">
            <RouterLink :to="profileRoute" class="hover:underline">{{ post.account.acct }}</RouterLink>
            ·
          </template>
          <RouterLink :to="postRoute" class="hover:underline">
            <time :datetime="post.created_at">{{ timeAgo(post.created_at, 'short') }}</time>
          </RouterLink>
          <GroupEditedLabel :group-id="post.group_id" kind="post" :item-id="post.id" :edited-at="post.edited_at" />
          <template v-if="topic">
            ·
            <RouterLink :to="tagRoute(topic)" class="text-accent hover:underline">#{{ topic }}</RouterLink>
          </template>
        </span>
      </div>

      <GroupPostMenu :post="post" :can-moderate="canModerate" :can-report="canInteract" :detail="detail" />
    </header>

    <RichText
      v-if="post.content_text"
      :text="post.content_text"
      :tag-route="tagRoute"
      :max-lines="detail ? 0 : 8"
      class="text-[15px] leading-[1.45]"
    />

    <div
      v-if="post.media_attachments.length && post.sensitive && !revealed"
      class="flex aspect-[16/10] flex-col items-center justify-center gap-2 rounded-2xl bg-tile px-6 text-center"
    >
      <AppIcon name="eye-off-outline" :size="26" class="text-ink-soft" />
      <span class="font-semibold">Sensitive content</span>
      <span class="max-w-[300px] text-small text-pretty text-mute">
        {{ post.spoiler_text || 'The group moderators marked this post as sensitive.' }}
      </span>
      <button
        type="button"
        class="mt-1 inline-flex h-9 items-center rounded-full border-[1.5px] border-ink px-4 text-[14px] font-semibold"
        @click="revealed = true"
      >
        Show
      </button>
    </div>

    <GroupPostMedia v-else-if="post.media_attachments.length" :post="post" :layout="layout" :detail="detail" />

    <div class="flex items-center gap-[18px]">
      <span class="group/like -ml-2 flex h-9 items-center rounded-full hover:bg-tile">
        <button
          type="button"
          class="flex h-9 items-center gap-1.5 text-[14px] font-semibold disabled:opacity-60"
          :class="[
            post.favourited ? 'text-like' : 'text-ink-soft',
            post.favourites_count && canInteract
              ? 'rounded-l-full pr-1 pl-2 hover:bg-screen'
              : 'rounded-full px-2 hover:bg-screen',
          ]"
          :aria-pressed="post.favourited"
          :aria-label="post.favourited ? 'Unlike' : 'Like'"
          :disabled="!canInteract && !guest"
          @click="toggleLike"
        >
          <AppIcon :name="post.favourited ? 'heart' : 'heart-outline'" :size="22" />
          <span v-if="post.favourites_count && !canInteract">{{ formatCount(post.favourites_count) }}</span>
        </button>
        <button
          v-if="post.favourites_count && canInteract"
          type="button"
          class="flex h-9 min-w-7 items-center rounded-r-full pr-2.5 pl-1 text-[14px] font-semibold text-ink-soft hover:bg-screen"
          :aria-label="`See who liked this, ${pluralize(post.favourites_count, 'like', 'likes')}`"
          @click="showLikes = true"
        >
          {{ formatCount(post.favourites_count) }}
        </button>
      </span>
      <RouterLink v-if="!detail" :to="postRoute" :class="action" aria-label="Comments">
        <AppIcon name="chatbubble-outline" :size="22" />
        <span v-if="post.reply_count">{{ formatCount(post.reply_count) }}</span>
      </RouterLink>
      <span v-else :class="action">
        <AppIcon name="chatbubble-outline" :size="22" />
        {{ pluralize(post.reply_count, 'comment', 'comments') }}
      </span>
      <button type="button" :class="action" @click="share">
        <AppIcon name="share-outline" :size="22" />
        {{ shared ? 'Link copied' : 'Share' }}
      </button>
    </div>

    <RouterLink
      v-if="!detail && post.reply_count > 1"
      :to="postRoute"
      class="self-start text-[14px] font-semibold text-mute hover:text-ink"
    >
      View all {{ formatCount(post.reply_count) }} comments
    </RouterLink>

    <GroupCommentItem
      v-if="comment"
      :comment="comment"
      :group-id="post.group_id"
      :post-author-id="post.account.id"
      :can-interact="canInteract && canComment"
      :can-moderate="canModerate"
      :thread="false"
      @reply="replyTo = $event"
    />

    <GroupCommentComposer
      v-if="!detail && canComment && !post.comments_disabled"
      :group-id="post.group_id"
      :post-id="post.id"
      :reply-to="replyTo"
      placement="below"
      @clear-reply="replyTo = null"
    />

    <GroupLikesModal v-if="showLikes" :post="post" @close="showLikes = false" />
  </article>
</template>
