<script setup lang="ts">
import { computed, ref } from 'vue'
import type { CommentRequest } from '@/api/protectedComments'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import {
  useBlockFromComments,
  useCommentRequests,
  useCommentSettings,
  useDecideCommentRequest,
} from '@/composables/useProtectedComments'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import { timeAgo } from '@/utils/format'
import { waitingLabel } from '@/utils/protectedComments'

const props = defineProps<{
  status: Status
}>()

const open = ref(false)
const settings = useCommentSettings(() => props.status.id, true)
const waiting = computed(() => settings.data.value?.pending_count ?? 0)
const requests = useCommentRequests(() => props.status.id, open)
const decide = useDecideCommentRequest(() => props.status.id)
const block = useBlockFromComments()
const busy = ref<string | null>(null)
const failure = computed(() => {
  const error = decide.error.value ?? block.error.value
  return error ? getErrorMessage(error) : ''
})

function choose(request: CommentRequest, approve: boolean) {
  busy.value = request.id
  decide.mutate({ request, approve }, { onSettled: () => (busy.value = null) })
}

function blockAuthor(request: CommentRequest) {
  busy.value = request.id
  block.mutate(
    { account_id: request.status.account.id, status_id: props.status.id },
    { onSettled: () => (busy.value = null) },
  )
}
</script>

<template>
  <section v-if="waiting > 0" class="flex flex-col rounded-2xl bg-tile" data-comment-requests>
    <button
      type="button"
      class="flex min-h-touch w-full items-center gap-3 px-3.5 py-2.5 text-left"
      :aria-expanded="open"
      @click="open = !open"
    >
      <AppIcon name="hourglass-outline" :size="20" class="shrink-0" />
      <span class="min-w-0 flex-1 text-small font-semibold">{{ waitingLabel(waiting) }}</span>
      <AppIcon :name="open ? 'chevron-up' : 'chevron-down'" :size="18" class="shrink-0 text-mute" />
    </button>

    <div v-if="open" class="flex flex-col gap-2.5 px-3 pb-3">
      <p v-if="requests.query.isPending.value" class="px-1 text-caption text-mute">Loading</p>
      <article
        v-for="request in requests.items.value"
        :key="request.id"
        class="flex flex-col gap-2.5 rounded-xl bg-surface p-3"
        data-comment-request
      >
        <div class="flex items-start gap-2.5">
          <Avatar :src="request.status.account.avatar" :name="request.status.account.username" :size="28" />
          <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <p class="text-small leading-[1.45] break-words">
              <span class="font-semibold">{{ request.status.account.acct }}</span>
              {{ request.status.content_text }}
            </p>
            <time v-if="request.created_at" :datetime="request.created_at" class="text-caption text-mute">
              {{ timeAgo(request.created_at, 'short') }}
            </time>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button
            type="button"
            class="inline-flex h-9 items-center rounded-full bg-primary px-4 text-small font-semibold text-on-primary disabled:opacity-40"
            :disabled="busy === request.id"
            @click="choose(request, true)"
          >
            Approve
          </button>
          <button
            type="button"
            class="inline-flex h-9 items-center rounded-full border-[1.5px] border-ink px-4 text-small font-semibold disabled:opacity-40"
            :disabled="busy === request.id"
            @click="choose(request, false)"
          >
            Decline
          </button>
          <button
            type="button"
            class="ml-auto inline-flex min-h-9 items-center px-1 text-small font-semibold text-mute hover:text-ink disabled:opacity-40"
            :disabled="busy === request.id"
            @click="blockAuthor(request)"
          >
            Block from this post
          </button>
        </div>
      </article>
      <button
        v-if="requests.query.hasNextPage.value"
        type="button"
        class="min-h-touch text-small font-semibold text-accent disabled:opacity-40"
        :disabled="requests.query.isFetchingNextPage.value"
        @click="requests.query.fetchNextPage()"
      >
        Show more
      </button>
      <p v-if="failure" class="px-1 text-caption text-like" role="alert">{{ failure }}</p>
    </div>
  </section>
</template>
