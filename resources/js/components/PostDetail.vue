<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import ActionBar from '@/components/ActionBar.vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import CommentItem from '@/components/CommentItem.vue'
import EditedLabel from '@/components/EditedLabel.vue'
import FollowButton from '@/components/FollowButton.vue'
import PostMedia from '@/components/PostMedia.vue'
import PostMenu from '@/components/PostMenu.vue'
import RichText from '@/components/RichText.vue'
import { useSession } from '@/composables/useSession'
import { useReply, useStatusContext } from '@/composables/useStatus'
import { loginHereUrl, requireSignIn } from '@/lib/auth'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import { pluralize, timeAgo } from '@/utils/format'
import { placeRoute } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    status: Status
    variant?: 'split' | 'stack'
  }>(),
  {
    variant: 'split',
  },
)

const { user } = useSession()
const context = useStatusContext(() => props.status.id)
const reply = useReply(() => props.status.id)

const text = ref('')
const target = ref<Status | null>(null)
const input = ref<HTMLInputElement | null>(null)

const profile = computed(() => ({ name: 'profile', params: { username: props.status.account.acct } }))
const place = computed(() =>
  props.status.place ? [props.status.place.name, props.status.place.country].filter(Boolean).join(', ') : '',
)
const placeLink = computed(() => placeRoute(props.status.place))
const descendants = computed(() => context.data.value?.descendants ?? [])
const comments = computed(() => descendants.value.filter((item) => item.in_reply_to_id === props.status.id))
const isSelf = computed(() => user.value?.id === props.status.account.id)
const error = computed(() => (reply.error.value ? getErrorMessage(reply.error.value) : ''))

function repliesTo(id: string): Status[] {
  return descendants.value.filter((item) => item.in_reply_to_id === id)
}

async function focusComposer(comment: Status | null = null) {
  if (!requireSignIn()) {
    return
  }
  target.value = comment
  await nextTick()
  input.value?.focus()
}

async function submit() {
  const body = text.value.trim()
  if (!body || reply.isPending.value) {
    return
  }
  const result = await reply
    .mutateAsync({ parentId: target.value?.id ?? props.status.id, text: body })
    .catch(() => null)
  if (result) {
    text.value = ''
    target.value = null
  }
}

watch(
  () => props.status.id,
  () => {
    text.value = ''
    target.value = null
  },
)

defineExpose({ focusComposer })
</script>

<template>
  <div class="flex bg-surface" :class="variant === 'split' ? 'size-full flex-row' : 'flex-col'">
    <div :class="variant === 'split' ? 'relative min-w-0 flex-1' : ''">
      <PostMedia :status="status" :fill="variant === 'split'" :rounded="variant === 'split' ? '' : 'rounded-md'" />
    </div>

    <div class="flex min-w-0 flex-col" :class="variant === 'split' ? 'w-[420px] shrink-0 border-l border-line' : ''">
      <header
        class="flex h-16 shrink-0 items-center gap-2.5 border-b border-line"
        :class="variant === 'split' ? 'pr-2 pl-4' : ''"
      >
        <RouterLink :to="profile" :aria-label="status.account.acct">
          <Avatar :src="status.account.avatar" :name="status.account.username" :size="32" />
        </RouterLink>
        <div class="flex min-w-0 flex-1 flex-col">
          <RouterLink :to="profile" class="truncate leading-[18px] font-semibold">{{ status.account.acct }}</RouterLink>
          <RouterLink v-if="place && placeLink" :to="placeLink" class="truncate text-caption text-mute hover:text-ink">
            {{ place }}
          </RouterLink>
          <span v-else-if="place" class="truncate text-caption text-mute">{{ place }}</span>
        </div>
        <FollowButton v-if="!isSelf" :account="status.account" variant="text" class="px-2" />
        <PostMenu :status="status" />
      </header>

      <div class="flex min-h-0 flex-1 flex-col gap-5 py-4" :class="variant === 'split' ? 'overflow-y-auto px-4' : ''">
        <div v-if="status.content || status.content_text" class="flex items-start gap-3">
          <Avatar :src="status.account.avatar" :name="status.account.username" :size="32" />
          <div class="flex min-w-0 flex-1 flex-col gap-1">
            <RichText
              :html="status.content"
              :text="status.content_text"
              :mentions="status.mentions"
              :tags="status.tags"
              class="leading-[1.45]"
            >
              <template #prefix>
                <RouterLink :to="profile" class="font-semibold">{{ status.account.acct }}</RouterLink>
              </template>
            </RichText>
            <time :datetime="status.created_at" class="text-caption text-mute">
              {{ timeAgo(status.created_at, 'short') }}
            </time>
          </div>
        </div>

        <p v-if="context.isPending.value" class="text-mute">Loading comments.</p>
        <p v-else-if="context.isError.value" class="text-mute">Comments did not load.</p>
        <p v-else-if="!comments.length" class="text-mute"></p>

        <CommentItem
          v-for="comment in comments"
          :key="comment.id"
          :comment="comment"
          :replies="repliesTo(comment.id)"
          :can-interact="!!user"
          @reply="focusComposer"
        />
      </div>

      <div class="flex shrink-0 flex-col border-t border-line pt-1 pb-3" :class="variant === 'split' ? 'px-4' : ''">
        <ActionBar :status="status" variant="rail" @comment="focusComposer()" />
        <p v-if="status.favourites_count > 0" class="font-semibold">
          {{ pluralize(status.favourites_count, 'like', 'likes') }}
        </p>
        <p class="mt-1 flex flex-wrap items-center gap-1.5 text-micro text-mute uppercase">
          <time :datetime="status.created_at">{{ timeAgo(status.created_at, 'long') }}</time>
          <EditedLabel :status="status" />
        </p>
      </div>

      <form
        v-if="user"
        class="flex shrink-0 flex-col border-t border-line"
        :class="variant === 'split' ? 'pr-2 pl-4' : ''"
        @submit.prevent="submit"
      >
        <p v-if="target" class="flex items-center justify-between pt-2 text-caption text-mute">
          Replying to {{ target.account.acct }}
          <button
            type="button"
            aria-label="Cancel reply"
            class="flex size-6 items-center justify-center"
            @click="target = null"
          >
            <AppIcon name="close" :size="14" />
          </button>
        </p>
        <p v-if="error" role="alert" class="pt-2 text-caption">{{ error }}</p>
        <div class="flex h-[60px] items-center gap-2">
          <Avatar :src="user.avatar" :name="user.username" :size="28" />
          <input
            ref="input"
            v-model="text"
            type="text"
            placeholder="Add a comment"
            aria-label="Add a comment"
            class="h-touch min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute"
          />
          <button
            type="submit"
            class="min-h-touch px-2 text-small font-semibold text-accent disabled:text-mute"
            :disabled="!text.trim() || reply.isPending.value"
          >
            Post
          </button>
        </div>
      </form>

      <p
        v-else
        class="flex h-[60px] shrink-0 items-center border-t border-line text-[15px] text-mute"
        :class="variant === 'split' ? 'px-4' : ''"
      >
        <a :href="loginHereUrl()" class="mr-1 font-semibold text-accent">Log in</a>
        to like or comment.
      </p>
    </div>
  </div>
</template>
