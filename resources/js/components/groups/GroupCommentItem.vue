<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmojiText from '@/components/EmojiText.vue'
import GroupCommentComposer from '@/components/groups/GroupCommentComposer.vue'
import GroupCommentEditor from '@/components/groups/GroupCommentEditor.vue'
import GroupCommentPhoto from '@/components/groups/GroupCommentPhoto.vue'
import GroupEditedLabel from '@/components/groups/GroupEditedLabel.vue'
import GroupLikesModal from '@/components/groups/GroupLikesModal.vue'
import GroupReportModal from '@/components/groups/GroupReportModal.vue'
import RichText from '@/components/RichText.vue'
import TranslateLine from '@/components/TranslateLine.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useCommentFocus } from '@/composables/useCommentFocus'
import {
  useDeleteGroupComment,
  useFreshGroupReplies,
  useGroupCommentLike,
  useGroupComments,
} from '@/composables/useGroups'
import { useSession } from '@/composables/useSession'
import { useToast } from '@/composables/useToast'
import { useTranslatable } from '@/composables/useTranslation'
import { getErrorMessage } from '@/lib/http'
import type { GroupComment } from '@/types/groups'
import { commentPhotoWidth } from '@/utils/commentPhoto'
import { formatCount, timeAgo } from '@/utils/format'
import { groupPostUrl, groupTopicRoute, roleLabel } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    comment: GroupComment
    groupId: string
    postAuthorId?: string | null
    canInteract?: boolean
    canModerate?: boolean
    replyTarget?: GroupComment | null
    thread?: boolean
    expand?: boolean
  }>(),
  {
    postAuthorId: null,
    canInteract: false,
    canModerate: false,
    replyTarget: null,
    thread: true,
    expand: false,
  },
)

const emit = defineEmits<{
  reply: [comment: GroupComment]
  clearReply: []
}>()

const { t } = useI18n()
const { user } = useSession()
const toast = useToast()
const like = useGroupCommentLike(() => props.groupId)
const remove = useDeleteGroupComment(() => props.groupId)

const expanded = ref(props.expand)
const { dimmed, focused, earlier: foldedBefore, showEarlier } = useCommentFocus(() => props.comment.id)
const confirming = ref(false)
const reporting = ref(false)
const revealed = ref(false)
const editing = ref(false)
const showLikes = ref(false)

const isRoot = computed(() => !props.comment.in_reply_to_id)
const replies = useGroupComments(
  () => props.groupId,
  () => props.comment.post_id,
  () => props.comment.id,
  () => props.thread && expanded.value && isRoot.value,
)
const replyList = computed(() => replies.data.value?.pages.flatMap((page) => page.data) ?? [])
const fresh = isRoot.value
  ? useFreshGroupReplies(
      () => props.groupId,
      () => props.comment.post_id,
      () => props.comment.id,
    )
  : null
const freshReplies = computed(() => {
  const loaded = new Set(replyList.value.map((item) => item.id))
  return (fresh?.data.value.pages.flatMap((page) => page.data) ?? []).filter((item) => !loaded.has(item.id))
})
const hiddenReplies = computed(() => Math.max(0, props.comment.reply_count - freshReplies.value.length))
const toggleLabel = computed(() =>
  freshReplies.value.length
    ? t(
        'webui.groups.group_comment_item.view_more_replies',
        { count: formatCount(hiddenReplies.value) },
        hiddenReplies.value,
      )
    : t(
        'webui.groups.group_comment_item.view_replies',
        { count: formatCount(hiddenReplies.value) },
        hiddenReplies.value,
      ),
)
const earlier = computed(() => foldedBefore(replyList.value))
const profileRoute = computed(() => ({ name: 'profile', params: { username: props.comment.account.acct } }))
const isOwn = computed(() => user.value?.id === props.comment.account.id)
const canDelete = computed(() => isOwn.value || props.canModerate || !!user.value?.is_admin)
const canReport = computed(() => props.canInteract && !isOwn.value)
const warning = computed(() => {
  const text = props.comment.spoiler_text?.trim()
  if (text) {
    return text
  }
  return props.comment.sensitive ? t('webui.common.sensitive_content') : null
})
const hidden = computed(() => !!warning.value && !revealed.value)
const media = computed(() => props.comment.media_attachments ?? [])
const stripPost = computed(() => ({ ...props.comment, media_attachments: media.value, sensitive: false }))
const photo = computed(() => (!hidden.value ? (media.value[0] ?? null) : null))
const photoWidth = computed(() => (photo.value ? commentPhotoWidth(photo.value) : null))
const badges = computed(() => {
  const out: { kind: 'author' | 'role'; label: string }[] = []
  if (props.postAuthorId && props.comment.account.id === props.postAuthorId) {
    out.push({ kind: 'author', label: t('webui.groups.group_comment_item.author') })
  }
  if (props.comment.role && props.comment.role !== 'member') {
    out.push({ kind: 'role', label: roleLabel(props.comment.role) })
  }
  return out
})
const replying = computed(() => {
  const target = props.replyTarget
  if (!target || !isRoot.value || !props.thread) {
    return false
  }
  return target.id === props.comment.id || target.in_reply_to_id === props.comment.id
})
const showReplyToggle = computed(() => props.thread && isRoot.value && hiddenReplies.value > 0 && !expanded.value)
const rows = computed(() => {
  const out: ({ kind: 'reply'; item: GroupComment } | { kind: 'toggle' | 'earlier' | 'more' | 'composer' })[] = []
  if (!isRoot.value || !props.thread) {
    return out
  }
  if (expanded.value) {
    if (earlier.value) {
      out.push({ kind: 'earlier' })
    }
    for (const item of replyList.value.slice(earlier.value)) {
      out.push({ kind: 'reply', item })
    }
    if (replies.hasNextPage.value) {
      out.push({ kind: 'more' })
    }
  } else if (showReplyToggle.value) {
    out.push({ kind: 'toggle' })
  }
  for (const item of freshReplies.value) {
    out.push({ kind: 'reply', item })
  }
  if (replying.value) {
    out.push({ kind: 'composer' })
  }
  return out
})
const tagRoute = (name: string) => groupTopicRoute(props.groupId, name)
const tr = useTranslatable(() => ({
  kind: 'group',
  id: `comment-${props.comment.id}`,
  html: props.comment.content_html,
  text: props.comment.content_text,
  language: props.comment.language,
  mine: isOwn.value,
}))

watch(replying, (value) => {
  if (value && props.comment.reply_count > 0) {
    expanded.value = true
  }
})

function reply() {
  emit('reply', props.comment)
}

function onDelete() {
  remove.mutate(props.comment, {
    onSuccess: () => {
      confirming.value = false
    },
  })
}

async function copyLink() {
  try {
    await navigator.clipboard.writeText(
      `${groupPostUrl(props.groupId, props.comment.post_id)}?thread=${props.comment.in_reply_to_id ?? props.comment.id}&comment=${props.comment.id}`,
    )
    toast.show({ message: t('webui.common.link_copied'), icon: 'link-outline' })
  } catch {
    toast.show({ message: t('webui.groups.group_comment_item.link_copy_failed') })
  }
}

const avatarSize = computed(() => (isRoot.value ? 32 : 28))
const metaButton = 'min-h-7 font-bold hover:underline'
</script>

<template>
  <div class="flex flex-col" :data-comment="comment.id">
    <div
      class="relative flex items-start gap-2 motion-safe:transition-opacity motion-safe:duration-500"
      :class="dimmed ? 'opacity-45' : ''"
      :data-comment-focus="focused ? '' : undefined"
    >
      <span
        v-if="rows.length"
        aria-hidden="true"
        class="absolute bottom-0 left-[15px] w-0.5 bg-line"
        :style="{ top: `${avatarSize + 4}px` }"
      />
      <RouterLink :to="profileRoute" :aria-label="comment.account.acct" class="relative shrink-0">
        <Avatar :src="comment.account.avatar" :name="comment.account.username" :size="avatarSize" />
      </RouterLink>

      <div class="flex min-w-0 flex-1 flex-col items-start gap-1">
        <GroupCommentEditor v-if="editing" :comment="comment" :group-id="groupId" @done="editing = false" />
        <div
          v-else
          class="group/bubble flex max-w-full items-center"
          :class="comment.favourites_count > 0 ? 'gap-3.5' : 'gap-1'"
        >
          <div
            class="relative min-w-0"
            :style="photoWidth ? { width: `${photoWidth}px` } : undefined"
            :data-comment-bubble="photo ? 'photo' : 'text'"
          >
            <div class="overflow-hidden rounded-[18px] bg-tile">
              <div class="px-3 py-2">
                <span v-if="badges.length" class="flex items-center gap-1.5 text-[11px] font-semibold text-mute">
                  <span v-for="badge in badges" :key="badge.kind" class="inline-flex items-center gap-0.5">
                    <AppIcon
                      :name="badge.kind === 'author' ? 'person-outline' : 'shield-checkmark-outline'"
                      :size="12"
                    />
                    {{ badge.label }}
                  </span>
                </span>
                <RouterLink :to="profileRoute" class="block text-[13px] font-bold hover:underline">
                  {{ comment.account.acct }}
                </RouterLink>
                <p v-if="hidden" class="flex flex-wrap items-center gap-x-1.5 py-0.5 text-[14px]">
                  <AppIcon name="warning-outline" :size="14" class="text-mute" />
                  <span class="font-semibold"><EmojiText :text="warning" :emojis="comment.emojis" /></span>
                  <button
                    type="button"
                    class="font-semibold text-accent"
                    :aria-expanded="false"
                    @click="revealed = true"
                  >
                    {{ t('webui.common.show') }}
                  </button>
                </p>
                <template v-else>
                  <p v-if="warning" class="flex items-center gap-1 text-caption text-mute">
                    <AppIcon name="warning-outline" :size="12" />
                    <EmojiText :text="warning" :emojis="comment.emojis" />
                    <button type="button" class="font-semibold" :aria-expanded="true" @click="revealed = false">
                      {{ t('webui.common.hide') }}
                    </button>
                  </p>
                  <RichText
                    v-if="comment.content_text || comment.content_html"
                    :html="tr.html.value ?? comment.content_html"
                    :text="tr.text.value ?? comment.content_text"
                    :emojis="comment.emojis"
                    tag="div"
                    blocks
                    :tag-route="tagRoute"
                    :max-lines="5"
                    :more-label="t('webui.groups.group_comment_item.see_more')"
                    class="text-[15px] leading-[1.4] wrap-anywhere"
                  />
                  <TranslateLine v-if="comment.content_text || comment.content_html" :t="tr" size="sm" class="mt-0.5" />
                </template>
              </div>
              <GroupCommentPhoto v-if="photo" :status="stripPost" :item="photo" />
            </div>
            <component
              :is="user ? 'button' : 'span'"
              v-if="comment.favourites_count > 0"
              :type="user ? 'button' : undefined"
              class="absolute -right-3 -bottom-2.5 flex h-[22px] items-center gap-1 rounded-full bg-surface pr-1.5 pl-[3px] text-caption text-mute shadow-[0_1px_3px_rgb(0_0_0/0.18)] before:absolute before:-inset-x-1 before:-inset-y-1.5 before:content-['']"
              :class="user ? 'hover:text-ink' : ''"
              :aria-label="
                user
                  ? t(
                      'webui.groups.group_comment_item.likes_label',
                      { count: formatCount(comment.favourites_count) },
                      comment.favourites_count,
                    )
                  : undefined
              "
              data-comment-likes
              @click="user ? (showLikes = true) : undefined"
            >
              <span aria-hidden="true" class="flex size-4 items-center justify-center rounded-full bg-like text-white">
                <AppIcon name="heart" :size="10" />
              </span>
              <span v-if="!user" class="sr-only">
                {{
                  t(
                    'webui.groups.group_comment_item.like_count',
                    { count: formatCount(comment.favourites_count) },
                    comment.favourites_count,
                  )
                }}
              </span>
              <span aria-hidden="true">{{ formatCount(comment.favourites_count) }}</span>
            </component>
          </div>

          <DropdownMenu
            v-if="canReport || canDelete || isOwn"
            :label="t('webui.groups.group_comment_item.options')"
            align="start"
            :title="t('webui.groups.group_comment_item.menu_title', { name: comment.account.acct })"
          >
            <template #trigger="{ toggle, expanded: open }">
              <button
                type="button"
                :aria-label="t('webui.groups.group_comment_item.options')"
                aria-haspopup="menu"
                :aria-expanded="open"
                class="flex size-8 shrink-0 items-center justify-center rounded-full text-mute opacity-0 group-hover/bubble:opacity-100 hover:bg-tile focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
                :class="open ? 'bg-tile opacity-100' : ''"
                @click="toggle"
              >
                <AppIcon name="ellipsis-horizontal" :size="16" />
              </button>
            </template>
            <DropdownItem icon="link-outline" @select="copyLink">{{ t('webui.common.copy_link') }}</DropdownItem>
            <DropdownItem v-if="isOwn" icon="create-outline" @select="editing = true">
              {{ t('webui.groups.group_comment_item.edit_comment') }}
            </DropdownItem>
            <DropdownItem v-if="canReport" icon="flag-outline" tone="danger" @select="reporting = true">
              {{ t('webui.groups.group_comment_item.report_comment') }}
            </DropdownItem>
            <DropdownItem v-if="canDelete" icon="trash-outline" tone="danger" @select="confirming = true">
              {{ t('webui.groups.group_comment_item.delete_comment') }}
            </DropdownItem>
          </DropdownMenu>
        </div>

        <div v-if="!editing" class="flex flex-wrap items-center gap-x-3.5 pl-3 text-caption text-mute">
          <a
            v-if="comment.origin?.url"
            :href="comment.origin.url"
            target="_blank"
            rel="noopener noreferrer nofollow"
            class="hover:underline"
            :title="t('webui.groups.group_comment_item.view_on', { domain: comment.origin.domain })"
            data-group-comment-origin
          >
            <time :datetime="comment.created_at">{{ timeAgo(comment.created_at, 'short') }}</time>
          </a>
          <time v-else :datetime="comment.created_at">{{ timeAgo(comment.created_at, 'short') }}</time>
          <GroupEditedLabel
            :group-id="groupId"
            kind="comment"
            :item-id="comment.id"
            :edited-at="comment.edited_at"
            :separator="false"
          />
          <button
            v-if="canInteract"
            type="button"
            :class="[metaButton, comment.favourited ? 'text-like' : '']"
            :aria-pressed="comment.favourited"
            @click="like.mutate(comment)"
          >
            {{ t('webui.common.like') }}
          </button>
          <button v-if="canInteract" type="button" :class="metaButton" @click="reply">
            {{ t('webui.groups.group_comment_item.reply') }}
          </button>
        </div>
      </div>
    </div>

    <div
      v-for="(row, index) in rows"
      :key="row.kind === 'reply' ? row.item.id : row.kind"
      class="relative pt-2 pl-[42px]"
    >
      <span
        v-if="index < rows.length - 1"
        aria-hidden="true"
        class="absolute top-0 bottom-0 left-[15px] w-0.5 bg-line"
      />
      <span
        aria-hidden="true"
        class="absolute top-0 left-[15px] h-[22px] w-[18px] rounded-bl-[12px] border-b-2 border-l-2 border-line"
      />
      <GroupCommentItem
        v-if="row.kind === 'reply'"
        :comment="row.item"
        :group-id="groupId"
        :post-author-id="postAuthorId"
        :can-interact="canInteract"
        :can-moderate="canModerate"
        @reply="emit('reply', $event)"
      />
      <button
        v-else-if="row.kind === 'toggle'"
        type="button"
        class="flex min-h-8 items-center gap-2 text-[14px] font-semibold text-mute hover:text-ink"
        :aria-expanded="false"
        @click="expanded = true"
      >
        <AppIcon name="return-down-forward-outline" :size="16" />
        {{ toggleLabel }}
      </button>
      <button
        v-else-if="row.kind === 'earlier'"
        type="button"
        class="flex min-h-8 items-center gap-2 text-[14px] font-semibold text-mute hover:text-ink"
        @click="showEarlier"
      >
        <AppIcon name="return-down-forward-outline" :size="16" />
        {{ t('webui.groups.group_comment_item.show_earlier', { count: formatCount(earlier) }, earlier) }}
      </button>
      <button
        v-else-if="row.kind === 'more'"
        type="button"
        class="flex min-h-8 items-center gap-2 text-[14px] font-semibold text-mute hover:text-ink"
        :disabled="replies.isFetchingNextPage.value"
        @click="replies.fetchNextPage()"
      >
        <AppIcon name="return-down-forward-outline" :size="16" />
        {{
          replies.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.groups.group_comment_item.view_more')
        }}
      </button>
      <GroupCommentComposer
        v-else-if="row.kind === 'composer' && replyTarget"
        :group-id="groupId"
        :post-id="comment.post_id"
        :reply-to="replyTarget"
        :size="28"
        placement="below"
        @posted="expanded = true"
        @clear-reply="emit('clearReply')"
      />
    </div>
  </div>

  <GroupLikesModal v-if="showLikes" :group-id="groupId" :comment-id="comment.id" @close="showLikes = false" />

  <GroupReportModal
    v-if="reporting"
    :group-id="groupId"
    item-type="comment"
    :item-id="comment.id"
    @close="reporting = false"
  />

  <ConfirmModal
    v-if="confirming"
    :title="t('webui.groups.group_comment_item.delete_comment')"
    :body="
      isRoot && comment.reply_count
        ? t('webui.groups.group_comment_item.delete_body_replies')
        : t('webui.groups.group_comment_item.delete_body')
    "
    :confirm-label="t('webui.common.delete')"
    :pending-label="t('webui.common.deleting')"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onDelete"
    @close="confirming = false"
  />
</template>
