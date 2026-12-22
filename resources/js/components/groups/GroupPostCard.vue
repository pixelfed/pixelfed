<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupEditedLabel from '@/components/groups/GroupEditedLabel.vue'
import GroupFeedComments from '@/components/groups/GroupFeedComments.vue'
import GroupLikesModal from '@/components/groups/GroupLikesModal.vue'
import GroupPollCard from '@/components/groups/GroupPollCard.vue'
import GroupPostMedia from '@/components/groups/GroupPostMedia.vue'
import GroupPostMenu from '@/components/groups/GroupPostMenu.vue'
import RichText from '@/components/RichText.vue'
import TranslateLine from '@/components/TranslateLine.vue'
import { useGroupPostLike } from '@/composables/useGroups'
import { useSession } from '@/composables/useSession'
import { useTranslatable } from '@/composables/useTranslation'
import { requireSignIn } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import type { GroupMediaLayout, GroupPost } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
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

const { t } = useI18n()
const like = useGroupPostLike()
const guest = appConfig.guest
const shared = ref(false)
const revealed = ref(false)
const showLikes = ref(false)
const canSeeLikes = computed(() => !!props.post.favourites_count && !guest)

const postRoute = computed(() => groupPostRoute(props.post.group_id, props.post.id))
const profileRoute = computed(() => ({ name: 'profile', params: { username: props.post.account.acct } }))
const topic = computed(() => props.post.content_text.match(/(?:^|\s)#([\p{L}\p{N}_]+)/u)?.[1] ?? null)
const authorName = computed(() => (props.post.remote ? props.post.account.username : props.post.account.acct))
const linkLabel = computed(() => props.post.link?.url.replace(/^https?:\/\/(www\.)?/i, '').replace(/\/$/, '') ?? '')
const tagRoute = (name: string) => groupTopicRoute(props.post.group_id, name)
const { user } = useSession()
const tr = useTranslatable(() => ({
  kind: 'group',
  id: props.post.id,
  html: props.post.content_html,
  text: props.post.content_text,
  language: props.post.language,
  mine: user.value?.id === props.post.account.id,
}))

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

const actionBase = 'inline-flex min-h-touch items-center gap-1.5 text-[14px] font-semibold'
const action = `${actionBase} text-ink-soft`
const commentAction = computed(() => [actionBase, props.post.comments_disabled ? 'text-off' : 'text-ink-soft'])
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
          {{ authorName }}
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
          <template v-if="post.pinned">
            ·
            <span class="inline-flex items-center gap-0.5 align-bottom font-semibold text-ink" data-group-pinned-label>
              <AppIcon name="pin" :size="12" />
              {{ t('webui.common.pinned') }}
            </span>
          </template>
          <template v-if="post.comments_disabled">
            ·
            <span class="inline-flex items-center gap-0.5 align-bottom" data-group-comments-off>
              <AppIcon name="lock-closed-outline" :size="12" />
              {{ t('webui.groups.group_post_card.comments_off') }}
            </span>
          </template>
          <template v-if="post.origin">
            ·
            <a
              v-if="post.origin.url"
              :href="post.origin.url"
              target="_blank"
              rel="noopener noreferrer nofollow"
              class="inline-flex items-center gap-0.5 align-bottom hover:underline"
              :title="t('webui.groups.group_post_card.view_on', { domain: post.origin.domain })"
              data-group-origin
            >
              <AppIcon name="globe-outline" :size="12" />
              {{ post.origin.domain }}
            </a>
            <span v-else class="inline-flex items-center gap-0.5 align-bottom" data-group-origin>
              <AppIcon name="globe-outline" :size="12" />
              {{ post.origin.domain }}
            </span>
          </template>
          <template v-if="topic">
            ·
            <RouterLink :to="tagRoute(topic)" class="text-accent hover:underline">#{{ topic }}</RouterLink>
          </template>
        </span>
      </div>

      <GroupPostMenu :post="post" :can-moderate="canModerate" :can-report="canInteract" :detail="detail" />
    </header>

    <component
      :is="detail ? 'h1' : 'h2'"
      v-if="post.title"
      class="font-display leading-[1.2] font-bold tracking-[-0.03em] text-pretty break-words"
      :class="detail ? 'text-[24px]' : 'text-[20px]'"
      data-group-post-title
    >
      <RouterLink v-if="!detail" :to="postRoute" class="hover:underline">
        <EmojiText :text="post.title" :emojis="post.emojis" />
      </RouterLink>
      <EmojiText v-else :text="post.title" :emojis="post.emojis" />
    </component>

    <RichText
      v-if="post.content_text || post.content_html"
      :html="tr.html.value ?? post.content_html"
      :text="tr.text.value ?? post.content_text"
      :emojis="post.emojis"
      :tag-route="tagRoute"
      :max-lines="detail ? 0 : 8"
      tag="div"
      blocks
      class="text-[15px] leading-[1.45]"
      data-group-post-body
    />
    <TranslateLine v-if="post.content_text || post.content_html" :t="tr" class="-mt-1.5" />
    <GroupPollCard v-if="post.poll" :post="post" :poll="post.poll" :can-interact="canInteract" />

    <div
      v-if="post.media_attachments.length && post.sensitive && !revealed"
      class="flex aspect-[16/10] flex-col items-center justify-center gap-2 rounded-2xl bg-tile px-6 text-center"
    >
      <AppIcon name="eye-off-outline" :size="26" class="text-ink-soft" />
      <span class="font-semibold">{{ t('webui.common.sensitive_content') }}</span>
      <span class="max-w-[300px] text-small text-pretty text-mute">
        <EmojiText v-if="post.spoiler_text" :text="post.spoiler_text" :emojis="post.emojis" />
        <template v-else>{{ t('webui.groups.group_post_card.sensitive_hint') }}</template>
      </span>
      <button
        type="button"
        class="mt-1 inline-flex h-9 items-center rounded-full border-[1.5px] border-ink px-4 text-[14px] font-semibold"
        @click="revealed = true"
      >
        {{ t('webui.common.show') }}
      </button>
    </div>

    <GroupPostMedia v-else-if="post.media_attachments.length" :post="post" :layout="layout" :detail="detail" />

    <a
      v-if="post.link"
      :href="post.link.url"
      target="_blank"
      rel="noopener noreferrer nofollow"
      class="flex items-center gap-3 rounded-2xl p-2.5 ring-1 ring-line ring-inset hover:bg-tile"
      data-group-link
    >
      <img
        v-if="post.link.image"
        :src="post.link.image"
        alt=""
        loading="lazy"
        class="h-[66px] w-[88px] shrink-0 rounded-[10px] bg-tile object-cover"
      />
      <span v-else class="flex size-[66px] shrink-0 items-center justify-center rounded-[10px] bg-tile text-ink-soft">
        <AppIcon name="link-outline" :size="22" />
      </span>
      <span class="flex min-w-0 flex-1 flex-col gap-0.5 leading-[1.3]">
        <span class="text-caption text-mute">{{ post.link.domain }}</span>
        <span class="truncate text-[14px] font-semibold">{{ linkLabel }}</span>
      </span>
      <AppIcon name="open-outline" :size="16" class="shrink-0 text-mute" />
    </a>

    <div class="flex items-center gap-[18px]">
      <span class="group/like -ml-2 flex h-9 items-center rounded-full hover:bg-tile">
        <button
          type="button"
          class="flex h-9 items-center gap-1.5 text-[14px] font-semibold disabled:opacity-60"
          :class="[
            post.favourited ? 'text-like' : 'text-ink-soft',
            canSeeLikes ? 'rounded-l-full pr-1 pl-2 hover:bg-screen' : 'rounded-full px-2 hover:bg-screen',
          ]"
          :aria-pressed="post.favourited"
          :aria-label="post.favourited ? t('webui.groups.group_post_card.unlike') : t('webui.common.like')"
          :disabled="!canInteract && !guest"
          @click="toggleLike"
        >
          <AppIcon :name="post.favourited ? 'heart' : 'heart-outline'" :size="22" />
          <span v-if="post.favourites_count && !canSeeLikes">{{ formatCount(post.favourites_count) }}</span>
        </button>
        <button
          v-if="canSeeLikes"
          type="button"
          class="flex h-9 min-w-7 items-center rounded-r-full pr-2.5 pl-1 text-[14px] font-semibold text-ink-soft hover:bg-screen"
          :aria-label="
            t(
              'webui.groups.group_post_card.likes_label',
              { count: formatCount(post.favourites_count) },
              post.favourites_count,
            )
          "
          @click="showLikes = true"
        >
          {{ formatCount(post.favourites_count) }}
        </button>
      </span>
      <RouterLink
        v-if="!detail"
        :to="postRoute"
        :class="commentAction"
        :aria-label="
          post.comments_disabled ? t('webui.groups.group_post_card.comments_label_off') : t('webui.common.comments')
        "
        :title="post.comments_disabled ? t('webui.groups.group_post_card.comments_off_title') : undefined"
        :data-comments-off="post.comments_disabled ? '' : undefined"
      >
        <AppIcon name="chatbubble-outline" :size="22" />
        <span v-if="post.reply_count">{{ formatCount(post.reply_count) }}</span>
      </RouterLink>
      <span v-else :class="commentAction" :data-comments-off="post.comments_disabled ? '' : undefined">
        <AppIcon name="chatbubble-outline" :size="22" />
        {{
          t('webui.groups.group_post_card.comment_count', { count: formatCount(post.reply_count) }, post.reply_count)
        }}
      </span>
      <button type="button" :class="action" @click="share">
        <AppIcon name="share-outline" :size="22" />
        {{ shared ? t('webui.common.link_copied') : t('webui.common.share') }}
      </button>
    </div>

    <GroupFeedComments
      v-if="!detail"
      :post="post"
      :can-interact="canInteract"
      :can-comment="canComment"
      :can-moderate="canModerate"
    />

    <GroupLikesModal v-if="showLikes" :group-id="post.group_id" :post-id="post.id" @close="showLikes = false" />
  </article>
</template>
